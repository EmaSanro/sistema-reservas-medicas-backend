<?php
namespace App\Admin\Controller;

use App\Admin\Mapper\AdminMapper;
use App\Admin\Service\AdminUsuariosService;
use App\Admin\Service\BajaUsuarioService;
use App\Admin\Validators\AdminValidator;
use App\Admin\Validators\UsuarioSearchValidator;
use App\Middleware\ErrorMiddleware;
use App\Shared\BaseController;
use OpenApi\Attributes as OA;

class AdminUsuariosController extends BaseController {
    public function __construct(private AdminUsuariosService $service, private BajaUsuarioService $bajas) {}

    #[OA\Get(path: "/admin/usuarios", summary: "Listar usuarios de cualquier rol", tags: ["Administracion"], security: [ ["bearerAuth" => []] ])]
    #[OA\Parameter(name: "nombre", in: "query", required: false, schema: new OA\Schema(type: "string"))]
    #[OA\Parameter(name: "apellido", in: "query", required: false, schema: new OA\Schema(type: "string"))]
    #[OA\Parameter(name: "email", in: "query", required: false, schema: new OA\Schema(type: "string"))]
    #[OA\Parameter(name: "telefono", in: "query", required: false, schema: new OA\Schema(type: "string"))]
    #[OA\Parameter(name: "profesion", in: "query", required: false, schema: new OA\Schema(type: "string"))]
    #[OA\Parameter(name: "rol", in: "query", required: false, schema: new OA\Schema(type: "string"))]
    #[OA\Parameter(name: "activo", in: "query", required: false, schema: new OA\Schema(type: "string"))]
    #[OA\Parameter(name: "page", in: "query", required: false, schema: new OA\Schema(type: "string"))]
    #[OA\Parameter(name: "limit", in: "query", required: false, schema: new OA\Schema(type: "string"))]
    #[OA\Response(response: 200, description: "Lista paginada", content: new OA\JsonContent(properties: [
        new OA\Property(property: "data", type: "array", items: new OA\Items(ref: "#/components/schemas/RespuestaUsuarioAdmin")),
        new OA\Property(property: "total", type: "integer", example: 42),
        new OA\Property(property: "page", type: "integer", example: 1),
        new OA\Property(property: "limit", type: "integer", example: 10),
    ]))]
    #[OA\Response(response: 400, description: "Datos, filtros o ID invalidos")]
    public function listar() {
        try {
            $filtros = UsuarioSearchValidator::validar($this->extractFilterParams());
            ['page' => $page, 'limit' => $limit] = $this->extractPagination();

            $paginado = $this->service->listar($filtros, $page, $limit);

            return $this->paginatedResponse(200, $paginado['data'], $paginado['total'], $page, $limit);
        } catch (\Throwable $e) {
            ErrorMiddleware::handleException($e);
        }
    }

    #[OA\Get(path: "/admin/usuarios/{id}", summary: "Datos de una cuenta", tags: ["Administracion"], security: [ ["bearerAuth" => []] ])]
    #[OA\Parameter(name: "id", in: "path", required: true, schema: new OA\Schema(type: "integer"))]
    #[OA\Response(response: 200, description: "La cuenta", content: new OA\JsonContent(ref: "#/components/schemas/RespuestaUsuarioAdmin"))]
    #[OA\Response(response: 404, description: "La cuenta no existe")]
    public function obtener(string $id) {
        try {
            AdminValidator::validarId($id);

            return $this->jsonResponse(200, $this->service->obtener((int) $id));
        } catch (\Throwable $e) {
            ErrorMiddleware::handleException($e);
        }
    }

    #[OA\Post(path: "/admin/usuarios", summary: "Crear una cuenta de cualquier rol", tags: ["Administracion"], security: [ ["bearerAuth" => []] ])]
    #[OA\RequestBody(required: true, content: new OA\JsonContent(ref: "#/components/schemas/CrearUsuarioRequest"))]
    #[OA\Response(response: 201, description: "Cuenta creada. La contraseña temporal se informa solo en esta respuesta", content: new OA\JsonContent(properties: [new OA\Property(property: "usuario", ref: "#/components/schemas/RespuestaUsuarioAdmin"), new OA\Property(property: "password_temporal", type: "string")]))]
    #[OA\Response(response: 400, description: "Datos, filtros o ID invalidos")]
    #[OA\Response(response: 409, description: "El email o el telefono ya estan en uso")]
    public function crear() {
        try {
            $input = $this->jsonBody();
            AdminValidator::validarAlta($input);

            $creado = $this->service->crear(AdminMapper::toCrearUsuarioRequest($input));

            header('Cache-Control: no-store');
            return $this->jsonResponse(201, $creado);
        } catch (\Throwable $e) {
            ErrorMiddleware::handleException($e);
        }
    }

    #[OA\Post(path: "/admin/usuarios/{id}/baja", summary: "Dar de baja una cuenta", tags: ["Administracion"], security: [ ["bearerAuth" => []] ])]
    #[OA\Parameter(name: "id", in: "path", required: true, schema: new OA\Schema(type: "integer"))]
    #[OA\RequestBody(required: true, content: new OA\JsonContent(ref: "#/components/schemas/BajaUsuarioRequest"))]
    #[OA\Response(response: 200, description: "Dada de baja", content: new OA\JsonContent(ref: "#/components/schemas/RespuestaBaja"))]
    #[OA\Response(response: 400, description: "Datos, filtros o ID invalidos")]
    #[OA\Response(response: 404, description: "La cuenta no existe")]
    #[OA\Response(response: 409, description: "code RESERVAS_FUTURAS con la lista (repetir con cancelar_reservas: true); cuenta ya inactiva; es la propia o el ultimo admin")]
    public function darDeBaja(string $id) {
        try {
            AdminValidator::validarId($id);
            $input = $this->jsonBody();
            AdminValidator::validarBaja($input);

            $resultado = $this->bajas->darDeBaja((int) $id, AdminMapper::toBajaRequest($input), $this->usuarioAutenticado());

            return $this->jsonResponse(200, $resultado);
        } catch (\Throwable $e) {
            ErrorMiddleware::handleException($e);
        }
    }

    #[OA\Post(path: "/admin/usuarios/{id}/reactivar", summary: "Reactivar una cuenta dada de baja", tags: ["Administracion"], security: [ ["bearerAuth" => []] ])]
    #[OA\Parameter(name: "id", in: "path", required: true, schema: new OA\Schema(type: "integer"))]
    #[OA\Response(response: 200, description: "Reactivada", content: new OA\JsonContent(ref: "#/components/schemas/RespuestaUsuarioAdmin"))]
    #[OA\Response(response: 404, description: "La cuenta no existe")]
    #[OA\Response(response: 409, description: "La cuenta ya esta activa")]
    public function reactivar(string $id) {
        try {
            AdminValidator::validarId($id);

            return $this->jsonResponse(200, $this->service->reactivar((int) $id));
        } catch (\Throwable $e) {
            ErrorMiddleware::handleException($e);
        }
    }

    #[OA\Post(path: "/admin/usuarios/{id}/password-temporal", summary: "Generar una contraseña temporal", tags: ["Administracion"], security: [ ["bearerAuth" => []] ])]
    #[OA\Parameter(name: "id", in: "path", required: true, schema: new OA\Schema(type: "integer"))]
    #[OA\Response(response: 200, description: "Se informa solo en esta respuesta. Cierra las sesiones abiertas de la cuenta", content: new OA\JsonContent(example: ["password_temporal" => "..."]))]
    #[OA\Response(response: 404, description: "La cuenta no existe")]
    #[OA\Response(response: 409, description: "Es la propia cuenta o esta dada de baja")]
    public function restablecerPassword(string $id) {
        try {
            AdminValidator::validarId($id);

            $resultado = $this->service->restablecerPassword((int) $id, $this->usuarioAutenticado());

            header('Cache-Control: no-store');
            return $this->jsonResponse(200, $resultado);
        } catch (\Throwable $e) {
            ErrorMiddleware::handleException($e);
        }
    }
}
