<?php

namespace App\Reservas\Repository;

use App\Auth\Model\Roles;
use App\Profesionales\Exceptions\ProfesionalNotFoundException;
use App\Reservas\Exceptions\ReservaNotFoundException;
use App\Reservas\Exceptions\UsuarioConReservaException;
use App\Reservas\Model\EstadoReserva;
use App\Reservas\Model\RecordatorioReserva;
use App\Reservas\Model\Reserva;
use App\Reservas\Model\ReservaConParticipantes;
use App\Reservas\Validators\ReservaSearchValidator;
use App\Shared\Exceptions\ConflictException;
use App\Shared\Repository;
use App\Shared\Search\SearchQueryBuilder;
use PDO;

class ReservasRepository extends Repository
{
    /**
     * Tablas de la proyeccion con participantes. Los JOIN son internos y no
     * LEFT a proposito: ambas FK son NOT NULL y estan enforced, y las bajas de
     * usuario son logicas (activo = 0), asi que la fila nunca desaparece.
     *
     * Los alias (r, pac, prof, p) son los que asume
     * ReservaConParticipantes::columnasSelect().
     */
    private const FROM_CON_PARTICIPANTES = "
        FROM reservas r
        JOIN usuario pac ON pac.id = r.idpaciente
        JOIN usuario prof ON prof.id = r.idprofesional
        JOIN profesional p ON p.idprofesional = r.idprofesional
    ";

    /** Los JOIN de la proyeccion no descartan filas (ver arriba): el total se cuenta sin ellos. */
    private const SQL_CONTEO = "SELECT r.id FROM reservas r";

    /** Las mas recientes primero; el id desempata para que la paginacion sea estable. */
    private const ORDEN = " ORDER BY r.fecha_reserva DESC, r.id DESC";

    protected function getTableName(): string
    {
        return "reservas";
    }

    protected function getEntityClass(): string
    {
        return Reserva::class;
    }

    /**
     * SELECT + JOINs base de la proyeccion. Sin WHERE: lo agrega cada consulta.
     */
    private static function sqlConParticipantes(): string
    {
        return "SELECT " . ReservaConParticipantes::columnasSelect() . self::FROM_CON_PARTICIPANTES;
    }

    public function obtenerReservasPorUsuarioId(int $id, string $rol, int $page = 1, int $limit = 10): array
    {
        $columna = ($rol == Roles::PACIENTE) ? "r.idpaciente" : "r.idprofesional";
        $where = " WHERE $columna = :id";
        $sql = self::sqlConParticipantes() . $where . self::ORDEN;

        return $this->findPaginatedByQueryAs(
            $sql,
            static fn(array $row): ReservaConParticipantes => ReservaConParticipantes::fromDatabase($row),
            ["id" => $id],
            $page,
            $limit,
            self::SQL_CONTEO . $where
        );
    }

    public function listar(array $filtros = [], int $page = 1, int $limit = 10): array
    {
        $built = SearchQueryBuilder::build(ReservaSearchValidator::definitions(), $filtros);

        $filtro = $built['joins'] === [] ? "" : " " . implode(" ", $built['joins']);
        if(!empty($built['where'])) {
            $filtro .= " WHERE " . implode(" AND ", $built['where']);
        }
        $sql = self::sqlConParticipantes() . $filtro . self::ORDEN;

        return $this->findPaginatedByQueryAs(
            $sql,
            static fn(array $row): ReservaConParticipantes => ReservaConParticipantes::fromDatabase($row),
            $built['params'],
            $page,
            $limit,
            self::SQL_CONTEO . $filtro
        );
    }

    /**
     * Una reserva con sus participantes resueltos. La usan los endpoints de
     * escritura para devolver la misma forma que los de lectura.
     */
    public function obtenerDetalladaPorId(int $id): ?ReservaConParticipantes
    {
        $row = $this->fetchOneRow(self::sqlConParticipantes() . " WHERE r.id = :id", ["id" => $id]);
        return $row === null ? null : ReservaConParticipantes::fromDatabase($row);
    }

