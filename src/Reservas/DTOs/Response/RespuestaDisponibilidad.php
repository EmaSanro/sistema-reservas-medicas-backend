<?php
namespace App\Reservas\DTOs\Response;

use OpenApi\Attributes as OA;

/**
 * Agenda de un profesional para un dia. Solo informa horas libres u
 * ocupadas: nunca quien tiene cada turno.
 */
#[OA\Schema(schema: "RespuestaDisponibilidad")]
final class RespuestaDisponibilidad {
    /**
     * @param list<TurnoDisponible> $turnos
     */
    public function __construct(
        #[OA\Property(example: "2026-12-24")]
        public readonly string $fecha,
        #[OA\Property(example: "08:00")]
        public readonly string $horario_apertura,
        #[OA\Property(example: "16:00")]
        public readonly string $horario_cierre,
        #[OA\Property(example: 30)]
        public readonly int $duracion_minutos,
        #[OA\Property(type: "array", items: new OA\Items(ref: "#/components/schemas/TurnoDisponible"))]
        public readonly array $turnos,
    ) {}
}
