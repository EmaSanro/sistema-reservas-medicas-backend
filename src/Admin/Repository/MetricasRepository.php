<?php
namespace App\Admin\Repository;

use App\Shared\Repository;
use LogicException;

/** Agregados para el resumen del panel. */
class MetricasRepository extends Repository {

    protected function getTableName(): string {
        return "usuario";
    }

    protected function getEntityClass(): string {
        throw new LogicException("Las metricas no mapean a una entidad");
    }

    /** @return list<array{rol: string, activo: int, cantidad: int}> */
    public function usuariosPorRolYEstado(): array {
        return $this->fetchRows("SELECT rol, activo, COUNT(*) AS cantidad FROM usuario GROUP BY rol, activo");
    }

    /**
     * Las cuentas sin created_at (anteriores a la columna) no se cuentan.
     *
     * @return list<array{mes: string, rol: string, cantidad: int}>
     */
    public function altasPorMes(string $desde): array {
        return $this->fetchRows(
            "SELECT DATE_FORMAT(created_at, '%Y-%m') AS mes, rol, COUNT(*) AS cantidad
             FROM usuario WHERE created_at >= :desde
             GROUP BY mes, rol",
            ["desde" => $desde]
        );
    }

    /** @return list<array{profesion: string, activos: int, inactivos: int}> */
    public function profesionalesPorProfesion(): array {
        return $this->fetchRows(
            "SELECT p.profesion, SUM(u.activo = 1) AS activos, SUM(u.activo = 0) AS inactivos
             FROM profesional p
             JOIN usuario u ON u.id = p.idprofesional
             GROUP BY p.profesion
             ORDER BY activos DESC, p.profesion"
        );
    }

    /** @return list<array{estado: string, cantidad: int}> */
    public function reservasPorEstado(): array {
        return $this->fetchRows("SELECT estado, COUNT(*) AS cantidad FROM reservas GROUP BY estado");
    }

    /** @return list<array{mes: string, cantidad: int}> */
    public function reservasPorMes(string $desde, string $hasta): array {
        return $this->fetchRows(
            "SELECT DATE_FORMAT(fecha_reserva, '%Y-%m') AS mes, COUNT(*) AS cantidad
             FROM reservas WHERE fecha_reserva >= :desde AND fecha_reserva < :hasta
             GROUP BY mes",
            ["desde" => $desde, "hasta" => $hasta]
        );
    }
}
