<?php
namespace App\Auth\Exceptions;

use App\Shared\Exceptions\NotFoundException;

/**
 * Base de los "no encontrado" de cualquier tipo de usuario.
 *
 * PacienteNotFoundException y ProfesionalNotFoundException la extienden
 * cambiando solo la entidad del mensaje, asi se puede capturar cualquier
 * usuario inexistente con un unico tipo.
 */
class UsuarioNotFoundException extends NotFoundException {
    public function __construct(mixed $identificador, string $entidad = "Usuario")
    {
        parent::__construct($entidad, $identificador);
    }
}
