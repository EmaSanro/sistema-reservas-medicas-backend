<?php
namespace App\Admin\Service;

use App\Reservas\Model\ReservaConParticipantes;

/**
 * Textos de los correos de una baja. El motivo nunca se incluye: es un dato
 * interno de la clinica.
 */
final class AvisosBaja {
    public const ASUNTO_BAJA = "Tu cuenta fue dada de baja";
    public const ASUNTO_TURNOS = "Se cancelaron turnos tuyos";

    /**
     * @param list<ReservaConParticipantes> $canceladas
     */
    public static function paraLaCuenta(int $id, string $nombre, array $canceladas): string {
        $texto = "Hola {$nombre}:\n\nTe informamos que tu cuenta en el sistema de reservas fue dada de baja.";

        if ($canceladas !== []) {
            $texto .= "\n\nPor este motivo se cancelaron estos turnos:\n" . implode("\n", array_map(
                static fn(ReservaConParticipantes $r): string => $r->idPaciente === $id
                    ? "- " . self::fecha($r) . " con {$r->nombreProfesional} {$r->apellidoProfesional} ({$r->profesion})"
                    : "- " . self::fecha($r) . " con {$r->nombrePaciente} {$r->apellidoPaciente}",
                $canceladas
            ));
        }

        return $texto . "\n\nSi creés que es un error o querés reactivarla, comunicate con la clínica.";
    }

    /**
     * Aviso a un paciente cuyo profesional deja de atender.
     *
     * @param list<ReservaConParticipantes> $canceladas
     */
    public static function paraElPaciente(array $canceladas): string {
        $primera = $canceladas[0];
        $turnos = implode("\n", array_map(static fn(ReservaConParticipantes $r): string => "- " . self::fecha($r), $canceladas));

        return "Hola {$primera->nombrePaciente}:\n\n"
            . "Se cancelaron estos turnos porque {$primera->nombreProfesional} {$primera->apellidoProfesional} "
            . "({$primera->profesion}) ya no atiende en la clínica:\n{$turnos}\n\n"
            . "Podés reservar con otro profesional desde la plataforma.";
    }

    private static function fecha(ReservaConParticipantes $reserva): string {
        return date("d/m/Y H:i", strtotime($reserva->fechaReserva));
    }
}
