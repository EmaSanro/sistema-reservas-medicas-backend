<?php
namespace App\Admin\Repository;

use App\Admin\Validators\UsuarioSearchValidator;
use App\Auth\Model\Roles;
use App\Auth\Model\Usuario;
use App\Profesionales\Model\Profesional;
use App\Shared\Repository;
use App\Shared\Search\SearchQueryBuilder;

/**
 * Consultas sobre usuarios de cualquier rol, exclusivas del panel. Nunca
 * proyecta la columna password.
 */
class AdminUsuariosRepository extends Repository {

    private const SELECT = "
        SELECT u.id, u.nombre, u.apellido, u.rol, u.email, u.telefono, u.activo, u.motivo_baja,
               u.fecha_baja, u.created_at, u.debe_cambiar_password, p.profesion
        FROM usuario u
        LEFT JOIN profesional p ON p.idprofesional = u.id
    ";

    protected function getTableName(): string {
        return "usuario";
    }

    protected function getEntityClass(): string {
        return Usuario::class;
    }

    /**
     * @param array<string, string> $filtros ya validados
     * @return array{data: list<array<string, mixed>>, total: int}
     */
    public function listar(array $filtros, int $page, int $limit): array {
        $built = SearchQueryBuilder::build(UsuarioSearchValidator::definitions(), $filtros);
        $sql = self::SELECT
            . ($built['where'] === [] ? "" : " WHERE " . implode(" AND ", $built['where']))
            . " ORDER BY u.id DESC";

        return $this->findPaginatedByQueryAs($sql, static fn(array $row): array => $row, $built['params'], $page, $limit);
    }

    /** @return array<string, mixed>|null */
    public function obtener(int $id): ?array {
        return $this->fetchOneRow(self::SELECT . " WHERE u.id = :id", ["id" => $id]);
    }

    /**
     * Alta hecha por un admin: la cuenta nace obligada a cambiar la contraseña.
     *
     * @return int id de la cuenta creada
     */
    public function crear(Usuario $usuario, string $passwordHash): int {
        return $this->runInTransaction(function () use ($usuario, $passwordHash): int {
            $id = $this->insertAndGetId(
                "INSERT INTO usuario (nombre, apellido, rol, email, telefono, password, activo, debe_cambiar_password)
                 VALUES (:nombre, :apellido, :rol, :email, :telefono, :password, TRUE, TRUE)",
                [
                    "nombre" => $usuario->getNombre(),
                    "apellido" => $usuario->getApellido(),
                    "rol" => $usuario->getRol(),
                    "email" => $usuario->getEmail(),
                    "telefono" => $usuario->getTelefono(),
                    "password" => $passwordHash,
                ]
            );

            if ($usuario instanceof Profesional) {
                $this->prepareAndExecute(
                    "INSERT INTO profesional (idprofesional, profesion) VALUES (:id, :profesion)",
                    ["id" => $id, "profesion" => $usuario->getProfesion()]
                );
            }

            return $id;
        });
    }

    /**
     * Ejecuta $operacion en una transaccion. Todos los repositorios comparten
     * la conexion, asi que abarca tambien lo que escriban otros.
     */
    public function enTransaccion(callable $operacion): mixed {
        return $this->runInTransaction(static fn() => $operacion());
    }

    /**
     * Bloquea las cuentas de admin activas hasta el fin de la transaccion, asi
     * dos bajas simultaneas no pueden dejar el sistema sin ninguno.
     *
     * @return list<int>
     */
    public function bloquearAdminsActivos(): array {
        $filas = $this->fetchRows(
            "SELECT id FROM usuario WHERE rol = :rol AND activo = TRUE ORDER BY id FOR UPDATE",
            ["rol" => Roles::ADMIN]
        );

        return array_map(static fn(array $fila): int => (int) $fila["id"], $filas);
    }

    /**
     * Lee la cuenta bloqueando su fila hasta el fin de la transaccion: mientras
     * tanto nadie puede reservarle un turno (ver ReservasRepository).
     *
     * @return array{nombre: string, apellido: string, rol: string, email: string, activo: int}|null
     */
    public function bloquear(int $id): ?array {
        return $this->fetchOneRow(
            "SELECT nombre, apellido, rol, email, activo FROM usuario WHERE id = :id FOR UPDATE",
            ["id" => $id]
        );
    }

    public function desactivar(int $id, string $motivo): void {
        $this->prepareAndExecute(
            "UPDATE usuario SET activo = FALSE, motivo_baja = :motivo, fecha_baja = NOW() WHERE id = :id",
            ["motivo" => $motivo, "id" => $id]
        );
    }

    /** @return bool false si no existe o ya estaba activa */
    public function reactivar(int $id): bool {
        return $this->executeQuery(
            "UPDATE usuario SET activo = TRUE, motivo_baja = NULL, fecha_baja = NULL WHERE id = :id AND activo = FALSE",
            ["id" => $id]
        );
    }
}
