<?php
namespace App\Admin\DTOs\Response;

use OpenApi\Attributes as OA;

/** Nunca incluye el usuario ni la contraseña SMTP: solo si estan cargados. */
#[OA\Schema(schema: "RespuestaSmtp")]
class RespuestaSmtp {
    public function __construct(
        #[OA\Property(example: "smtp.gmail.com")] public readonly string $host,
        #[OA\Property(example: 465)] public readonly int $port,
        #[OA\Property(enum: ["ssl", "tls", "none"])] public readonly string $seguridad,
        #[OA\Property(example: "avisos@clinica.com")] public readonly string $from,
        #[OA\Property(example: "Clínica San Martín")] public readonly string $from_name,
        #[OA\Property(example: true)] public readonly bool $usuario_configurado,
        #[OA\Property(example: true)] public readonly bool $password_configurada,
        #[OA\Property(description: "false: falta CONFIG_KEY en el servidor y no se puede guardar", example: true)] public readonly bool $editable,
        #[OA\Property(description: "false: lo guardado no se pudo descifrar y hay que cargarlo de nuevo", example: true)] public readonly bool $legible,
        #[OA\Property(enum: ["panel", "env"])] public readonly string $origen,
        #[OA\Property(nullable: true)] public readonly ?string $actualizado_en,
        #[OA\Property(nullable: true)] public readonly ?string $actualizado_por,
    ) {}
}
