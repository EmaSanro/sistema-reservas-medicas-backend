<?php
namespace App\Admin\DTOs\Response;

use OpenApi\Attributes as OA;

#[OA\Schema(schema: "RespuestaCorreo")]
class RespuestaCorreo {
    public function __construct(
        #[OA\Property(example: 3)] public readonly int $id,
        #[OA\Property(example: 10)] public readonly int $usuario_id,
        #[OA\Property(example: "Ana Gómez")] public readonly string $usuario,
        #[OA\Property(example: "ana@clinica.com")] public readonly string $destinatario,
        #[OA\Property(enum: ["manual", "baja", "turno_cancelado"])] public readonly string $tipo,
        #[OA\Property(example: "Cambio de horario")] public readonly string $asunto,
        #[OA\Property(example: "Hola, ...")] public readonly string $mensaje,
        #[OA\Property(enum: ["Pendiente", "Enviando", "Enviado", "Fallido"])] public readonly string $estado,
        #[OA\Property(nullable: true, example: "Admin General")] public readonly ?string $enviado_por,
        #[OA\Property(example: "2026-12-26 10:00:00")] public readonly string $created_at,
        #[OA\Property(nullable: true)] public readonly ?string $enviado_en,
    ) {}
}
