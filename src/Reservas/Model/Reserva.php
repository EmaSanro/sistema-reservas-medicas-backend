<?php
namespace App\Reservas\Model;

use App\Reservas\Exceptions\CancelacionTardiaException;
use App\Reservas\Exceptions\ReservaAlreadyCancelledException;
use App\Reservas\Exceptions\ReservaCompletedException;
use App\Shared\Entity;
use App\Shared\Exceptions\BusinessValidationException;
use DateTimeImmutable;

class Reserva extends Entity
{
    /** Duracion de un turno. Define cuando dos reservas se pisan. */
    public const DURACION_MINUTOS = 30;

    /** Anticipacion minima con la que un paciente puede cancelar. */
    public const HORAS_MINIMAS_CANCELACION = 24;

    private const FORMATO_FECHA = 'Y-m-d H:i:s';

    /**
     * Ciclo de vida de una reserva: estado actual => estados a los que puede pasar.
     * Una cancelada no se reabre (el turno pudo haberse dado a otra persona);
     * entre Completada y No asistio se puede corregir un error de carga.
     */
    private const TRANSICIONES = [
        EstadoReserva::CONFIRMADA => [EstadoReserva::COMPLETADA, EstadoReserva::NO_ASISTIO, EstadoReserva::CANCELADA],
        EstadoReserva::COMPLETADA => [EstadoReserva::NO_ASISTIO],
        EstadoReserva::NO_ASISTIO => [EstadoReserva::COMPLETADA],
        EstadoReserva::CANCELADA => [],
    ];

    private int $idPaciente;
    private int $idProfesional;
    private string $fecha_reserva;
    private string $estado;

    private function __construct()
    {
    }

    public static function create(int $idPaciente, int $idProfesional, string $fecha_reserva, string $estado): self
    {
        $reserva = new self();
        $reserva->setIdPaciente($idPaciente);
        $reserva->setIdProfesional($idProfesional);
        $reserva->setFechaReserva($fecha_reserva);
        $reserva->setEstado($estado);

        return $reserva;
    }

    public function setIdPaciente(int $idPaciente): void
    {
        $this->idPaciente = $idPaciente;
    }

    public function setIdProfesional(int $idProfesional): void
    {
        $this->idProfesional = $idProfesional;
    }

    public function setFechaReserva(string $fecha_reserva): void
    {
        $fecha = DateTimeImmutable::createFromFormat('!' . self::FORMATO_FECHA, $fecha_reserva);
        if ($fecha === false || $fecha->format(self::FORMATO_FECHA) !== $fecha_reserva) {
            throw new BusinessValidationException("La fecha de la reserva no es válida", 'fecha_reserva');
        }
        $this->fecha_reserva = $fecha_reserva;
    }

    public function setEstado(string $estado): void
    {
        $this->validarEstado($estado);
        $this->estado = $estado;
    }

    /**
     * Mueve el turno a otra fecha. Solo tiene sentido mientras esta confirmado.
     */
    public function reprogramar(string $nuevaFecha): void
    {
        if ($this->estado !== EstadoReserva::CONFIRMADA) {
            throw new BusinessValidationException("Solo se puede reprogramar una reserva confirmada", 'fecha_reserva');
        }
        $this->setFechaReserva($nuevaFecha);
    }

    /**
     * Cambia el estado respetando el ciclo de vida de la reserva.
     */
    public function cambiarEstado(string $nuevoEstado, DateTimeImmutable $ahora): void
    {
        $this->validarEstado($nuevoEstado);

        if ($nuevoEstado === $this->estado) {
            return;
        }

        if (!in_array($nuevoEstado, self::TRANSICIONES[$this->estado] ?? [], true)) {
            throw new BusinessValidationException(
                "Una reserva en estado '{$this->estado}' no puede pasar a '{$nuevoEstado}'",
                'estado'
            );
        }

        $esResultadoDeLaConsulta = in_array($nuevoEstado, [EstadoReserva::COMPLETADA, EstadoReserva::NO_ASISTIO], true);
        if ($esResultadoDeLaConsulta && $this->inicio() > $ahora) {
            throw new BusinessValidationException(
                "Una reserva que todavía no ocurrió no puede marcarse como '{$nuevoEstado}'",
                'estado'
            );
        }

        $this->estado = $nuevoEstado;
    }

    /**
     * Cancelacion pedida por el paciente: exige la anticipacion minima.
     */
    public function cancelarPorPaciente(DateTimeImmutable $ahora): void
    {
        if ($this->estado === EstadoReserva::CANCELADA) {
            throw new ReservaAlreadyCancelledException();
        }
        if ($this->estado !== EstadoReserva::CONFIRMADA) {
            throw new ReservaCompletedException("No se puede cancelar una reserva que ya ocurrió");
        }

        $limite = $ahora->modify('+' . self::HORAS_MINIMAS_CANCELACION . ' hours');
        if ($this->inicio() < $limite) {
            throw new CancelacionTardiaException(
                "Solo se pueden cancelar reservas con al menos " . self::HORAS_MINIMAS_CANCELACION . "hs de anticipacion"
            );
        }

        $this->estado = EstadoReserva::CANCELADA;
    }

    public function inicio(): DateTimeImmutable
    {
        return new DateTimeImmutable($this->fecha_reserva);
    }

    public function fin(): DateTimeImmutable
    {
        return $this->inicio()->modify('+' . self::DURACION_MINUTOS . ' minutes');
    }

    public function estaConfirmada(): bool
    {
        return $this->estado === EstadoReserva::CONFIRMADA;
    }

    public function getIdPaciente(): int
    {
        return $this->idPaciente;
    }

    public function getIdProfesional(): int
    {
        return $this->idProfesional;
    }

    public function getFechaReserva(): string
    {
        return $this->fecha_reserva;
    }

    public function getEstadoReserva(): string
    {
        return $this->estado;
    }

    private function validarEstado(string $estado): void
    {
        if (!in_array($estado, EstadoReserva::todos(), true)) {
            throw new BusinessValidationException(
                "Estado de reserva no válido. Los estados permitidos son: " . implode(", ", EstadoReserva::todos()),
                'estado'
            );
        }
    }

    public static function fromDatabase(array $data): self
    {
        $reserva = new self();
        $reserva->id = (int) $data["id"];
        $reserva->idPaciente = (int) $data["idpaciente"];
        $reserva->idProfesional = (int) $data["idprofesional"];
        $reserva->fecha_reserva = $data["fecha_reserva"];
        $reserva->estado = $data["estado"];

        return $reserva;
    }
}
