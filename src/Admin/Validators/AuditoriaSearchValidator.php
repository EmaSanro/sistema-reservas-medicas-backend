<?php
namespace App\Admin\Validators;

use App\Auditoria\Model\Operacion;
use App\Shared\Search\FilterDefinition;
use App\Shared\Search\FilterOperator;
use App\Shared\Search\SearchFilterValidator;
use App\Shared\Validators\NumberValidator;
use App\Shared\Validators\Reglas;

final class AuditoriaSearchValidator extends SearchFilterValidator {

    public static function definitions(): array {
        $enLista = static fn(array $permitidos) => static fn(string $v): ?string =>
            in_array($v, $permitidos, true) ? null : "Valores permitidos: " . implode(", ", $permitidos);
        $entero = static fn(string $v): ?string =>
            NumberValidator::esEnteroPositivo($v) ? null : "Debe ser un número entero positivo";
        $fecha = static fn(string $v): ?string =>
            Reglas::parsearFecha($v) !== null ? null : "La fecha debe tener el formato 'Y-m-d'";

        $entidades = array_values(array_unique(array_map(static fn(Operacion $o): string => $o->entidad(), Operacion::cases())));

        return [
            'operacion' => new FilterDefinition('operacion', 'operacion', FilterOperator::EQUALS, $enLista(Operacion::valores())),
            'entidad' => new FilterDefinition('entidad', 'entidad', FilterOperator::EQUALS, $enLista($entidades)),
            'entidad_id' => new FilterDefinition('entidad_id', 'entidad_id', FilterOperator::EQUALS, $entero),
            'actor' => new FilterDefinition('actor', 'actor_id', FilterOperator::EQUALS, $entero),
            'actor_nombre' => new FilterDefinition('actor_nombre', 'actor_nombre'),
            // Se resuelve en el repositorio: busca en el actor y en el detalle.
            'usuario' => new FilterDefinition('usuario', 'actor_id', FilterOperator::EQUALS, $entero),
            'resultado' => new FilterDefinition('resultado', 'resultado', FilterOperator::EQUALS, $enLista(['exito', 'fallo'])),
            'desde' => new FilterDefinition('desde', 'created_at', FilterOperator::DESDE, $fecha),
            'hasta' => new FilterDefinition('hasta', 'created_at', FilterOperator::HASTA, $fecha),
        ];
    }
}
