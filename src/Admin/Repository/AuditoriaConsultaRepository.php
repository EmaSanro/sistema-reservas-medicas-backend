<?php
namespace App\Admin\Repository;

use App\Admin\Validators\AuditoriaSearchValidator;
use App\Shared\Repository;
use App\Shared\Search\SearchQueryBuilder;
use LogicException;

/** Lectura de la auditoria. La escritura esta en App\Auditoria. */
class AuditoriaConsultaRepository extends Repository {

    protected function getTableName(): string {
        return "auditoria";
    }

    protected function getEntityClass(): string {
        throw new LogicException("auditoria no mapea a una entidad");
    }

    /**
     * @param array<string, string> $filtros ya validados
     * @return array{data: list<array<string, mixed>>, total: int}
     */
    public function listar(array $filtros, int $page, int $limit): array {
        $built = SearchQueryBuilder::build(AuditoriaSearchValidator::definitions(), array_diff_key($filtros, ['usuario' => true]));
        $where = $built['where'];
        $params = $built['params'];

        // "usuario": lo que hizo esa cuenta y lo que se hizo sobre ella.
        if (isset($filtros['usuario'])) {
            $where[] = "(actor_id = :usuario_actor OR CAST(:usuario_detalle AS UNSIGNED) MEMBER OF (detalle->'$.usuarios'))";
            $params['usuario_actor'] = $filtros['usuario'];
            $params['usuario_detalle'] = $filtros['usuario'];
        }

        $sql = "SELECT id, operacion, entidad, entidad_id, actor_id, actor_nombre, actor_rol, resultado, detalle, ip, created_at
                FROM auditoria"
            . ($where === [] ? "" : " WHERE " . implode(" AND ", $where))
            . " ORDER BY id DESC";

        return $this->findPaginatedByQueryAs($sql, static fn(array $row): array => $row, $params, $page, $limit);
    }

    /**
     * Nombre actual de cada cuenta. Las bajas son logicas, asi que tambien
     * aparecen las cuentas inactivas.
     *
     * @param list<int> $ids
     * @return array<int, array{id: int, nombre: string, rol: string}> por id
     */
    public function personas(array $ids): array {
        if ($ids === []) {
            return [];
        }

        $marcas = implode(",", array_fill(0, count($ids), "?"));
        $personas = [];
        foreach ($this->fetchRows("SELECT id, nombre, apellido, rol FROM usuario WHERE id IN ({$marcas})", $ids) as $fila) {
            $id = (int) $fila["id"];
            $personas[$id] = ["id" => $id, "nombre" => "{$fila['nombre']} {$fila['apellido']}", "rol" => $fila["rol"]];
        }
        return $personas;
    }
}
