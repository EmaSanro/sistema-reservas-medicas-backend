<?php

namespace App\Profesionales\Repository;

use App\Auth\Model\Roles;
use App\Auth\Model\Usuario;
use App\Profesionales\Model\Profesional;
use App\Profesionales\Validators\ProfesionalSearchValidator;
use App\Shared\Repository;
use App\Shared\Search\SearchQueryBuilder;

class ProfesionalesRepository extends Repository
{

    protected function getTableName(): string
    {
        return "profesional";
    }

    protected function getEntityClass(): string
    {
        return Profesional::class;
    }

    public function listar(array $filtros = [], int $page = 1, int $limit = 10, bool $soloActivos = false): array
    {
        $built = SearchQueryBuilder::build(ProfesionalSearchValidator::definitions(), $filtros);

        $joins = array_merge(["JOIN profesional p ON u.id = p.idprofesional"], $built['joins']);
        $where = array_merge(["u.rol = :rol"], $built['where']);
        $params = array_merge(["rol" => Roles::PROFESIONAL], $built['params']);
        if ($soloActivos) {
            $where[] = "u.activo = 1";
        }

        $sql = "SELECT " . Usuario::columnasSelect('u') . ", p.profesion FROM usuario u "
             . implode(" ", $joins)
             . " WHERE " . implode(" AND ", $where)
             . " ORDER BY u.id"; // sin orden fijo, una pagina podria repetir u omitir filas

        return $this->findPaginatedByQuery($sql, $params, $page, $limit);
    }

    /**
     * @param bool $soloActivos true para las vistas publicas: un profesional
     *                          dado de baja se trata como inexistente
     */
    public function obtenerPorId(int $id, bool $soloActivos = false): Profesional|null
    {
        $sql = "SELECT " . Usuario::columnasSelect('u') . ", p.profesion
                FROM usuario u
                JOIN profesional p ON u.id = p.idprofesional
                WHERE u.id = :id";
        if ($soloActivos) {
            $sql .= " AND u.activo = 1";
        }

        return $this->findOneByQuery($sql, ["id" => $id]);
    }

    /**
     * Verifica si existe un profesional activo con el id dado.
     * Sin hidratar la entidad — pensado para chequeos previos a una operacion
     * (ej. antes de crear una reserva).
     */
    public function existePorId(int $id): bool
    {
        $sql = "SELECT 1 FROM profesional p
                INNER JOIN usuario u ON u.id = p.idprofesional
                WHERE p.idprofesional = :id AND u.activo = 1
                LIMIT 1";
        return $this->existsByQuery($sql, ["id" => $id]);
    }

    public function actualizarProfesional(int $id, Profesional $profesional): Profesional
    {
        try {
            $this->db->beginTransaction();

            $stmtUsuario = $this->db->prepare("
                UPDATE usuario
                SET nombre = :nombre, apellido = :apellido, email = :email, telefono = :telefono
                WHERE id = :id AND rol = :rol
            ");
            $stmtUsuario->execute([
                "nombre"   => $profesional->getNombre(),
                "apellido" => $profesional->getApellido(),
                "email"    => $profesional->getEmail(),
                "telefono" => $profesional->getTelefono(),
                "id"       => $id,
                "rol"      => Roles::PROFESIONAL,
            ]);

            $stmtProfesional = $this->db->prepare(
                "UPDATE profesional SET profesion = :profesion WHERE idprofesional = :idprofesional"
            );
            $stmtProfesional->execute([
                "profesion"     => $profesional->getProfesion(),
                "idprofesional" => $id,
            ]);

            $this->db->commit();

            $profesional->setId($id);
            return $profesional;
        } catch (\Throwable $e) {
            if ($this->db->inTransaction()) {
                $this->db->rollBack();
            }
            throw $this->translateException($e);
        }
    }
}