    /**
     * Inserta la reserva solo si el turno sigue libre.
     *
     * Chequeo e INSERT van en una misma transaccion, con las filas de los dos
     * participantes bloqueadas: sin eso, dos requests simultaneos por el mismo
     * turno pasarian ambos el chequeo y quedaria el profesional con dos
     * pacientes a la misma hora.
     *
     * @throws UsuarioConReservaException si el paciente o el profesional ya
     *         tienen una reserva confirmada que se pisa con esta
     */
    public function reservar(Reserva $reserva): Reserva
    {
        return $this->runInTransaction(function () use ($reserva): Reserva {
            $this->bloquearAgendas($reserva);
            $this->asegurarTurnoLibre($reserva);

            $id = $this->insertAndGetId(
                "INSERT INTO reservas(idprofesional, idpaciente, fecha_reserva, estado)
                 VALUES(:idprofesional, :idpaciente, :fecha_reserva, :estado)",
                [
                    "idprofesional" => $reserva->getIdProfesional(),
                    "idpaciente" => $reserva->getIdPaciente(),
                    "fecha_reserva" => $reserva->getFechaReserva(),
                    "estado" => $reserva->getEstadoReserva(),
                ]
            );
            $reserva->setId($id);

            return $reserva;
        });
    }

    /**
     * Aplica $cambio sobre la reserva releida y bloqueada, y persiste fecha y
     * estado. Releerla es lo que evita pisar lo que otro request haya hecho
     * mientras tanto (ej. revivir un turno que el paciente acaba de cancelar).
     *
     * Si queda confirmada vuelve a verificar, bajo el mismo bloqueo que
     * reservar(), que el turno este libre.
     *
     * @param Reserva $leida la reserva tal como se leyo: solo se usan su id y sus participantes, que no cambian
     * @param callable(Reserva): void $cambio
     * @throws UsuarioConReservaException
     */
    public function actualizarReserva(Reserva $leida, callable $cambio): Reserva
    {
        return $this->runInTransaction(function () use ($leida, $cambio): Reserva {
            $id = $leida->getId();
            // Las cuentas antes que la reserva: el mismo orden que la baja de usuario.
            $activos = $this->bloquearUsuarios([$leida->getIdPaciente(), $leida->getIdProfesional()]);

            /** @var Reserva|null $reserva */
            $reserva = $this->findOneByQuery("SELECT * FROM reservas WHERE id = :id FOR UPDATE", ["id" => $id]);
            if ($reserva === null) {
                throw new ReservaNotFoundException($id);
            }
            $cambio($reserva);

            if ($reserva->estaConfirmada()) {
                $this->asegurarCuentasActivas($reserva, $activos);
                $this->asegurarTurnoLibre($reserva, $id);
            }

            // fecha_cancelacion se completa la primera vez que pasa a Cancelada.
            $this->prepareAndExecute(
                "UPDATE reservas
                 SET fecha_reserva = :fecha_reserva,
                     estado = :estado,
                     fecha_cancelacion = IF(:es_cancelada, COALESCE(fecha_cancelacion, NOW()), fecha_cancelacion)
                 WHERE id = :id",
                [
                    "fecha_reserva" => $reserva->getFechaReserva(),
                    "estado" => $reserva->getEstadoReserva(),
                    "es_cancelada" => (int) ($reserva->getEstadoReserva() === EstadoReserva::CANCELADA),
                    "id" => $id,
                ]
            );

            return $reserva;
        });
    }

