<?php
namespace Tests\Unit;

use App\Reservas\Exceptions\CancelacionTardiaException;
use App\Reservas\Exceptions\ReservaAlreadyCancelledException;
use App\Reservas\Exceptions\ReservaCompletedException;
use App\Reservas\Model\EstadoReserva;
use App\Reservas\Model\Reserva;
use App\Shared\Exceptions\BusinessValidationException;
use DateTimeImmutable;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;

final class ReservaTest extends TestCase
{
    private const AHORA = '2026-06-10 12:00:00';

    private function reserva(string $fecha, string $estado = EstadoReserva::CONFIRMADA): Reserva
    {
        return Reserva::create(1, 6, $fecha, $estado);
    }

    private function ahora(): DateTimeImmutable
    {
        return new DateTimeImmutable(self::AHORA);
    }

    public function testElTurnoDuraMediaHora(): void
    {
        $this->assertSame('2026-06-20 10:30:00', $this->reserva('2026-06-20 10:00:00')->fin()->format('Y-m-d H:i:s'));
    }

    public function testRechazaFechasInexistentes(): void
    {
        $this->expectException(BusinessValidationException::class);
        $this->reserva('2026-02-31 10:00:00');
    }

    #[DataProvider('transicionesPermitidas')]
    public function testTransicionesPermitidas(string $fecha, string $desde, string $hacia): void
    {
        $reserva = $this->reserva($fecha, $desde);
        $reserva->cambiarEstado($hacia, $this->ahora());

        $this->assertSame($hacia, $reserva->getEstadoReserva());
    }

    public static function transicionesPermitidas(): array
    {
        $pasada = '2026-06-01 10:00:00';
        $futura = '2026-06-20 10:00:00';

        return [
            'pasada: confirmada -> completada' => [$pasada, EstadoReserva::CONFIRMADA, EstadoReserva::COMPLETADA],
            'pasada: confirmada -> no asistio' => [$pasada, EstadoReserva::CONFIRMADA, EstadoReserva::NO_ASISTIO],
            'futura: confirmada -> cancelada' => [$futura, EstadoReserva::CONFIRMADA, EstadoReserva::CANCELADA],
            'correccion: completada -> no asistio' => [$pasada, EstadoReserva::COMPLETADA, EstadoReserva::NO_ASISTIO],
            'correccion: no asistio -> completada' => [$pasada, EstadoReserva::NO_ASISTIO, EstadoReserva::COMPLETADA],
            'mismo estado es no-op' => [$futura, EstadoReserva::CONFIRMADA, EstadoReserva::CONFIRMADA],
        ];
    }

    #[DataProvider('transicionesProhibidas')]
    public function testTransicionesProhibidas(string $fecha, string $desde, string $hacia): void
    {
        $this->expectException(BusinessValidationException::class);
        $this->reserva($fecha, $desde)->cambiarEstado($hacia, $this->ahora());
    }

    public static function transicionesProhibidas(): array
    {
        $pasada = '2026-06-01 10:00:00';
        $futura = '2026-06-20 10:00:00';

        return [
            'una cancelada no se reabre' => [$futura, EstadoReserva::CANCELADA, EstadoReserva::CONFIRMADA],
            'una cancelada no se completa' => [$pasada, EstadoReserva::CANCELADA, EstadoReserva::COMPLETADA],
            'una completada no vuelve a confirmada' => [$pasada, EstadoReserva::COMPLETADA, EstadoReserva::CONFIRMADA],
            'una futura no puede estar completada' => [$futura, EstadoReserva::CONFIRMADA, EstadoReserva::COMPLETADA],
            'una futura no puede ser ausencia' => [$futura, EstadoReserva::CONFIRMADA, EstadoReserva::NO_ASISTIO],
            'estado inexistente' => [$futura, EstadoReserva::CONFIRMADA, 'Hackeada'],
        ];
    }

    public function testSoloSeReprogramaUnaReservaConfirmada(): void
    {
        $confirmada = $this->reserva('2026-06-20 10:00:00');
        $confirmada->reprogramar('2026-06-21 11:00:00');
        $this->assertSame('2026-06-21 11:00:00', $confirmada->getFechaReserva());

        $this->expectException(BusinessValidationException::class);
        $this->reserva('2026-06-20 10:00:00', EstadoReserva::CANCELADA)->reprogramar('2026-06-21 11:00:00');
    }

    public function testElPacienteCancelaConMasDe24Horas(): void
    {
        $reserva = $this->reserva('2026-06-11 12:00:00'); // exactamente 24hs despues de AHORA
        $reserva->cancelarPorPaciente($this->ahora());

        $this->assertSame(EstadoReserva::CANCELADA, $reserva->getEstadoReserva());
    }

    public function testElPacienteNoCancelaConMenosDe24Horas(): void
    {
        $this->expectException(CancelacionTardiaException::class);
        $this->reserva('2026-06-11 11:59:00')->cancelarPorPaciente($this->ahora());
    }

    public function testNoSeCancelaDosVeces(): void
    {
        $this->expectException(ReservaAlreadyCancelledException::class);
        $this->reserva('2026-06-20 10:00:00', EstadoReserva::CANCELADA)->cancelarPorPaciente($this->ahora());
    }

    public function testNoSeCancelaUnaReservaQueYaOcurrio(): void
    {
        $this->expectException(ReservaCompletedException::class);
        $this->reserva('2026-06-01 10:00:00', EstadoReserva::COMPLETADA)->cancelarPorPaciente($this->ahora());
    }
}
