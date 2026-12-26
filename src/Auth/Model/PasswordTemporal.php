<?php
namespace App\Auth\Model;

use Random\Randomizer;

/**
 * Contraseña de un solo uso que el admin le entrega a una cuenta. Cumple la
 * politica de Usuario y no usa caracteres que se confundan al copiarla a mano
 * (0/O, 1/l/I).
 */
final class PasswordTemporal {
    private const MAYUSCULAS = 'ABCDEFGHJKLMNPQRSTUVWXYZ';
    private const MINUSCULAS = 'abcdefghijkmnpqrstuvwxyz';
    private const DIGITOS = '23456789';
    private const LARGO = 14;

    public static function generar(): string {
        // El Randomizer sin argumentos usa el generador seguro del sistema.
        $azar = new Randomizer();
        $todos = self::MAYUSCULAS . self::MINUSCULAS . self::DIGITOS;

        $caracteres = [
            $azar->getBytesFromString(self::MAYUSCULAS, 1),
            $azar->getBytesFromString(self::MINUSCULAS, 1),
            $azar->getBytesFromString(self::DIGITOS, 1),
            ...str_split($azar->getBytesFromString($todos, self::LARGO - 3)),
        ];

        return implode('', $azar->shuffleArray($caracteres));
    }
}
