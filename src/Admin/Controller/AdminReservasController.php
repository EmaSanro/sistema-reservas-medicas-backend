<?php
namespace App\Admin\Controller;

use App\Middleware\ErrorMiddleware;
use App\Reservas\Service\ReservasService;
use App\Reservas\Validators\ReservaSearchValidator;
use App\Shared\BaseController;
use OpenApi\Attributes as OA;

class AdminReservasController extends BaseController {
    public function __construct(private ReservasService $service) {}

    #[OA\Get(path: "/admin/reservas", summary: "Todas las reservas", tags: ["Administracion"], security: [ ["bearerAuth" => []] ])]
    #[OA\Parameter(name: "idprofesional", in: "query", required: false, schema: new OA\Schema(type: "string"))]
    #[OA\Parameter(name: "idpaciente", in: "query", required: false, schema: new OA\Schema(type: "string"))]
    #[OA\Parameter(name: "estado", in: "query", required: false, schema: new OA\Schema(type: "string"))]
    #[OA\Parameter(name: "fecha_reserva", in: "query", required: false, schema: new OA\Schema(type: "string"))]
    #[OA\Parameter(name: "page", in: "query", required: false, schema: new OA\Schema(type: "string"))]
    #[OA\Parameter(name: "limit", in: "query", required: false, schema: new OA\Schema(type: "string"))]
    #[OA\Response(response: 200, description: "Lista paginada", content: new OA\JsonContent(properties: [
        new OA\Property(property: "data", type: "array", items: new OA\Items(ref: "#/components/schemas/RespuestaReserva")),
        new OA\Property(property: "total", type: "integer", example: 42),
        new OA\Property(property: "page", type: "integer", example: 1),
        new OA\Property(property: "limit", type: "integer", example: 10),
    ]))]
    #[OA\Response(response: 400, description: "Datos, filtros o ID invalidos")]
    public function listar() {
        try {
            $filtros = ReservaSearchValidator::validar($this->extractFilterParams());
            ['page' => $page, 'limit' => $limit] = $this->extractPagination();

            $paginado = $this->service->listar($filtros, $page, $limit);

            return $this->paginatedResponse(200, $paginado['data'], $paginado['total'], $page, $limit);
        } catch (\Throwable $e) {
            ErrorMiddleware::handleException($e);
        }
    }
}
