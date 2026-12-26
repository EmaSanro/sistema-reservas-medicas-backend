<?php
namespace Tests\Unit;

use App\Reservas\Model\CalculadoraTurnos;
use App\Reservas\Model\EstadoReserva;
use App\Reservas\Model\Reserva;
use DateTimeImmutable;
use PHPUnit\Framework\TestCase;

final class CalculadoraTurnosTest extends TestCase
{
    private const FECHA = '2026-06-20';

    private function ahora(string $momento = '2026-06-10 12:00:00'): DateTimeImmutable
    {
        return new DateTimeImmutable($momento);
    }

    private function reservaA(string $hora): Reserva
    {
        return Reserva::create(1, 6, self::FECHA . " {$hora}:00", EstadoReserva::CONFIRMADA);
    }

    /** @return array<string, bool> hora => disponible */
    private function turnos(array $ocupadas = [], ?DateTimeImmutable $ahora = null, string $apertura = '08:00', string $cierre = '10:00'): array
    {
        $turnos = CalculadoraTurnos::turnosDelDia(self::FECHA, $apertura, $cierre, $ocupadas, $ahora ?? $this->ahora());
        return array_column($turnos, 'disponible', 'hora');
    }

    public function testArmaTurnosDeMediaHoraHastaElCierre(): void
    {
        $this->assertSame(
            ['08:00' => true, '08:30' => true, '09:00' => true, '09:30' => true],
            $this->turnos()
        );
    }

    public function testNoOfreceUnTurnoQueTerminariaDespuesDelCierre(): void
    {
        $this->assertSame(['08:00', '08:30'], array_keys($this->turnos(cierre: '09:15')));
    }

    public function testUnaReservaOcupaSuTurno(): void
    {
        $this->assertFalse($this->turnos([$this->reservaA('08:30')])['08:30']);
        $this->assertTrue($this->turnos([$this->reservaA('08:30')])['09:00'], 'el turno contiguo sigue libre');
    }

    public function testUnaReservaFueraDeGrillaBloqueaLosDosTurnosQuePisa(): void
    {
        $turnos = $this->turnos([$this->reservaA('08:45')]);

        $this->assertTrue($turnos['08:00']);
        $this->assertFalse($turnos['08:30']);
        $this->assertFalse($turnos['09:00']);
        $this->assertTrue($turnos['09:30']);
    }

    public function testLosTurnosQueYaEmpezaronNoEstanDisponibles(): void
    {
        $turnos = $this->turnos(ahora: $this->ahora(self::FECHA . ' 08:30:00'));

        $this->assertFalse($turnos['08:00']);
        $this->assertFalse($turnos['08:30'], 'empieza justo ahora');
        $this->assertTrue($turnos['09:00']);
    }
}