    /**
     * Reserva CONFIRMADA del paciente o del profesional que se pisa con el
     * turno pedido, o null si esta libre. Dos turnos se pisan cuando sus
     * inicios estan a menos de la duracion de un turno. Las reservas
     * canceladas o ya ocurridas no bloquean.
     *
     * @param int|null $excluirId la propia reserva, cuando se la esta reprogramando
     */
    public function buscarSolapamiento(Reserva $reserva, ?int $excluirId = null): ?Reserva
    {
        $duracion = '+' . Reserva::DURACION_MINUTOS . ' minutes';
        $inicio = $reserva->inicio();

        $sql = "SELECT * FROM reservas
                WHERE (idpaciente = :idpaciente OR idprofesional = :idprofesional)
                  AND estado = :estado
                  AND fecha_reserva > :desde
                  AND fecha_reserva < :hasta";
        $params = [
            "idpaciente" => $reserva->getIdPaciente(),
            "idprofesional" => $reserva->getIdProfesional(),
            "estado" => EstadoReserva::CONFIRMADA,
            "desde" => $inicio->modify('-' . Reserva::DURACION_MINUTOS . ' minutes')->format('Y-m-d H:i:s'),
            "hasta" => $inicio->modify($duracion)->format('Y-m-d H:i:s'),
        ];

        if ($excluirId !== null) {
            $sql .= " AND id <> :excluir";
            $params["excluir"] = $excluirId;
        }

        return $this->findOneByQuery($sql . " LIMIT 1", $params);
    }

    /**
     * Reservas confirmadas que empiezan entre $desde y $hasta (exclusivos) y
     * ocupan la agenda del profesional o, si se indica, del paciente.
     *
     * @return list<Reserva>
     */
    public function confirmadasEntre(int $idProfesional, ?int $idPaciente, string $desde, string $hasta): array
    {
        $participantes = "idprofesional = :idprofesional";
        $params = [
            "idprofesional" => $idProfesional,
            "estado" => EstadoReserva::CONFIRMADA,
            "desde" => $desde,
            "hasta" => $hasta,
        ];
        if ($idPaciente !== null) {
            $participantes .= " OR idpaciente = :idpaciente";
            $params["idpaciente"] = $idPaciente;
        }

        return $this->findByQuery(
            "SELECT * FROM reservas
             WHERE ({$participantes})
               AND estado = :estado
               AND fecha_reserva > :desde
               AND fecha_reserva < :hasta",
            $params
        );
    }

    /**
     * Cancela la reserva si sigue confirmada. Devuelve false si ya no lo
     * estaba (otro request la modifico primero).
     */
    public function cancelarReserva(int $id): bool
    {
        return $this->executeQuery(
            "UPDATE reservas SET estado = :estado, fecha_cancelacion = NOW()
             WHERE id = :id AND estado = :estadoActual",
            ["estado" => EstadoReserva::CANCELADA, "id" => $id, "estadoActual" => EstadoReserva::CONFIRMADA]
        );
    }

    /**
     * Bloquea las filas de usuario hasta el fin de la transaccion, para
     * serializar las escrituras sobre sus agendas. Siempre en orden de id: dos
     * transacciones que comparten usuarios los bloquean en el mismo orden y no
     * pueden trabarse entre si.
     *
     * @param list<int> $ids
     * @return array<int, bool> id => si la cuenta sigue activa
     */
    public function bloquearUsuarios(array $ids): array
    {
        $ids = array_unique($ids);
        sort($ids);

        $activos = [];
        foreach ($ids as $id) {
            $fila = $this->fetchOneRow("SELECT activo FROM usuario WHERE id = :id FOR UPDATE", ["id" => $id]);
            $activos[$id] = (bool) ($fila["activo"] ?? false);
        }

        return $activos;
    }

    /**
     * Bloquea las dos agendas y verifica, ya con el bloqueo tomado, que ninguna
     * cuenta haya sido dada de baja: sin esto una reserva podria entrar justo
     * mientras un admin cancela las del usuario.
     */
    private function bloquearAgendas(Reserva $reserva): void
    {
        $this->asegurarCuentasActivas(
            $reserva,
            $this->bloquearUsuarios([$reserva->getIdPaciente(), $reserva->getIdProfesional()])
        );
    }

