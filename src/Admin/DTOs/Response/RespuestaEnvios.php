<?php
namespace App\Admin\DTOs\Response;

use OpenApi\Attributes as OA;

#[OA\Schema(schema: "RespuestaEnvios", description: "Resultado de una tanda de envios")]
class RespuestaEnvios {
    public function __construct(
        #[OA\Property(example: 3)] public readonly int $enviados,
        #[OA\Property(example: 0)] public readonly int $fallidos,
        #[OA\Property(description: "Pendientes o fallidos que quedan en total", example: 0)] public readonly int $restantes,
    ) {}
}
