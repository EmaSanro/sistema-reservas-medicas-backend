<?php
namespace App\Security;

use App\Auth\Model\Roles;

/**
 * Identidad del usuario que hace el request, ya verificada por el
 * AuthMiddleware contra la base de datos (no solo contra el token).
 *
 * Es lo que devuelve BaseController::usuarioAutenticado().
 */
final class UsuarioAutenticado {
    public function __construct(
        public readonly int $id,
        public readonly string $rol,
        public readonly string $nombre = '',
        public readonly bool $debeCambiarPassword = false,
    ) {}

    public function esAdmin(): bool {
        return $this->rol === Roles::ADMIN;
    }

    public function esProfesional(): bool {
        return $this->rol === Roles::PROFESIONAL;
    }

    public function esPaciente(): bool {
        return $this->rol === Roles::PACIENTE;
    }
}
