<?php
namespace App\Auditoria\Repository;

use App\Shared\Repository;
use LogicException;

/**
 * Escritura de la auditoria. La tabla es de solo agregado (tiene triggers que
 * rechazan UPDATE y DELETE), por eso aca solo hay un INSERT. La consulta vive
 * en el modulo Admin.
 */
class AuditoriaRepository extends Repository {

    protected function getTableName(): string {
        return "auditoria";
    }

    protected function getEntityClass(): string {
        throw new LogicException("auditoria no mapea a una entidad");
    }

    /**
     * @param array<string, mixed> $evento columnas de la tabla => valor
     */
    public function insertar(array $evento): void {
        $this->prepareAndExecute(
            "INSERT INTO auditoria (operacion, entidad, entidad_id, actor_id, actor_nombre, actor_rol, resultado, detalle, ip)
             VALUES (:operacion, :entidad, :entidad_id, :actor_id, :actor_nombre, :actor_rol, :resultado, :detalle, :ip)",
            $evento
        );
    }
}
