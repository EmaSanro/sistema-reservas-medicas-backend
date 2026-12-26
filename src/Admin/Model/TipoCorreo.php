<?php
namespace App\Admin\Model;

final class TipoCorreo {
    public const MANUAL = 'manual';
    public const BAJA = 'baja';
    public const TURNO_CANCELADO = 'turno_cancelado';

    /** @return list<string> */
    public static function todos(): array {
        return [self::MANUAL, self::BAJA, self::TURNO_CANCELADO];
    }
}
