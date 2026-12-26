<?php
namespace App\Consultorio\Validators;

use App\Shared\Exceptions\ValidationException;
use App\Shared\Validators\NumberValidator;
use App\Shared\Validators\Reglas;
use App\Shared\Validators\Validador;

class ConsultorioValidator {

    private const CAMPOS_REQUERIDOS = ["direccion", "ciudad", "horario_apertura", "horario_cierre"];

    public static function validarID(string $id) {
        $errors = [];
        if(!NumberValidator::esEnteroPositivo($id)) {
            $errors["id"] = ["El ID debe ser un número entero positivo."];
        }

        if(!empty($errors)) {
            throw new ValidationException($errors);
        }
    }

    public static function validarRequestCrear(array $input) {
        Validador::validar(
            $input,
            self::datosConsultorio() + ["idProfesional" => Reglas::enteroPositivo()],
            self::CAMPOS_REQUERIDOS
        );
        self::validarOrdenHorarios($input);
    }

    public static function validarRequestActualizar(array $input) {
        Validador::validar($input, self::datosConsultorio());
        self::validarOrdenHorarios($input);
    }

    /**
     * La ciudad usa la regla de direccion y no la de nombre porque hay
     * ciudades con numeros ("9 de Julio", "25 de Mayo").
     *
     * @return array<string, callable(mixed): ?string>
     */
    private static function datosConsultorio(): array {
        return [
            "ciudad" => Reglas::direccion(60),
            "direccion" => Reglas::direccion(100),
            "horario_apertura" => Reglas::horario(),
            "horario_cierre" => Reglas::horario(),
        ];
    }

    /**
     * Solo cubre el caso en que llegan los dos horarios. Cuando una
     * actualizacion trae uno solo, el otro esta en la base: esa combinacion
     * la valida la entidad (Consultorio::validarHorarios).
     */
    private static function validarOrdenHorarios(array $input): void {
        if(isset($input["horario_apertura"], $input["horario_cierre"]) && $input["horario_apertura"] >= $input["horario_cierre"]) {
            throw ValidationException::forField("horario_cierre", "El horario de cierre debe ser posterior al de apertura");
        }
    }
}
