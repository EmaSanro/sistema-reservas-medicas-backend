<?php
namespace App\Reservas\Model;
class EstadoReserva {
    public const CONFIRMADA = "Confirmada";
    public const COMPLETADA = "Completada";
    public const NO_ASISTIO = "No asistio";
    public const CANCELADA = "Cancelada";

    public static function todos() {
        return [
            self::CONFIRMADA,
            self::COMPLETADA,
            self::NO_ASISTIO,
            self::CANCELADA
        ];
    }

    /**
     * Estados que establecen una relacion de atencion entre paciente y
     * profesional: un turno vigente o uno que ya ocurrio. Una reserva
     * cancelada no cuenta. Define a que pacientes puede ver un profesional.
     *
     * @return list<string>
     */
    public static function vinculantes(): array {
        return [
            self::CONFIRMADA,
            self::COMPLETADA,
            self::NO_ASISTIO,
        ];
    }
}