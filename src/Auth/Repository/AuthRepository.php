<?php
namespace App\Auth\Repository;

use App\Auth\Model\CredencialesUsuario;
use App\Auth\Model\Usuario;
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
        $sql = "SELECT id, nombre, apellido, rol, email, telefono, activo, password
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
     * que el usuario exista, si sigue activo y su rol actual.
     *
     * @return array{rol: string, activo: bool}|null
     */
    public function obtenerEstadoSesion(int $id): ?array {
        $row = $this->fetchOneRow("SELECT rol, activo FROM usuario WHERE id = :id", ["id" => $id]);

        return $row === null ? null : ["rol" => $row["rol"], "activo" => (bool) $row["activo"]];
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
