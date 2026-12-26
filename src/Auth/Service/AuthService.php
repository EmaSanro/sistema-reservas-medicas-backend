<?php
namespace App\Auth\Service;

use App\Auth\DTOs\Request\LoginRequest;
use App\Auth\DTOs\Response\LoginResponse;
use App\Auth\DTOs\Response\UsuarioActualResponse;
use App\Auth\Exceptions\UsuarioInactivoException;
use App\Auth\Exceptions\UsuarioNotFoundException;
use App\Auth\Exceptions\WrongCredentialsException;
use App\Auth\Mapper\AuthMapper;
use App\Auth\Repository\AuthRepository;
use App\Security\JwtHandler;

class AuthService {
    public function __construct(
        private AuthRepository $repo,
        private RateLimiter $rateLimiter,
    ) { }

    public function login(LoginRequest $loginRequest, string $ip): LoginResponse {
        $identificador = $loginRequest->getEmail() ?? $loginRequest->getTelefono();

        $this->rateLimiter->checkLogin($identificador, $ip);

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
            throw new WrongCredentialsException();
        }

        // No se registra fallo: las credenciales eran correctas. Lo que falla
        // es el estado de la cuenta, y quien la tiene dada de baja no deberia
        // quedar bloqueado ademas por intentar entrar.
        if (!$credenciales->activo) {
            throw new UsuarioInactivoException();
        }

        $this->rateLimiter->clearLoginAttempts($identificador);

        $token = JwtHandler::generateToken([
            "id" => $credenciales->id,
            "nombre" => $credenciales->nombreCompleto,
            "rol" => $credenciales->rol,
            "email" => $credenciales->email,
            "telefono" => $credenciales->telefono,
            "activo" => $credenciales->activo
        ]);

        return AuthMapper::toLoginResponse($token);
    }

    /**
     * Se consulta la BD en vez de devolver el payload del token: este puede
     * tener hasta una hora de antiguedad y no reflejar cambios de perfil ni
     * una baja posterior al login.
     */
    public function obtenerUsuarioActual(int $id): UsuarioActualResponse {
        $usuario = $this->repo->obtenerPorId($id);

        if (!$usuario) {
            throw new UsuarioNotFoundException($id);
        }

        if (!$usuario->isActivo()) {
            throw new UsuarioInactivoException();
        }

        return AuthMapper::toUsuarioActualResponse($usuario);
    }
}