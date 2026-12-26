<?php
namespace App\Shared\Validators;

use App\Shared\Exceptions\ValidationException;

/**
 * Motor de validacion declarativa de los requests.
 *
 * Cada validator de modulo declara "campo => regla" (ver {@see Reglas}) y
 * cuales son obligatorios. Centralizarlo garantiza que todos los endpoints
 * traten igual los casos borde: campo ausente, null, string vacio o un tipo
 * inesperado (array, numero, bool) nunca llegan a los mappers.
 */
final class Validador {
    /**
     * @param array<string, mixed> $input cuerpo del request ya decodificado
     * @param array<string, callable(mixed): ?string> $reglas campo => regla;
     *        la regla recibe el valor crudo y devuelve null o el mensaje de error
     * @param list<string> $requeridos campos que no pueden faltar
     * @throws ValidationException con un mensaje por campo invalido
     */
    public static function validar(array $input, array $reglas, array $requeridos = []): void {
        $errors = [];

        foreach ($reglas as $campo => $regla) {
            $valor = $input[$campo] ?? null;

            if ($valor === null) {
                if (in_array($campo, $requeridos, true)) {
                    $errors[$campo] = "El campo {$campo} es obligatorio";
                }
                continue;
            }

            // Un string en blanco nunca es un valor valido: en un alta falta
            // el dato y en una actualizacion pisaria el existente con vacio.
            if (is_string($valor) && trim($valor) === '') {
                $errors[$campo] = in_array($campo, $requeridos, true)
                    ? "El campo {$campo} es obligatorio"
                    : "El campo {$campo} no puede estar vacío";
                continue;
            }

            $error = $regla($valor);
            if ($error !== null) {
                $errors[$campo] = $error;
            }
        }

        if (!empty($errors)) {
            throw new ValidationException($errors);
        }
    }
}
