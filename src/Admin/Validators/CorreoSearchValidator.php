<?php
namespace App\Admin\Validators;

use App\Admin\Model\EstadoCorreo;
use App\Admin\Model\TipoCorreo;
use App\Shared\Search\FilterDefinition;
use App\Shared\Search\FilterOperator;
use App\Shared\Search\SearchFilterValidator;
use App\Shared\Validators\NumberValidator;

final class CorreoSearchValidator extends SearchFilterValidator {

    public static function definitions(): array {
        $enLista = static fn(array $permitidos) => static fn(string $v): ?string =>
            in_array($v, $permitidos, true) ? null : "Valores permitidos: " . implode(", ", $permitidos);
        $entero = static fn(string $v): ?string =>
            NumberValidator::esEnteroPositivo($v) ? null : "Debe ser un número entero positivo";

        return [
            'estado' => new FilterDefinition('estado', 'c.estado', FilterOperator::EQUALS, $enLista(EstadoCorreo::todos())),
            'tipo' => new FilterDefinition('tipo', 'c.tipo', FilterOperator::EQUALS, $enLista(TipoCorreo::todos())),
            'usuario_id' => new FilterDefinition('usuario_id', 'c.usuario_id', FilterOperator::EQUALS, $entero),
        ];
    }
}
