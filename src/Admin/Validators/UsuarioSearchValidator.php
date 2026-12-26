<?php
namespace App\Admin\Validators;

use App\Auth\Model\Roles;
use App\Shared\Search\FilterDefinition;
use App\Shared\Search\FilterOperator;
use App\Shared\Search\SearchFilterValidator;

final class UsuarioSearchValidator extends SearchFilterValidator {

    public static function definitions(): array {
        $roles = [Roles::PACIENTE, Roles::PROFESIONAL, Roles::ADMIN];
        $rolValido = static fn(string $v): ?string =>
            in_array($v, $roles, true) ? null : "Valores permitidos: " . implode(", ", $roles);
        $booleano = static fn(string $v): ?string =>
            in_array($v, ['0', '1'], true) ? null : "Valores permitidos: 0, 1";

        return [
            'nombre' => new FilterDefinition('nombre', 'u.nombre'),
            'apellido' => new FilterDefinition('apellido', 'u.apellido'),
            'email' => new FilterDefinition('email', 'u.email'),
            'telefono' => new FilterDefinition('telefono', 'u.telefono'),
            'profesion' => new FilterDefinition('profesion', 'p.profesion'),
            'rol' => new FilterDefinition('rol', 'u.rol', FilterOperator::EQUALS, $rolValido),
            'activo' => new FilterDefinition('activo', 'u.activo', FilterOperator::EQUALS, $booleano),
        ];
    }
}
