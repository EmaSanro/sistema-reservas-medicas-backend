<?php
namespace App\Admin\DTOs\Response;

use OpenApi\Attributes as OA;

#[OA\Schema(schema: "RespuestaBaja")]
class RespuestaBaja {
    public function __construct(
        #[OA\Property(ref: "#/components/schemas/RespuestaUsuarioAdmin")] public readonly RespuestaUsuario $usuario,
        #[OA\Property(example: 2)] public readonly int $reservas_canceladas,
        #[OA\Property(ref: "#/components/schemas/RespuestaEnvios")] public readonly RespuestaEnvios $correos,
    ) {}
}
