<?php
namespace App\Middleware;

use App\Auth\Exceptions\ForbiddenException;
use App\Auth\Exceptions\InvalidTokenException;
use App\Auth\Exceptions\PasswordTemporalException;
use App\Auth\Exceptions\UsuarioInactivoException;
use App\Auth\Repository\AuthRepository;
use App\Security\JwtHandler;
use App\Security\RequestContext;
use App\Security\UsuarioAutenticado;
use App\Shared\Configuracion\ConfiguracionRepository;
use App\Soporte\ContactoSoporte;

class AuthMiddleware {
    /**
     * @param list<string> $rolesPermitidos vacio = cualquier rol autenticado
     * @param bool $permitePasswordTemporal true solo en las rutas que hacen
     *        falta para salir de una contraseña temporal
     * @throws InvalidTokenException 401 si el token no sirve, el usuario ya no existe o su contraseña cambio
     * @throws UsuarioInactivoException 401 con codigo USUARIO_INACTIVO si la cuenta fue dada de baja
     * @throws PasswordTemporalException 403 con codigo PASSWORD_TEMPORAL
     * @throws ForbiddenException 403 si el rol no alcanza
     */
    public static function handle(array $rolesPermitidos = [], bool $permitePasswordTemporal = false): UsuarioAutenticado {
        $payload = JwtHandler::validateToken();
        if (!RequestContext::tieneUsuario()) {
            // Una vez por request, y antes de tocar la base.
            LimiteSimultaneo::porUsuario((int) $payload->id);
        }

        // El token dura una hora y sus datos quedan congelados al emitirse.
        // El estado y el rol se leen de la base en cada request para que una
        // baja o un cambio de rol apliquen en el acto y no cuando expire.
        $sesion = (new AuthRepository())->obtenerEstadoSesion((int) $payload->id);
        if ($sesion === null) {
            throw new InvalidTokenException("Token invalido o expirado");
        }
        if (!$sesion["activo"]) {
            throw new UsuarioInactivoException(contacto: (new ContactoSoporte(new ConfiguracionRepository()))->obtener());
        }
        // "pv" es la version de la contraseña con la que se emitio el token.
        if (($payload->pv ?? null) !== $sesion["password_actualizada_en"]) {
            throw new InvalidTokenException("Tu sesión ya no es válida. Volvé a iniciar sesión.");
        }
        if ($sesion["debe_cambiar_password"] && !$permitePasswordTemporal) {
            throw new PasswordTemporalException();
        }

        $usuario = new UsuarioAutenticado((int) $payload->id, $sesion["rol"], $sesion["nombre"], $sesion["debe_cambiar_password"]);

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
        } catch (InvalidTokenException | UsuarioInactivoException | PasswordTemporalException) {
            return null;
        }
    }

    /**
     * Para las rutas ocultas: quien pregunta ya sabe que existen solo si
     * presenta un token firmado (aunque este vencido) de una cuenta que hoy
     * tiene uno de esos roles. Al resto se le responde como a una ruta inexistente.
     *
     * @param list<string> $roles
     */
    public static function conoceRutaOculta(array $roles): bool {
        $payload = JwtHandler::identificarToken();
        if ($payload === null) {
            return false;
        }

        $sesion = (new AuthRepository())->obtenerEstadoSesion((int) $payload->id);
        return $sesion !== null && in_array($sesion["rol"], $roles, true);
    }
}
