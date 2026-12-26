<?php
namespace App\Middleware;

use App\Auth\Exceptions\ForbiddenException;
use App\Auth\Exceptions\InvalidTokenException;
use App\Auth\Exceptions\UsuarioInactivoException;
use App\Auth\Repository\AuthRepository;
use App\Security\JwtHandler;
use App\Security\UsuarioAutenticado;

class AuthMiddleware {
    /**
     * @param list<string> $rolesPermitidos vacio = cualquier rol autenticado
     * @throws InvalidTokenException 401 si el token no sirve o el usuario ya no existe
     * @throws UsuarioInactivoException 401 con codigo USUARIO_INACTIVO si la cuenta fue dada de baja
     * @throws ForbiddenException 403 si el rol no alcanza
     */
    public static function handle(array $rolesPermitidos = []): UsuarioAutenticado {
        $payload = JwtHandler::validateToken();

        // El token dura una hora y sus datos quedan congelados al emitirse.
        // El estado y el rol se leen de la base en cada request para que una
        // baja o un cambio de rol apliquen en el acto y no cuando expire.
        $sesion = (new AuthRepository())->obtenerEstadoSesion((int) $payload->id);
        if ($sesion === null) {
            throw new InvalidTokenException("Token invalido o expirado");
        }
        if (!$sesion["activo"]) {
            throw new UsuarioInactivoException();
        }

        $usuario = new UsuarioAutenticado((int) $payload->id, $sesion["rol"]);

        if (!empty($rolesPermitidos) && !in_array($usuario->rol, $rolesPermitidos, true)) {
            throw new ForbiddenException("No tenés permisos");
        }

        return $usuario;
    }

    /**
     * Para rutas publicas que muestran mas datos a quien se identifica: devuelve
     * el usuario si mando un token valido y null en cualquier otro caso.
     */
    public static function opcional(): ?UsuarioAutenticado {
        try {
            return self::handle();
        } catch (InvalidTokenException | UsuarioInactivoException) {
            return null;
        }
    }
}
