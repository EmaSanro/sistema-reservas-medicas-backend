<?php
namespace App\Reservas\Validators;

use App\Reservas\Model\EstadoReserva;
use App\Shared\Exceptions\ValidationException;
use App\Shared\Validators\NumberValidator;
use App\Shared\Validators\Reglas;
use App\Shared\Validators\Validador;

class ReservaValidator {

    private const CAMPOS_REQUERIDOS = ["idProfesional", "fecha_reserva"];

    public static function validarRequestCrear(array $data) {
        Validador::validar($data, [
            "idProfesional" => Reglas::enteroPositivo(),
            "fecha_reserva" => Reglas::fechaHoraFutura(),
        ], self::CAMPOS_REQUERIDOS);
    }

    public static function validarRequestActualizar(array $data) {
        Validador::validar($data, [
            "fecha_reserva" => Reglas::fechaHoraFutura(),
            "estado" => Reglas::enLista(EstadoReserva::todos()),
        ]);
    }

    public static function validarID(string $id) {
        $errors = [];
        if(!NumberValidator::esEnteroPositivo($id)) {
            $errors["id"] = ["El ID debe ser un número entero positivo."];
        }

        if(!empty($errors)) {
            throw new ValidationException($errors);
        }
    }
}
