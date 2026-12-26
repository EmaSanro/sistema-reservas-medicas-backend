<?php
namespace App\Reservas\Service;

use App\Auditoria\Model\Operacion;
use App\Auditoria\Service\AuditoriaService;
use App\Auth\Exceptions\ForbiddenException;
use App\Consultorio\Repository\ConsultorioRepository;
use App\Profesionales\Exceptions\ProfesionalNotFoundException;
use App\Profesionales\Repository\ProfesionalesRepository;
use App\Reservas\DTOs\Request\ActualizarReservaRequest;
use App\Reservas\DTOs\Request\CrearReservaRequest;
use App\Reservas\DTOs\Response\RespuestaDisponibilidad;
use App\Reservas\DTOs\Response\RespuestaReserva;
use App\Reservas\DTOs\Response\TurnoDisponible;
use App\Reservas\Exceptions\ReservaAlreadyCancelledException;
use App\Reservas\Exceptions\ReservaNotFoundException;
use App\Reservas\Mapper\ReservaMapper;
use App\Reservas\Model\CalculadoraTurnos;
use App\Reservas\Model\Reserva;
use App\Reservas\Repository\ReservasRepository;
use App\Security\UsuarioAutenticado;
use App\Shared\Exceptions\BusinessValidationException;
use DateTimeImmutable;

class ReservasService {
    public function __construct(
        private ReservasRepository $repo,
        private ProfesionalesRepository $profesionalesRepo,
        private ConsultorioRepository $consultorioRepo,
        private AuditoriaService $auditoria,
    ) {}

    public function listar(array $filtros = [], int $page = 1, int $limit = 10): array {
        $paginated = $this->repo->listar($filtros, $page, $limit);
        $paginated['data'] = array_map(fn($reserva) => ReservaMapper::toResponse($reserva), $paginated['data']);
        return $paginated;
    }

    public function obtenerReservasPorUsuarioId(int $id, string $rol, int $page = 1, int $limit = 10): array {
        $paginated = $this->repo->obtenerReservasPorUsuarioId($id, $rol, $page, $limit);
        $paginated['data'] = array_map(fn($reserva) => ReservaMapper::toResponse($reserva), $paginated['data']);

        return $paginated;
    }

    public function reservar(CrearReservaRequest $request): RespuestaReserva {
        $reserva = ReservaMapper::fromRequestCrear($request);

        if(!$this->profesionalesRepo->existePorId($reserva->getIdProfesional())) {
            throw new ProfesionalNotFoundException($reserva->getIdProfesional());
        }

        $this->validarHorarioDeAtencion($reserva);

        // El repositorio verifica que el turno este libre y lo inserta en una
        // misma transaccion: lanza UsuarioConReservaException si esta ocupado.
        $reservaCreada = $this->repo->reservar($reserva);

        $this->auditar(Operacion::RESERVA_CREACION, $reservaCreada->getId(), $reserva, ["fecha_reserva" => $reserva->getFechaReserva()]);

        return $this->respuestaDetallada($reservaCreada->getId());
    }

    public function actualizarReserva(int $id, ActualizarReservaRequest $request, UsuarioAutenticado $usuario): RespuestaReserva {
        /** @var Reserva|null $reserva */
        $reserva = $this->repo->findById($id);
        if(!$reserva) {
            throw new ReservaNotFoundException($id);
        }

        // El admin gestiona cualquier reserva; el profesional solo su agenda.
        if(!$usuario->esAdmin() && $reserva->getIdProfesional() !== $usuario->id) {
            throw new ForbiddenException("No puedes modificar una reserva que no es tuya!");
        }

        // Primero sobre la copia leida, para rechazar lo invalido sin bloquear nada.
        ReservaMapper::fromRequestActualizar($reserva, $request, new DateTimeImmutable());

        if($request->getFechaReserva() !== null) {
            $this->validarHorarioDeAtencion($reserva);
        }

        $antes = [];
        $reserva = $this->repo->actualizarReserva($reserva, static function (Reserva $actual) use ($request, &$antes): void {
            $antes = self::datosAuditables($actual);
            ReservaMapper::fromRequestActualizar($actual, $request, new DateTimeImmutable());
        });
        $this->auditar(Operacion::RESERVA_ACTUALIZACION, $id, $reserva, [
            "cambios" => AuditoriaService::diferencias($antes, self::datosAuditables($reserva)),
        ]);

        return $this->respuestaDetallada($id);
    }

