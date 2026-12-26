<?php

namespace App\Pacientes\Repository;

use App\Auth\Exceptions\UserAlreadyInactiveException;
use App\Auth\Model\Roles;
use App\Auth\Model\Usuario;
use App\Pacientes\Exceptions\PacienteNotFoundException;
use App\Pacientes\Validators\PacienteSearchValidator;
use App\Reservas\Model\EstadoReserva;
use App\Shared\Repository;
use App\Shared\Search\SearchQueryBuilder;
use PDO;

class PacientesRepository extends Repository
{

    protected function getTableName(): string
    {
        return "usuario";
    }

    protected function getEntityClass(): string
    {
        return Usuario::class;
    }

    /**
     * @param int|null $atendidoPor si viene, solo los pacientes vinculados a
     *                              ese profesional (ver condicionAtendidoPor)
     */
    public function listar(array $filtros = [], int $page = 1, int $limit = 10, ?int $atendidoPor = null): array
    {
        $built = SearchQueryBuilder::build(PacienteSearchValidator::definitions(), $filtros);

        $where = array_merge(["rol = :rol"], $built['where']);
        $params = array_merge(["rol" => Roles::PACIENTE], $built['params']);

        if ($atendidoPor !== null) {
            [$condicion, $paramsCondicion] = self::condicionAtendidoPor($atendidoPor);
            $where[] = $condicion;
            $params += $paramsCondicion;
        }

        $sql = "SELECT " . Usuario::columnasSelect() . " FROM usuario WHERE " . implode(" AND ", $where);
        return $this->findPaginatedByQuery($sql, $params, $page, $limit);
    }

    /**
     * @param int|null $atendidoPor si viene, devuelve null cuando el paciente
     *                              no esta vinculado a ese profesional
     */
    public function obtenerPorId(int $id, ?int $atendidoPor = null): Usuario|null
    {
        $sql = "SELECT " . Usuario::columnasSelect() . " FROM usuario WHERE id = :id AND rol = :rol";
        $params = ["id" => $id, "rol" => Roles::PACIENTE];

        if ($atendidoPor !== null) {
            [$condicion, $paramsCondicion] = self::condicionAtendidoPor($atendidoPor);
            $sql .= " AND " . $condicion;
            $params += $paramsCondicion;
        }

        return $this->findOneByQuery($sql, $params);
    }

    /**
     * Unico lugar donde se define que un paciente "fue atendido" por un
     * profesional: tiene con el al menos una reserva en estado vinculante
     * (EstadoReserva::vinculantes). Asume que la tabla usuario no tiene alias.
     *
     * @return array{0: string, 1: array<string, mixed>} condicion SQL y sus parametros
     */
    private static function condicionAtendidoPor(int $idProfesional): array
    {
        $params = ["atendido_por" => $idProfesional];
        $placeholders = [];
        foreach (EstadoReserva::vinculantes() as $i => $estado) {
            $params["estado_vinculante_{$i}"] = $estado;
            $placeholders[] = ":estado_vinculante_{$i}";
        }

        $condicion = "EXISTS (
            SELECT 1 FROM reservas r
            WHERE r.idpaciente = usuario.id
              AND r.idprofesional = :atendido_por
              AND r.estado IN (" . implode(", ", $placeholders) . ")
        )";

        return [$condicion, $params];
    }
    
    public function registrarPaciente(Usuario $usuario, string $passwordHash): Usuario
    {
        try {
            $this->db->beginTransaction();
            $stmtUsuario = $this->db->prepare(
                        "INSERT INTO usuario(nombre, apellido, rol, email, telefono, activo, password) 
                        VALUES(:nombre,:apellido,:rol,:email,:telefono,:activo,:password)");
            $stmtUsuario->execute([
                "nombre" => $usuario->getNombre(),
                "apellido" => $usuario->getApellido(),
                "rol" => Roles::PACIENTE,
                "email" => $usuario->getEmail(),
                "telefono" => $usuario->getTelefono(),
                "activo" => $usuario->isActivo(),
                "password" => $passwordHash
            ]);

            $id = $this->db->lastInsertId();

            $this->db->commit();

            $usuario->setId((int) $id);

            return $usuario;
        } catch (\Throwable $e) {
            if ($this->db->inTransaction()) {
                $this->db->rollBack();
            }
            throw $this->translateException($e);
        }
    }

    public function actualizarPaciente(int $id, Usuario $usuario): Usuario
    {
        try {
            $this->db->beginTransaction();

            $query = "UPDATE usuario SET nombre = :nombre, apellido = :apellido, email = :email, telefono = :telefono";
            $params = [
                "nombre" => $usuario->getNombre(), 
                "apellido" => $usuario->getApellido(), 
                "email" => $usuario->getEmail(), 
                "telefono" => $usuario->getTelefono()
            ];

            $query .= " WHERE id = :id AND rol = :rol";
            $params["id"] = $id;
            $params["rol"] = Roles::PACIENTE;
            $stmtUsuario = $this->db->prepare($query);
            $stmtUsuario->execute($params);

            $this->db->commit();
            $usuario->setId($id);

            return $usuario;
        } catch (\Throwable $e) {
            if ($this->db->inTransaction()) {
                $this->db->rollBack();
            }
            throw $this->translateException($e);
        }
    }

    public function darDeBajaPaciente(int $id, string $motivo): void
    {
        $pac = $this->db->prepare("
            UPDATE usuario SET activo = false, motivo_baja = :motivo, fecha_baja = NOW()
            WHERE id = :id AND rol = :rol AND activo = true
        ");
        $pac->execute(["motivo" => $motivo, "id" => $id, "rol" => Roles::PACIENTE]);
        if ($pac->rowCount() === 0) {
            $stmtCheck = $this->db->prepare("
                SELECT activo FROM usuario 
                WHERE id = :id AND rol = :rol
            ");
            $stmtCheck->execute(["id" => $id, "rol" => Roles::PACIENTE]);
            $usuario = $stmtCheck->fetch(PDO::FETCH_ASSOC);

            if (!$usuario) {
                throw new PacienteNotFoundException($id);
            }
            if (!$usuario["activo"]) {
                throw new UserAlreadyInactiveException("El paciente ya se encuentra inactivo!");
            }

            throw new \Exception("No se pudo dar de baja el paciente");
        }
    }
}
