<?php
namespace App\Nota\Validators;

use App\Shared\Exceptions\ValidationException;
use App\Shared\Validators\NumberValidator;
use App\Shared\Validators\Reglas;
use App\Shared\Validators\Validador;

class NotaValidator {

    private const CAMPOS_REQUERIDOS = ["texto_nota", "reserva_id", "motivo_visita"];

    /**
     * texto_nota es una columna TEXT: su limite son 65.535 bytes, y un
     * caracter UTF-8 puede ocupar hasta 4.
     */
    private const TEXTO_NOTA_MAX_CARACTERES = 16000;
    private const TEXTO_NOTA_MAX_BYTES = 65535;

    public static function validarID(string $id): void {
        $errors = [];
        if(!NumberValidator::esEnteroPositivo($id)) {
            $errors["id"] = ["El ID debe ser un número entero positivo."];
        }

        if(!empty($errors)) {
            throw new ValidationException($errors);
        }
    }

    public static function validarRequestCrear(array $data): void {
        Validador::validar(
            $data,
            self::contenido() + ["reserva_id" => Reglas::enteroPositivo()],
            self::CAMPOS_REQUERIDOS
        );
    }

    public static function validarRequestActualizar(array $data): void {
        Validador::validar($data, self::contenido());
    }

    /**
     * @return array<string, callable(mixed): ?string>
     */
    private static function contenido(): array {
        return [
            "motivo_visita" => Reglas::texto(150),
            "texto_nota" => Reglas::texto(self::TEXTO_NOTA_MAX_CARACTERES, self::TEXTO_NOTA_MAX_BYTES),
        ];
    }
}
