<?php
namespace App\Security;

/**
 * Guarda el usuario autenticado durante el request en curso.
 *
 * Lo completa el Router al ejecutar el AuthMiddleware sobre una ruta protegida.
 * Los controllers lo leen a traves de BaseController::usuarioAutenticado().
 */
final class RequestContext {

    private static ?UsuarioAutenticado $usuario = null;

    public static function setUsuario(UsuarioAutenticado $usuario): void {
        self::$usuario = $usuario;
    }

    public static function usuario(): UsuarioAutenticado {
        if (self::$usuario === null) {
            throw new \LogicException(
                "No hay usuario autenticado en el contexto: la ruta fue registrada como publica en el router."
            );
        }
        return self::$usuario;
    }

    public static function tieneUsuario(): bool {
        return self::$usuario !== null;
    }

    /** IP del cliente, o null en consola. Ver la nota sobre proxies en BaseController::clientIp(). */
    public static function ip(): ?string {
        return $_SERVER['REMOTE_ADDR'] ?? null;
    }
}
