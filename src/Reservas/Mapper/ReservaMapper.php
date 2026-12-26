<?php
namespace App\Reservas\Mapper;

use App\Reservas\DTOs\Request\ActualizarReservaRequest;
use App\Reservas\DTOs\Request\CrearReservaRequest;
use App\Reservas\DTOs\Response\PacienteReserva;
use App\Reservas\DTOs\Response\ProfesionalReserva;
use App\Reservas\DTOs\Response\RespuestaReserva;
use App\Reservas\Model\Reserva;
use App\Reservas\Model\ReservaConParticipantes;

use App\Shared\Validators\Reglas;
use DateTimeImmutable;

class ReservaMapper {
    public static function toRequestCrear(array $input, int $idPaciente): CrearReservaRequest {
        return new CrearReservaRequest(
            (int) $input["idProfesional"],
            $idPaciente,
            self::normalizarFecha($input["fecha_reserva"]),
        );
    }

    public static function toRequestActualizar(array $input): ActualizarReservaRequest {
        return new ActualizarReservaRequest(
            isset($input["fecha_reserva"]) ? self::normalizarFecha($input["fecha_reserva"]) : null,
            isset($input["estado"]) ? $input["estado"] : null
        );
    }

    public static function fromRequestCrear(CrearReservaRequest $request): Reserva {
        return Reserva::create(
            $request->getIdPaciente(),
            $request->getIdProfesional(),
            $request->getFechaReserva(),
            $request->getEstadoReserva()
        );
    }

    /**
     * Aplica el patch a traves de las operaciones de la entidad, que son las
     * que conocen las reglas (que estados admiten cambios y hacia donde).
     */
    public static function fromRequestActualizar(Reserva $reserva, ActualizarReservaRequest $request, DateTimeImmutable $ahora): Reserva {
        if($request->getFechaReserva() !== null) {
            $reserva->reprogramar($request->getFechaReserva());
        }
        if($request->getEstadoReserva() !== null) {
            $reserva->cambiarEstado($request->getEstadoReserva(), $ahora);
        }
        return $reserva;
    }

    /**
     * El validator acepta la fecha con o sin segundos; puertas adentro
     * siempre circula en el formato de la columna DATETIME.
     */
    private static function normalizarFecha(string $fecha): string {
        return Reglas::parsearFechaHora($fecha)->format('Y-m-d H:i:s');
    }

    public static function toResponse(ReservaConParticipantes $reserva): RespuestaReserva {
        return new RespuestaReserva(
            $reserva->id,
            new PacienteReserva(
                $reserva->idPaciente,
                $reserva->nombrePaciente,
                $reserva->apellidoPaciente
            ),
            new ProfesionalReserva(
                $reserva->idProfesional,
                $reserva->nombreProfesional,
                $reserva->apellidoProfesional,
                $reserva->profesion
            ),
            $reserva->fechaReserva,
            $reserva->estado
        );
    }
}