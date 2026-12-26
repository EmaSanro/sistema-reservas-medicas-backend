<?php
namespace App\Auth\Service;

use App\Auditoria\Model\Actor;
use App\Auditoria\Model\Operacion;
use App\Auditoria\Service\AuditoriaService;
use App\Auth\DTOs\Request\CambiarPasswordRequest;
use App\Auth\DTOs\Request\LoginRequest;
use App\Auth\DTOs\Response\LoginResponse;
use App\Auth\DTOs\Response\UsuarioActualResponse;
use App\Auth\Exceptions\UsuarioInactivoException;
use App\Auth\Exceptions\UsuarioNotFoundException;
use App\Auth\Exceptions\WrongCredentialsException;
use App\Auth\Mapper\AuthMapper;
use App\Auth\Model\CredencialesUsuario;
use App\Auth\Model\Usuario;
use App\Auth\Repository\AuthRepository;
use App\Security\JwtHandler;
use App\Security\UsuarioAutenticado;
use App\Shared\Exceptions\BusinessValidationException;
use App\Soporte\ContactoSoporte;

class AuthService {
    public function __construct(
        private AuthRepository $repo,
        private RateLimiter $rateLimiter,
        private ContactoSoporte $contacto,
        private AuditoriaService $auditoria,
    ) { }

    public function login(LoginRequest $loginRequest, string $ip): LoginResponse {
        $identificador = $loginRequest->getEmail() ?? $loginRequest->getTelefono();

        return $this->rateLimiter->intentar($identificador, $ip, fn(): LoginResponse => $this->verificarLogin($loginRequest, $identificador, $ip));
    }

    private function verificarLogin(LoginRequest $loginRequest, string $identificador, string $ip): LoginResponse {
        $credenciales = $this->repo->buscarCredenciales($identificador);

        // El orden importa: primero se validan las credenciales y recien
        // despues el estado de la cuenta. Al reves, cualquiera podria
        // averiguar que emails existen probando direcciones.
        if (!$credenciales || !password_verify($loginRequest->getPassword(), $credenciales->passwordHash)) {
            if (!$credenciales) {
                // Sin usuario no hay hash que verificar y la respuesta saldria
                // mucho mas rapido: medir ese tiempo revelaria que cuentas
                // existen. Se hace el mismo trabajo de bcrypt y se descarta.
                password_hash($loginRequest->getPassword(), PASSWORD_BCRYPT);
            }
            $this->rateLimiter->recordLoginFailure($identificador, $ip);
            $this->registrarFallo($identificador, $credenciales, "credenciales incorrectas", Actor::anonimo());
            throw new WrongCredentialsException();
        }

        // No se registra fallo: las credenciales eran correctas. Lo que falla
        // es el estado de la cuenta, y quien la tiene dada de baja no deberia
        // quedar bloqueado ademas por intentar entrar.
        $actor = new Actor($credenciales->id, $credenciales->nombreCompleto, $credenciales->rol);
        if (!$credenciales->activo) {
            $this->registrarFallo($identificador, $credenciales, "cuenta inactiva", $actor);
            throw new UsuarioInactivoException(contacto: $this->contacto->obtener());
        }

        $this->rateLimiter->clearLoginAttempts($identificador);

        $this->auditoria->registrar(Operacion::SESION_INICIO, $credenciales->id, usuarios: [$credenciales->id], actor: $actor);

        return $this->emitirToken(
            $credenciales->id,
            $credenciales->nombreCompleto,
            $credenciales->rol,
            $credenciales->email,
            $credenciales->telefono,
            $credenciales->passwordActualizadaEn,
        );
    }

    /**
     * Cambia la contraseña del propio usuario. Devuelve un token nuevo porque
     * todos los anteriores (incluido el de este request) dejan de servir.
     */
    public function cambiarPassword(UsuarioAutenticado $autenticado, CambiarPasswordRequest $request, string $ip): LoginResponse {
        // Contador propio: equivocarse aca no bloquea el login de la cuenta.
        $clave = "cambio-password:{$autenticado->id}";

        return $this->rateLimiter->intentar($clave, $ip, fn(): LoginResponse => $this->aplicarCambioPassword($autenticado, $request, $clave, $ip));
    }

    private function aplicarCambioPassword(UsuarioAutenticado $autenticado, CambiarPasswordRequest $request, string $clave, string $ip): LoginResponse {
        $hash = $this->repo->obtenerHash($autenticado->id);
        if ($hash === null || !password_verify($request->passwordActual, $hash)) {
            $this->rateLimiter->recordLoginFailure($clave, $ip);
            // 422 y no 401: la sesion es valida, el error es de un campo.
            throw new BusinessValidationException("La contraseña actual no es correcta", "password_actual");
        }

        Usuario::validarPassword($request->passwordNueva, "password_nueva");
        if (password_verify($request->passwordNueva, $hash)) {
            throw new BusinessValidationException("La contraseña nueva tiene que ser distinta de la actual", "password_nueva");
        }

        $version = $this->repo->actualizarPassword($autenticado->id, password_hash($request->passwordNueva, PASSWORD_BCRYPT), false);
        $this->rateLimiter->clearLoginAttempts($clave);
        $this->auditoria->registrar(Operacion::USUARIO_PASSWORD_CAMBIADA, $autenticado->id, usuarios: [$autenticado->id]);

        $usuario = $this->repo->obtenerPorId($autenticado->id);
        if (!$usuario) {
            throw new UsuarioNotFoundException($autenticado->id);
        }

        return $this->emitirToken(
            $usuario->getId(),
            "{$usuario->getNombre()} {$usuario->getApellido()}",
            $usuario->getRol(),
            $usuario->getEmail(),
            $usuario->getTelefono(),
            $version,
        );
    }

    /**
     * Se consulta la BD en vez de devolver el payload del token: este puede
     * tener hasta una hora de antiguedad y no reflejar cambios de perfil ni
     * una baja posterior al login.
     */
    public function obtenerUsuarioActual(int $id, bool $debeCambiarPassword = false): UsuarioActualResponse {
        $usuario = $this->repo->obtenerPorId($id);

        if (!$usuario) {
            throw new UsuarioNotFoundException($id);
        }

        if (!$usuario->isActivo()) {
            throw new UsuarioInactivoException(contacto: $this->contacto->obtener());
        }

        return AuthMapper::toUsuarioActualResponse($usuario, $debeCambiarPassword);
    }

    /** $passwordActualizadaEn viaja como "pv": ver AuthMiddleware. */
    private function emitirToken(int $id, string $nombre, string $rol, string $email, string $telefono, ?string $passwordActualizadaEn): LoginResponse {
        $token = JwtHandler::generateToken([
            "id" => $id,
            "nombre" => $nombre,
            "rol" => $rol,
            "email" => $email,
            "telefono" => $telefono,
            "activo" => true,
            "pv" => $passwordActualizadaEn,
        ]);

        return AuthMapper::toLoginResponse($token);
    }

    private function registrarFallo(string $identificador, ?CredencialesUsuario $credenciales, string $motivo, Actor $actor): void {
        $this->auditoria->registrar(
            Operacion::SESION_FALLIDA,
            $credenciales?->id,
            ["identificador" => mb_substr($identificador, 0, 150), "motivo" => $motivo],
            $credenciales ? [$credenciales->id] : [],
            exito: false,
            actor: $actor,
        );
    }
}