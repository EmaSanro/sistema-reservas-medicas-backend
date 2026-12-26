<?php
namespace App\Admin\Controller;

use App\Admin\Service\AuditoriaConsultaService;
use App\Admin\Validators\AuditoriaSearchValidator;
use App\Middleware\ErrorMiddleware;
use App\Shared\BaseController;
use OpenApi\Attributes as OA;

class AdminAuditoriaController extends BaseController {
    public function __construct(private AuditoriaConsultaService $service) {}

    #[OA\Get(path: "/admin/auditoria", summary: "Registro de todo lo que se hizo en el sistema", tags: ["Administracion"], security: [ ["bearerAuth" => []] ])]
    #[OA\Parameter(name: "operacion", in: "query", required: false, schema: new OA\Schema(type: "string"))]
    #[OA\Parameter(name: "entidad", in: "query", required: false, schema: new OA\Schema(type: "string"))]
    #[OA\Parameter(name: "entidad_id", in: "query", required: false, schema: new OA\Schema(type: "string"))]
    #[OA\Parameter(name: "actor", in: "query", required: false, schema: new OA\Schema(type: "string"))]
    #[OA\Parameter(name: "actor_nombre", in: "query", required: false, schema: new OA\Schema(type: "string"))]
    #[OA\Parameter(name: "usuario", in: "query", required: false, schema: new OA\Schema(type: "string"))]
    #[OA\Parameter(name: "resultado", in: "query", required: false, schema: new OA\Schema(type: "string"))]
    #[OA\Parameter(name: "desde", in: "query", required: false, schema: new OA\Schema(type: "string"))]
    #[OA\Parameter(name: "hasta", in: "query", required: false, schema: new OA\Schema(type: "string"))]
    #[OA\Parameter(name: "page", in: "query", required: false, schema: new OA\Schema(type: "string"))]
    #[OA\Parameter(name: "limit", in: "query", required: false, schema: new OA\Schema(type: "string"))]
    #[OA\Response(response: 200, description: "Lo mas reciente primero", content: new OA\JsonContent(properties: [
        new OA\Property(property: "data", type: "array", items: new OA\Items(ref: "#/components/schemas/RespuestaEventoAuditoria")),
        new OA\Property(property: "total", type: "integer", example: 42),
        new OA\Property(property: "page", type: "integer", example: 1),
        new OA\Property(property: "limit", type: "integer", example: 10),
    ]))]
    #[OA\Response(response: 400, description: "Datos, filtros o ID invalidos")]
    public function listar() {
        try {
            $filtros = AuditoriaSearchValidator::validar($this->extractFilterParams());
            ['page' => $page, 'limit' => $limit] = $this->extractPagination();

            $paginado = $this->service->listar($filtros, $page, $limit);

            return $this->paginatedResponse(200, $paginado['data'], $paginado['total'], $page, $limit);
        } catch (\Throwable $e) {
            ErrorMiddleware::handleException($e);
        }
    }
}
