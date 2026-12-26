<?php
namespace App\Reservas\Model;

use DateTimeImmutable;

/**
 * Arma la grilla de turnos de un dia y marca cuales se pueden reservar.
 *
 * Es logica pura (no toca la base ni el reloj): recibe todo lo que necesita,
 * asi el mismo calculo sirve para la API y se puede testear sin efectos.
 */
final class CalculadoraTurnos
{
    /**
     * Turnos de Reserva::DURACION_MINUTOS desde la apertura; el ultimo es el
     * que termina justo al cierre. Un turno no esta disponible si ya empezo o
     * si se superpone con alguna de las reservas ocupadas.
     *
     * @param string $fecha 'Y-m-d'
     * @param string $apertura 'H:i'
     * @param string $cierre 'H:i'
     * @param list<Reserva> $ocupadas reservas confirmadas que bloquean la agenda
     * @return list<array{hora: string, disponible: bool}>
     */
    public static function turnosDelDia(string $fecha, string $apertura, string $cierre, array $ocupadas, DateTimeImmutable $ahora): array
    {
        $duracion = '+' . Reserva::DURACION_MINUTOS . ' minutes';
        $cierreDelDia = new DateTimeImmutable("{$fecha} {$cierre}");
        $turnos = [];

        for ($inicio = new DateTimeImmutable("{$fecha} {$apertura}"); $inicio->modify($duracion) <= $cierreDelDia; $inicio = $inicio->modify($duracion)) {
            $fin = $inicio->modify($duracion);
            $turnos[] = [
                "hora" => $inicio->format('H:i'),
                "disponible" => $inicio > $ahora && !self::seSuperpone($inicio, $fin, $ocupadas),
            ];
        }

        return $turnos;
    }

    /**
     * @param list<Reserva> $ocupadas
     */
    private static function seSuperpone(DateTimeImmutable $inicio, DateTimeImmutable $fin, array $ocupadas): bool
    {
        foreach ($ocupadas as $reserva) {
            if ($reserva->inicio() < $fin && $reserva->fin() > $inicio) {
                return true;
            }
        }
        return false;
    }
}