    /** @param array<int, bool> $activos resultado de bloquearUsuarios() */
    private function asegurarCuentasActivas(Reserva $reserva, array $activos): void
    {
        if (!$activos[$reserva->getIdProfesional()]) {
            throw new ProfesionalNotFoundException($reserva->getIdProfesional());
        }
        if (!$activos[$reserva->getIdPaciente()]) {
            throw new ConflictException("La cuenta del paciente está dada de baja");
        }
    }

    /**
     * Turnos confirmados que todavia no ocurrieron, del usuario como paciente
     * o como profesional.
     *
     * @return list<ReservaConParticipantes>
     */
    public function confirmadasFuturasDe(int $idUsuario): array
    {
        return $this->confirmadasFuturas(
            " AND (r.idpaciente = :paciente OR r.idprofesional = :profesional)",
            ["paciente" => $idUsuario, "profesional" => $idUsuario]
        );
    }

    /** @return list<ReservaConParticipantes> */
    public function proximas(int $limite): array
    {
        return $this->confirmadasFuturas("", [], " LIMIT " . max(1, $limite));
    }

    /**
     * @param array<string, int> $params
     * @return list<ReservaConParticipantes>
     */
    private function confirmadasFuturas(string $condicion, array $params, string $limite = ""): array
    {
        $filas = $this->fetchRows(
            self::sqlConParticipantes() . " WHERE r.estado = :estado AND r.fecha_reserva > NOW()"
                . $condicion . " ORDER BY r.fecha_reserva, r.id" . $limite,
            ["estado" => EstadoReserva::CONFIRMADA] + $params
        );

        return array_map(static fn(array $row): ReservaConParticipantes => ReservaConParticipantes::fromDatabase($row), $filas);
    }

    private function asegurarTurnoLibre(Reserva $reserva, ?int $excluirId = null): void
    {
        $conflicto = $this->buscarSolapamiento($reserva, $excluirId);
        if ($conflicto === null) {
            return;
        }

        throw new UsuarioConReservaException(
            $conflicto->getIdPaciente() === $reserva->getIdPaciente()
                ? "El paciente ya tiene una reserva que se superpone con ese horario"
                : "El profesional ya tiene una reserva que se superpone con ese horario"
        );
    }

    /**
     * Reservas CONFIRMADAS de mañana que todavía no se notificaron.
     *
     * @return list<RecordatorioReserva>
     */
    public function recordatoriosPendientes(): array
    {
        $sql = "
            SELECT r.id,
                   r.idpaciente,
                   r.idprofesional,
                   r.fecha_reserva,
                   CONCAT(pac.nombre, ' ', pac.apellido) AS paciente,
                   pac.email,
                   pac.telefono,
                   CONCAT(prof.nombre, ' ', prof.apellido) AS profesional
            FROM reservas r
            JOIN usuario pac  ON pac.id  = r.idpaciente
            JOIN usuario prof ON prof.id = r.idprofesional
            WHERE r.fecha_reserva >= CURDATE() + INTERVAL 1 DAY
              AND r.fecha_reserva < CURDATE() + INTERVAL 2 DAY
              AND r.notificado = 0
              AND r.estado = :estado
        ";
        $stmt = $this->prepareAndExecute($sql, ["estado" => EstadoReserva::CONFIRMADA]);
        $rows = $stmt->fetchAll(PDO::FETCH_ASSOC);

        return array_map(
            static fn(array $row): RecordatorioReserva => RecordatorioReserva::fromDatabase($row),
            $rows
        );
    }

    public function marcarComoNotificado(int $id): void
    {
        $reserva = $this->db->prepare("
            UPDATE reservas SET notificado = 1 WHERE id = :id");
        $reserva->execute(["id" => $id]);
    }
}
