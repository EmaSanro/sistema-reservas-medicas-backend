<?php
namespace App\Shared;

use App\Middleware\AuthMiddleware;
use App\Security\RequestContext;
use App\Security\UsuarioAutenticado;
use App\Shared\Exceptions\InvalidRequestBodyException;
use OpenApi\Attributes as OA;
#[OA\Info(version: "2.0.0", title: "API Reservas medicas", description: "API para gestionar las reservas medicas")]
#[OA\Server(url: "/api", description: "Prefijo comun de todas las rutas del router")]
#[OA\SecurityScheme(
    securityScheme: "bearerAuth",
    type: "http",
    scheme: "bearer",
    bearerFormat: "JWT",
    description: "Ingresa tu token JWT aquí para autenticarte. Cualquier ruta protegida responde 401 si el token falta, es inválido o venció, y también si la cuenta fue dada de baja: en ese caso el cuerpo trae code USUARIO_INACTIVO y el contacto de la clínica (ver el schema ErrorAutenticacion)."
)]
abstract class BaseController {

    protected const PARAMS_PAGINACION = ['page', 'limit'];
    protected const PAGE_DEFAULT = 1;
    protected const LIMIT_DEFAULT = 10;
    protected const LIMIT_MAX = 100;
    /** Acota el OFFSET: una pagina enorme desborda el entero y rompe la consulta. */
    protected const PAGE_MAX = 100000;

    /** Profundidad maxima de anidamiento aceptada en un body JSON. */
    private const JSON_MAX_DEPTH = 16;

    /** request_parse_body() consume el stream: solo se puede invocar una vez por request. */
    private static bool $multipartParseado = false;

    /**
     * Usuario autenticado por el Router. Solo disponible en rutas registradas con roles.
     */
    protected function usuarioAutenticado(): UsuarioAutenticado {
        return RequestContext::usuario();
    }

    /**
     * Para rutas publicas que muestran mas datos a quien se identifica:
     * el usuario si mando un token valido, null si es anonimo.
     */
    protected function usuarioOpcional(): ?UsuarioAutenticado {
        return RequestContext::tieneUsuario() ? RequestContext::usuario() : AuthMiddleware::opcional();
    }

    protected function jsonResponse(int $code, mixed $response) {
        http_response_code($code);
        header('Content-Type: application/json; charset=utf-8');
        // SUBSTITUTE: un byte invalido en un dato no puede dejar la respuesta vacia.
        echo json_encode($response, JSON_UNESCAPED_UNICODE | JSON_INVALID_UTF8_SUBSTITUTE);
        exit;
    }

    /**
     * 204: la operacion salio bien y no hay nada que devolver. Un 204 no
     * puede llevar cuerpo, por eso no pasa por jsonResponse().
     */
    protected function noContent() {
        http_response_code(204);
        header_remove('Content-Type');
        exit;
    }

    /**
     * Cuerpo JSON del request como array asociativo.
     *
     * Un body vacio equivale a "sin campos" (los validators deciden si falta
     * algo obligatorio). Un JSON mal formado o que no sea un objeto
     * ("hola", 5, [1,2]) se rechaza aca: los validators y mappers asumen
     * siempre un array campo => valor.
     *
     * @return array<string, mixed>
     * @throws InvalidRequestBodyException
     */
    protected function jsonBody(): array {
        $raw = file_get_contents('php://input');
        if ($raw === false || trim($raw) === '') {
            return [];
        }

        try {
            $data = json_decode($raw, true, self::JSON_MAX_DEPTH, JSON_THROW_ON_ERROR);
        } catch (\JsonException) {
            throw new InvalidRequestBodyException("El cuerpo de la solicitud no es un JSON válido");
        }

        if (!is_array($data) || ($data !== [] && array_is_list($data))) {
            throw new InvalidRequestBodyException("El cuerpo de la solicitud debe ser un objeto JSON");
        }

        return $data;
    }

    /**
     * Campos del request para endpoints que aceptan archivos: llegan como
     * multipart/form-data cuando hay adjuntos y como JSON cuando no.
     *
     * @return array<string, mixed>
     * @throws InvalidRequestBodyException
     */
    protected function requestFields(): array {
        if (!$this->esMultipart()) {
            return $this->jsonBody();
        }

        $this->parsearMultipart();
        return $_POST;
    }

