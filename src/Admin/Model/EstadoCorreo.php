<?php
namespace App\Admin\Model;

final class EstadoCorreo {
    public const PENDIENTE = 'Pendiente';
    public const ENVIANDO = 'Enviando';
    public const ENVIADO = 'Enviado';
    public const FALLIDO = 'Fallido';

    /** @return list<string> */
    public static function todos(): array {
        return [self::PENDIENTE, self::ENVIANDO, self::ENVIADO, self::FALLIDO];
    }
}
