<?php
namespace App\Admin\DTOs\Response;

use OpenApi\Attributes as OA;

#[OA\Schema(schema: "RespuestaUsuarioAdmin")]
class RespuestaUsuario {
    public function __construct(
        #[OA\Property(example: 10)] public readonly int $id,
        #[OA\Property(example: "Ana")] public readonly string $nombre,
        #[OA\Property(example: "Gómez")] public readonly string $apellido,
        #[OA\Property(example: "Profesional")] public readonly string $rol,
        #[OA\Property(example: "ana@clinica.com")] public readonly string $email,
        #[OA\Property(example: "2915550000")] public readonly string $telefono,
        #[OA\Property(example: true)] public readonly bool $activo,
        #[OA\Property(description: "Solo profesionales", nullable: true, example: "Odontologa")] public readonly ?string $profesion,
        #[OA\Property(description: "null en las cuentas anteriores a este dato", nullable: true, example: "2026-12-26 10:00:00")] public readonly ?string $created_at,
        #[OA\Property(nullable: true)] public readonly ?string $fecha_baja,
        #[OA\Property(nullable: true)] public readonly ?string $motivo_baja,
        #[OA\Property(example: false)] public readonly bool $debe_cambiar_password,
    ) {}
}