    /**
     * Archivos subidos bajo $campo, normalizados a una lista de entradas con
     * la forma de $_FILES (name, type, tmp_name, error, size), se haya
     * enviado uno solo ("campo") o varios ("campo[]").
     *
     * @return list<array{name: string, type: string, tmp_name: string, error: int, size: int}>
     * @throws InvalidRequestBodyException
     */
    protected function archivosSubidos(string $campo): array {
        if (!$this->esMultipart()) {
            return [];
        }
        $this->parsearMultipart();

        $files = $_FILES[$campo] ?? null;
        if (!is_array($files) || !isset($files["name"])) {
            return [];
        }

        // Un solo archivo llega con valores escalares; varios, con arrays paralelos.
        $claves = ["name", "type", "tmp_name", "error", "size"];
        if (!is_array($files["name"])) {
            $files = array_map(static fn($valor) => [$valor], array_intersect_key($files, array_flip($claves)));
        }

        $archivos = [];
        foreach (array_keys($files["name"]) as $i) {
            // Tampoco se aceptan estructuras anidadas (campo[a][b]).
            if (!is_string($files["name"][$i]) || $files["error"][$i] === UPLOAD_ERR_NO_FILE) {
                continue;
            }
            $archivos[] = [
                "name" => $files["name"][$i],
                "type" => (string) $files["type"][$i],
                "tmp_name" => (string) $files["tmp_name"][$i],
                "error" => (int) $files["error"][$i],
                "size" => (int) $files["size"][$i],
            ];
        }

        return $archivos;
    }

    private function esMultipart(): bool {
        return str_starts_with(strtolower($_SERVER['CONTENT_TYPE'] ?? ''), 'multipart/form-data');
    }

    /**
     * PHP solo completa $_POST y $_FILES en un POST. En PUT/PATCH hay que
     * pedirle explicitamente que parsee el multipart.
     */
    private function parsearMultipart(): void {
        if (self::$multipartParseado || ($_SERVER['REQUEST_METHOD'] ?? 'POST') === 'POST') {
            return;
        }

        try {
            [$_POST, $_FILES] = request_parse_body();
        } catch (\Throwable) {
            throw new InvalidRequestBodyException("No se pudo procesar el formulario enviado");
        }
        self::$multipartParseado = true;
    }

    protected function paginatedResponse(int $code, array $data, int $total, int $page, int $limit) {
        $response = [
            'data' => $data,
            'total' => $total,
            'page' => $page,
            'limit' => $limit
        ];
        $this->jsonResponse($code, $response);
    }

    /**
     * IP del cliente, para el rate limiting.
     *
     * Se resuelve en el controller y no en el service porque leer
     * superglobales desde un service lo vuelve intesteable: el controller es
     * el borde HTTP y pasa el valor hacia abajo.
     *
     * OJO: detras de un reverse proxy (nginx, Cloudflare) esto devuelve la IP
     * del proxy y el limite por IP pasa a ser global. Manejar X-Forwarded-For
     * requiere una lista de proxies confiables; sin ella, cualquiera falsea el
     * header y se saltea el limite. Ver cambios_pendientes.md.
     */
    protected function clientIp(): string {
        return $_SERVER['REMOTE_ADDR'] ?? '0.0.0.0';
    }

    /**
     * Returns $_GET without the reserved pagination keys.
     *
     * @return array<string, mixed>
     */
    protected function extractFilterParams(): array {
        return array_diff_key($_GET, array_flip(self::PARAMS_PAGINACION));
    }

    /**
     * Reads `page` and `limit` from $_GET applying safe defaults and upper bounds.
     *
     * @return array{page: int, limit: int}
     */
    protected function extractPagination(): array {
        $page = isset($_GET['page']) ? min(self::PAGE_MAX, max(1, (int) $_GET['page'])) : self::PAGE_DEFAULT;
        $limit = isset($_GET['limit'])
            ? min(self::LIMIT_MAX, max(1, (int) $_GET['limit']))
            : self::LIMIT_DEFAULT;
        return ['page' => $page, 'limit' => $limit];
    }
}