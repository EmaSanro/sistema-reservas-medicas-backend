<?php
namespace App\Auth\Repository;

use App\Auth\Model\CredencialesUsuario;
use App\Auth\Model\Roles;
use App\Auth\Model\Usuario;
use App\Profesionales\Model\Profesional;
use App\Shared\Repository;

class AuthRepository extends Repository {

    protected function getTableName(): string {
        return "usuario";
    }

    protected function getEntityClass(): string {
        return Usuario::class;
    }

    /**
     * Unico metodo del proyecto que proyecta la columna password.
     * Devuelve una proyeccion, no una entidad: el resto del sistema nunca
     * deberia tener acceso al hash.
     */
    public function buscarCredenciales(string $emailOTelefono): ?CredencialesUsuario {
        $sql = "SELECT id, nombre, apellido, rol, email, telefono, activo, password, password_actualizada_en
                FROM usuario
                WHERE email = :email OR telefono = :telefono
                LIMIT 1";

        $row = $this->fetchOneRow($sql, [
            "email" => $emailOTelefono,
            "telefono" => $emailOTelefono,
        ]);

        return $row === null ? null : CredencialesUsuario::fromDatabase($row);
    }

    /**
     * Lo minimo que necesita el AuthMiddleware en cada request autenticado:
     * que el usuario exista, si sigue activo, su rol actual y el estado de su
     * contraseña. El nombre lo usa la auditoria.
     *
     * @return array{rol: string, activo: bool, nombre: string, debe_cambiar_password: bool, password_actualizada_en: ?string}|null
     */
    public function obtenerEstadoSesion(int $id): ?array {
        $row = $this->fetchOneRow(
            "SELECT rol, activo, nombre, apellido, debe_cambiar_password, password_actualizada_en
             FROM usuario WHERE id = :id",
            ["id" => $id]
        );

        return $row === null ? null : [
            "rol" => $row["rol"],
            "activo" => (bool) $row["activo"],
            "nombre" => "{$row["nombre"]} {$row["apellido"]}",
            "debe_cambiar_password" => (bool) $row["debe_cambiar_password"],
            "password_actualizada_en" => $row["password_actualizada_en"],
        ];
    }

    public function obtenerHash(int $id): ?string {
        $row = $this->fetchOneRow("SELECT password FROM usuario WHERE id = :id", ["id" => $id]);
        return $row === null ? null : $row["password"];
    }

    /**
     * Cambia la contraseña. password_actualizada_en invalida todos los tokens
     * emitidos con la anterior (ver AuthMiddleware).
     *
     * @return string el nuevo valor de password_actualizada_en
     */
    public function actualizarPassword(int $id, string $passwordHash, bool $temporal): string {
        $this->prepareAndExecute(
            "UPDATE usuario
             SET password = :password, debe_cambiar_password = :temporal, password_actualizada_en = NOW(6)
             WHERE id = :id",
            ["password" => $passwordHash, "temporal" => (int) $temporal, "id" => $id]
        );

        return $this->fetchOneRow("SELECT password_actualizada_en FROM usuario WHERE id = :id", ["id" => $id])["password_actualizada_en"];
    }

    /**
     * Usuario de cualquier rol, sin password. El LEFT JOIN trae la profesion
     * solo cuando corresponde, asi se resuelve en una unica query.
     */
    public function obtenerPorId(int $id): ?Usuario {
        $sql = "SELECT " . Usuario::columnasSelect('u') . ", p.profesion
                FROM usuario u
                LEFT JOIN profesional p ON u.id = p.idprofesional
                WHERE u.id = :id
                LIMIT 1";

        $row = $this->fetchOneRow($sql, ["id" => $id]);

        if ($row === null) {
            return null;
        }

        // Si falta la fila en profesional, se hidrata como Usuario: un dato
        // inconsistente no deberia tirar abajo el endpoint con un TypeError.
        return $row["rol"] === Roles::PROFESIONAL && $row["profesion"] !== null
            ? Profesional::fromDatabase($row)
            : Usuario::fromDatabase($row);
    }

    /**
     * $excluirId permite ignorar al propio usuario al actualizar sus datos,
     * para que reenviar su mismo email no cuente como duplicado.
     */
    public function emailEnUso(string $email, ?int $excluirId = null): bool {
        return $this->valorEnUso("email", $email, $excluirId);
    }

    public function telefonoEnUso(string $telefono, ?int $excluirId = null): bool {
        return $this->valorEnUso("telefono", $telefono, $excluirId);
    }

    /**
     * @param string $columna Solo se invoca con literales de esta clase; nunca
     *                        con entrada del usuario.
     */
    private function valorEnUso(string $columna, string $valor, ?int $excluirId): bool {
        $sql = "SELECT 1 FROM usuario WHERE {$columna} = :valor";
        $params = ["valor" => $valor];

        if ($excluirId !== null) {
            $sql .= " AND id <> :excluirId";
            $params["excluirId"] = $excluirId;
        }

        return $this->existsByQuery($sql . " LIMIT 1", $params);
    }
}
