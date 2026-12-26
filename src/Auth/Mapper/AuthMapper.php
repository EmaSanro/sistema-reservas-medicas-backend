<?php
namespace App\Auth\Mapper;

use App\Auth\DTOs\Request\CambiarPasswordRequest;
use App\Auth\DTOs\Request\LoginRequest;
use App\Auth\DTOs\Response\LoginResponse;
use App\Auth\DTOs\Response\UsuarioActualResponse;
use App\Auth\Model\Usuario;
use App\Profesionales\Model\Profesional;

class AuthMapper {
    public static function toLoginRequest(array $input): LoginRequest {
        return new LoginRequest(
            $input["password"],
            isset($input["telefono"]) ? trim((string) $input["telefono"]) : null,
            isset($input["email"]) ? trim($input["email"]) : null
        );
    }

    public static function toCambiarPasswordRequest(array $input): CambiarPasswordRequest {
        // Sin trim: los espacios son parte de la contraseña.
        return new CambiarPasswordRequest($input["password_actual"], $input["password_nueva"]);
    }

    public static function toLoginResponse(string $token): LoginResponse {
        return new LoginResponse(
            $token
        );
    }

    public static function toUsuarioActualResponse(Usuario $usuario, bool $debeCambiarPassword = false): UsuarioActualResponse {
        return new UsuarioActualResponse(
            $usuario->getId(),
            $usuario->getNombre(),
            $usuario->getApellido(),
            $usuario->getRol(),
            $usuario->getEmail(),
            $usuario->getTelefono(),
            $usuario->isActivo(),
            $usuario instanceof Profesional ? $usuario->getProfesion() : null,
            $debeCambiarPassword
        );
    }
}