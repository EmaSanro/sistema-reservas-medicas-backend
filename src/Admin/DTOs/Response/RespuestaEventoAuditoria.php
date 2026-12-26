<?php
namespace App\Admin\DTOs\Response;

use OpenApi\Attributes as OA;

#[OA\Schema(schema: "RespuestaEventoAuditoria")]
class RespuestaEventoAuditoria {
    /**
     * @param array{id: ?int, nombre: string, rol: ?string} $actor
     * @param list<array{id: int, nombre: string, rol: string}> $personas
     */
    public function __construct(
        #[OA\Property(example: 120)] public readonly int $id,
        #[OA\Property(example: "usuario.baja")] public readonly string $operacion,
        #[OA\Property(example: "usuario")] public readonly string $entidad,
        #[OA\Property(nullable: true, example: 10)] public readonly ?int $entidad_id,
        #[OA\Property(type: "object", example: ["id" => 9, "nombre" => "Admin General", "rol" => "Admin"])] public readonly array $actor,
        #[OA\Property(type: "array", description: "Cuentas sobre las que se hizo la operacion, con su nombre actual", items: new OA\Items(type: "object"), example: [["id" => 3, "nombre" => "Ana Gómez", "rol" => "Paciente"]])] public readonly array $personas,
        #[OA\Property(enum: ["exito", "fallo"])] public readonly string $resultado,
        #[OA\Property(type: "object", nullable: true)] public readonly ?array $detalle,
        #[OA\Property(nullable: true, example: "127.0.0.1")] public readonly ?string $ip,
        #[OA\Property(example: "2026-12-26 10:00:00")] public readonly string $fecha,
    ) {}
}
