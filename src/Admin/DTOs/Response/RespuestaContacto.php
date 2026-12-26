<?php
namespace App\Admin\DTOs\Response;

use OpenApi\Attributes as OA;

#[OA\Schema(schema: "RespuestaContacto", description: "Contacto que ven los usuarios. Vacio = no se muestra")]
class RespuestaContacto {
    public function __construct(
        #[OA\Property(example: "soporte@clinica.com")] public readonly string $email,
        #[OA\Property(example: "+54 291 450-0000")] public readonly string $telefono,
        #[OA\Property(example: "Lunes a viernes de 8 a 18")] public readonly string $horario,
        #[OA\Property(enum: ["panel", "env"])] public readonly string $origen,
        #[OA\Property(nullable: true)] public readonly ?string $actualizado_en,
        #[OA\Property(nullable: true)] public readonly ?string $actualizado_por,
    ) {}
}
