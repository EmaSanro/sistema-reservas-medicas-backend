<?php
namespace App\Auth\Validators;

use App\Shared\Validators\Reglas;

/**
 * Reglas de los datos comunes a cualquier usuario. Las comparten los
 * validators de Pacientes y Profesionales para que alta y actualizacion
 * acepten exactamente lo mismo en ambos modulos.
 *
 * Los largos maximos acompañan a las columnas de la tabla usuario.
 */
final class UsuarioReglas {
    public const MOTIVO_BAJA_MAX = 255;

    /**
     * @return array<string, callable(mixed): ?string>
     */
    public static function datosPersonales(): array {
        return [
            "nombre" => Reglas::nombre(50),
            "apellido" => Reglas::nombre(70),
            "email" => Reglas::email(150),
            "telefono" => Reglas::telefono(),
        ];
    }

    /**
     * @return array<string, callable(mixed): ?string>
     */
    public static function baja(): array {
        return ["motivo" => Reglas::texto(self::MOTIVO_BAJA_MAX)];
    }
}
