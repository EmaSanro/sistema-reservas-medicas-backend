<?php
namespace App\Shared\Configuracion;

use App\Shared\Repository;
use LogicException;

/** Ajustes editables desde el panel: una fila por clave, el valor es texto (JSON o cifrado). */
class ConfiguracionRepository extends Repository {

    protected function getTableName(): string {
        return "configuracion";
    }

    protected function getEntityClass(): string {
        throw new LogicException("configuracion no mapea a una entidad");
    }

    /**
     * @return array{valor: string, actualizado_en: string, actualizado_por: ?string}|null
     */
    public function obtener(string $clave): ?array {
        return $this->fetchOneRow(
            "SELECT c.valor, c.actualizado_en, CONCAT(u.nombre, ' ', u.apellido) AS actualizado_por
             FROM configuracion c
             LEFT JOIN usuario u ON u.id = c.actualizado_por
             WHERE c.clave = :clave",
            ["clave" => $clave]
        );
    }

    public function guardar(string $clave, string $valor, bool $cifrado, int $usuarioId): void {
        $this->prepareAndExecute(
            "INSERT INTO configuracion (clave, valor, cifrado, actualizado_por)
             VALUES (:clave, :valor, :cifrado, :usuario) AS nuevo
             ON DUPLICATE KEY UPDATE valor = nuevo.valor, cifrado = nuevo.cifrado,
                 actualizado_por = nuevo.actualizado_por, actualizado_en = NOW()",
            ["clave" => $clave, "valor" => $valor, "cifrado" => (int) $cifrado, "usuario" => $usuarioId]
        );
    }
}
