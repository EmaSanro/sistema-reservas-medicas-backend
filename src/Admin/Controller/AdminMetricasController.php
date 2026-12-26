<?php
namespace App\Admin\Controller;

use App\Admin\Service\MetricasService;
use App\Middleware\ErrorMiddleware;
use App\Shared\BaseController;
use OpenApi\Attributes as OA;

class AdminMetricasController extends BaseController {
    public function __construct(private MetricasService $service) {}

    #[OA\Get(path: "/admin/metricas", summary: "Resumen para el panel", tags: ["Administracion"], security: [ ["bearerAuth" => []] ])]
    #[OA\Response(response: 200, description: "usuarios, altas_por_mes, profesionales_por_profesion, reservas, proximos_turnos y correos_por_enviar")]
    public function resumen() {
        try {
            return $this->jsonResponse(200, $this->service->resumen());
        } catch (\Throwable $e) {
            ErrorMiddleware::handleException($e);
        }
    }
}
