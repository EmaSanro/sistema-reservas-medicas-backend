<?php
namespace App\Admin\Service;

use App\Admin\Repository\CorreosRepository;
use App\Admin\Repository\MetricasRepository;
use App\Auth\Model\Roles;
use App\Reservas\Mapper\ReservaMapper;
use App\Reservas\Model\EstadoReserva;
use App\Reservas\Repository\ReservasRepository;
use DateTimeImmutable;

class MetricasService {
    private const MESES = 12;
    private const PROXIMOS_TURNOS = 5;
    private const ROLES = [Roles::PACIENTE, Roles::PROFESIONAL, Roles::ADMIN];

    public function __construct(
        private MetricasRepository $repo,
        private ReservasRepository $reservas,
        private CorreosRepository $correos,
    ) {}

    /** @return array<string, mixed> */
    public function resumen(): array {
        $inicioDelMes = new DateTimeImmutable('first day of this month midnight');
        $desde = $inicioDelMes->modify('-' . (self::MESES - 1) . ' months');
        $meses = array_map(static fn(int $i): string => $desde->modify("+{$i} months")->format('Y-m'), range(0, self::MESES - 1));

        return [
            "usuarios" => $this->usuarios(),
            "altas_por_mes" => $this->altas($meses, $desde->format('Y-m-d')),
            "profesionales_por_profesion" => array_map(static fn(array $f): array => [
                "profesion" => $f["profesion"],
                "activos" => (int) $f["activos"],
                "inactivos" => (int) $f["inactivos"],
            ], $this->repo->profesionalesPorProfesion()),
            "reservas" => $this->reservasResumen($meses, $desde->format('Y-m-d'), $inicioDelMes->modify('+1 month')->format('Y-m-d')),
            "proximos_turnos" => array_map(ReservaMapper::toResponse(...), $this->reservas->proximas(self::PROXIMOS_TURNOS)),
            "correos_por_enviar" => $this->correos->contarPorEnviar(),
        ];
    }

    /** @return array{total: int, por_rol: array<string, array{activos: int, inactivos: int}>} */
    private function usuarios(): array {
        $porRol = array_fill_keys(self::ROLES, ["activos" => 0, "inactivos" => 0]);
        $total = 0;
        foreach ($this->repo->usuariosPorRolYEstado() as $fila) {
            $porRol[$fila["rol"]][$fila["activo"] ? "activos" : "inactivos"] = (int) $fila["cantidad"];
            $total += (int) $fila["cantidad"];
        }

        return ["total" => $total, "por_rol" => $porRol];
    }

    /**
     * @param list<string> $meses
     * @return list<array<string, string|int>>
     */
    private function altas(array $meses, string $desde): array {
        $porMes = array_fill_keys($meses, array_fill_keys(self::ROLES, 0));
        foreach ($this->repo->altasPorMes($desde) as $fila) {
            if (isset($porMes[$fila["mes"]])) {
                $porMes[$fila["mes"]][$fila["rol"]] = (int) $fila["cantidad"];
            }
        }

        return array_map(static fn(string $mes): array => ["mes" => $mes] + $porMes[$mes], $meses);
    }

    /**
     * @param list<string> $meses
     * @return array<string, mixed>
     */
    private function reservasResumen(array $meses, string $desde, string $hasta): array {
        $porEstado = array_fill_keys(EstadoReserva::todos(), 0);
        foreach ($this->repo->reservasPorEstado() as $fila) {
            $porEstado[$fila["estado"]] = (int) $fila["cantidad"];
        }

        $porMes = array_fill_keys($meses, 0);
        foreach ($this->repo->reservasPorMes($desde, $hasta) as $fila) {
            if (isset($porMes[$fila["mes"]])) {
                $porMes[$fila["mes"]] = (int) $fila["cantidad"];
            }
        }

        return [
            "total" => array_sum($porEstado),
            "por_estado" => $porEstado,
            "por_mes" => array_map(static fn(string $mes): array => ["mes" => $mes, "cantidad" => $porMes[$mes]], $meses),
        ];
    }
}
