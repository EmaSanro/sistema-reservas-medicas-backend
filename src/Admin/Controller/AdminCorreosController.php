<?php
namespace App\Admin\Controller;

use App\Admin\Mapper\AdminMapper;
use App\Admin\Service\CorreosService;
use App\Admin\Validators\AdminValidator;
use App\Admin\Validators\CorreoSearchValidator;
use App\Middleware\ErrorMiddleware;
use App\Shared\BaseController;
use OpenApi\Attributes as OA;

class AdminCorreosController extends BaseController {
    public function __construct(private CorreosService $service) {}

    #[OA\Get(path: "/admin/correos", summary: "Historial de correos", tags: ["Administracion"], security: [ ["bearerAuth" => []] ])]
    #[OA\Parameter(name: "estado", in: "query", required: false, schema: new OA\Schema(type: "string"))]
    #[OA\Parameter(name: "tipo", in: "query", required: false, schema: new OA\Schema(type: "string"))]
    #[OA\Parameter(name: "usuario_id", in: "query", required: false, schema: new OA\Schema(type: "string"))]
    #[OA\Parameter(name: "page", in: "query", required: false, schema: new OA\Schema(type: "string"))]
    #[OA\Parameter(name: "limit", in: "query", required: false, schema: new OA\Schema(type: "string"))]
    #[OA\Response(response: 200, description: "Lista paginada", content: new OA\JsonContent(properties: [
        new OA\Property(property: "data", type: "array", items: new OA\Items(ref: "#/components/schemas/RespuestaCorreo")),
        new OA\Property(property: "total", type: "integer", example: 42),
        new OA\Property(property: "page", type: "integer", example: 1),
        new OA\Property(property: "limit", type: "integer", example: 10),
    ]))]
    #[OA\Response(response: 400, description: "Datos, filtros o ID invalidos")]
    public function listar() {
        try {
            $filtros = CorreoSearchValidator::validar($this->extractFilterParams());
            ['page' => $page, 'limit' => $limit] = $this->extractPagination();

            $paginado = $this->service->listar($filtros, $page, $limit);

            return $this->paginatedResponse(200, $paginado['data'], $paginado['total'], $page, $limit);
        } catch (\Throwable $e) {
            ErrorMiddleware::handleException($e);
        }
    }

    #[OA\Post(path: "/admin/usuarios/{id}/correos", summary: "Enviar un correo a una cuenta", tags: ["Administracion"], security: [ ["bearerAuth" => []] ])]
    #[OA\Parameter(name: "id", in: "path", required: true, schema: new OA\Schema(type: "integer"))]
    #[OA\RequestBody(required: true, content: new OA\JsonContent(ref: "#/components/schemas/CorreoRequest"))]
    #[OA\Response(response: 201, description: "Enviado", content: new OA\JsonContent(ref: "#/components/schemas/RespuestaCorreo"))]
    #[OA\Response(response: 400, description: "Datos, filtros o ID invalidos")]
    #[OA\Response(response: 404, description: "La cuenta no existe")]
    #[OA\Response(response: 502, description: "El servidor de correo no lo acepto; queda como Fallido en el historial")]
    public function enviar(string $id) {
        try {
            AdminValidator::validarId($id);
            $input = $this->jsonBody();
            AdminValidator::validarCorreo($input);

            $correo = $this->service->enviarManual((int) $id, AdminMapper::toCorreoRequest($input), $this->usuarioAutenticado());

            return $this->jsonResponse(201, $correo);
        } catch (\Throwable $e) {
            ErrorMiddleware::handleException($e);
        }
    }

    #[OA\Post(path: "/admin/correos/pendientes", summary: "Enviar una tanda de correos pendientes o fallidos", tags: ["Administracion"], security: [ ["bearerAuth" => []] ])]
    #[OA\Response(response: 200, description: "Resultado de la tanda", content: new OA\JsonContent(ref: "#/components/schemas/RespuestaEnvios"))]
    public function enviarPendientes() {
        try {
            return $this->jsonResponse(200, $this->service->enviarPendientes());
        } catch (\Throwable $e) {
            ErrorMiddleware::handleException($e);
        }
    }
}
