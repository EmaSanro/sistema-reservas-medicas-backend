<?php
namespace App\Reservas\DTOs\Response;

use OpenApi\Attributes as OA;

#[OA\Schema(schema: "TurnoDisponible")]
final class TurnoDisponible {
    public function __construct(
        #[OA\Property(description: "Hora de inicio del turno (HH:MM)", example: "09:30")]
        public readonly string $hora,
        #[OA\Property(example: true)]
        public readonly bool $disponible,
    ) {}
}
