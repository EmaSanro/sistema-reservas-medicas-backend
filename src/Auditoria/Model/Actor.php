<?php
namespace App\Auditoria\Model;

/**
 * Quien hizo la operacion. El nombre se copia al registro: si la cuenta cambia
 * despues, el historial sigue mostrando como se llamaba en ese momento.
 */
final class Actor {
    public function __construct(
        public readonly ?int $id,
        public readonly string $nombre,
        public readonly ?string $rol = null,
    ) {}

    /** Tareas programadas y scripts de consola. */
    public static function sistema(): self {
        return new self(null, 'Sistema');
    }

    /** Pedidos sin sesion (registro, login fallido de una cuenta inexistente). */
    public static function anonimo(): self {
        return new self(null, 'Anónimo');
    }
}