    public function cancelarReserva(int $idReserva, UsuarioAutenticado $paciente): void {
        /** @var Reserva|null $reserva */
        $reserva = $this->repo->findById($idReserva);

        // Misma respuesta si la reserva no existe o es de otro: un paciente no
        // puede usar este endpoint para averiguar que ids de reserva existen.
        if(!$reserva || $reserva->getIdPaciente() !== $paciente->id) {
            throw new ForbiddenException("No puedes cancelar una reserva que no es tuya!");
        }

        $reserva->cancelarPorPaciente(new DateTimeImmutable());

        // false = otro request la cancelo o la cerro entre la lectura y el UPDATE.
        if(!$this->repo->cancelarReserva($idReserva)) {
            throw new ReservaAlreadyCancelledException();
        }

        $this->auditar(Operacion::RESERVA_CANCELACION, $idReserva, $reserva, ["fecha_reserva" => $reserva->getFechaReserva()]);
    }

    /**
     * Turnos de un dia de la agenda del profesional, marcando cuales se pueden
     * reservar. Si quien consulta es paciente, tambien se descuentan los
     * horarios en que el ya tiene otro turno.
     */
    public function disponibilidad(int $idProfesional, string $fecha, UsuarioAutenticado $usuario): RespuestaDisponibilidad {
        if(!$this->profesionalesRepo->existePorId($idProfesional)) {
            throw new ProfesionalNotFoundException($idProfesional);
        }

        $consultorio = $this->consultorioRepo->obtenerPorProfesional($idProfesional);
        if($consultorio === null) {
            throw new BusinessValidationException("El profesional todavía no tiene un horario de atención cargado");
        }

        // Desde media duracion antes de medianoche: una reserva que empieza el
        // dia anterior tambien puede pisar el primer turno.
        $inicioDelDia = new DateTimeImmutable($fecha);
        $ocupadas = $this->repo->confirmadasEntre(
            $idProfesional,
            $usuario->esPaciente() ? $usuario->id : null,
            $inicioDelDia->modify('-' . Reserva::DURACION_MINUTOS . ' minutes')->format('Y-m-d H:i:s'),
            $inicioDelDia->modify('+1 day')->format('Y-m-d H:i:s')
        );

        $turnos = CalculadoraTurnos::turnosDelDia(
            $fecha,
            $consultorio->getHorarioApertura(),
            $consultorio->getHorarioCierre(),
            $ocupadas,
            new DateTimeImmutable()
        );

        return new RespuestaDisponibilidad(
            $fecha,
            $consultorio->getHorarioApertura(),
            $consultorio->getHorarioCierre(),
            Reserva::DURACION_MINUTOS,
            array_map(static fn(array $turno) => new TurnoDisponible($turno["hora"], $turno["disponible"]), $turnos)
        );
    }

    /**
     * Si el profesional tiene consultorio, el turno completo debe caer dentro
     * de su horario de atencion. Sin consultorio cargado no hay horario contra
     * el cual validar.
     */
    private function validarHorarioDeAtencion(Reserva $reserva): void {
        $consultorio = $this->consultorioRepo->obtenerPorProfesional($reserva->getIdProfesional());
        if($consultorio === null) {
            return;
        }

        $inicio = $reserva->inicio();
        $fin = $reserva->fin();
        $terminaElMismoDia = $inicio->format('Y-m-d') === $fin->format('Y-m-d');

        if(!$terminaElMismoDia || !$consultorio->atiendeEntre($inicio->format('H:i'), $fin->format('H:i'))) {
            throw new BusinessValidationException(
                "El profesional atiende de {$consultorio->getHorarioApertura()} a {$consultorio->getHorarioCierre()}"
                    . " y cada turno dura " . Reserva::DURACION_MINUTOS . " minutos",
                'fecha_reserva'
            );
        }
    }

    /** @param array<string, mixed> $detalle */
    private function auditar(Operacion $operacion, int $id, Reserva $reserva, array $detalle): void {
        $this->auditoria->registrar($operacion, $id, $detalle, [$reserva->getIdPaciente(), $reserva->getIdProfesional()]);
    }

    /** @return array<string, string> */
    private static function datosAuditables(Reserva $reserva): array {
        return ["fecha_reserva" => $reserva->getFechaReserva(), "estado" => $reserva->getEstadoReserva()];
    }

    /**
     * Relee la reserva con sus participantes resueltos, para que los endpoints
     * de escritura devuelvan la misma forma que los de lectura. El null solo
     * seria posible si la fila desaparecio entre la escritura y esta consulta.
     */
    private function respuestaDetallada(int $id): RespuestaReserva {
        $detallada = $this->repo->obtenerDetalladaPorId($id);
        if($detallada === null) {
            throw new ReservaNotFoundException($id);
        }

        return ReservaMapper::toResponse($detallada);
    }
}
