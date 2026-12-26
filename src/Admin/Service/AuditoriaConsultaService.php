<?php
namespace App\Admin\Service;

use App\Admin\DTOs\Response\RespuestaEventoAuditoria;
use App\Admin\Mapper\AdminMapper;
use App\Admin\Repository\AuditoriaConsultaRepository;

class AuditoriaConsultaService {

    public function __construct(private AuditoriaConsultaRepository $repo) {}

    /**
     * @param array<string, string> $filtros ya validados
     * @return array{data: list<RespuestaEventoAuditoria>, total: int}
     */
    public function listar(array $filtros, int $page, int $limit): array {
        $paginado = $this->repo->listar($filtros, $page, $limit);

        // El evento guarda ids: los nombres se buscan juntos, en una sola consulta.
        $ids = array_map(self::idsDe(...), $paginado['data']);
        $personas = $this->repo->personas(array_values(array_unique(array_merge(...$ids))));

        $paginado['data'] = array_map(
            static fn(array $fila, array $propios): RespuestaEventoAuditoria => AdminMapper::toRespuestaEvento(
                $fila,
                array_values(array_filter(array_map(static fn(int $id): ?array => $personas[$id] ?? null, $propios))),
            ),
            $paginado['data'],
            $ids,
        );
        return $paginado;
    }

    /**
     * @param array<string, mixed> $fila
     * @return list<int>
     */
    private static function idsDe(array $fila): array {
        $detalle = $fila["detalle"] === null ? [] : json_decode($fila["detalle"], true);
        return array_map('intval', $detalle["usuarios"] ?? []);
    }
}
