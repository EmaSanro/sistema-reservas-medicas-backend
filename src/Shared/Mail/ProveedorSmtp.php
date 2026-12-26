<?php
namespace App\Shared\Mail;

use App\Shared\Configuracion\Cifrador;
use App\Shared\Configuracion\ConfiguracionRepository;
use AppConfig\Env;

/**
 * Resuelve la configuracion SMTP vigente: la que se guardo (cifrada) desde el
 * panel o, si no hay ninguna, la del .env.
 */
class ProveedorSmtp {
    public const CLAVE = 'smtp';
    private const NOMBRE_DEFAULT = 'Sistema de Reservas';

    public function __construct(
        private ConfiguracionRepository $repo,
        private Cifrador $cifrador,
    ) {}

    public function obtener(): ConfiguracionSmtp {
        $guardado = $this->repo->obtener(self::CLAVE);
        if ($guardado === null) {
            return $this->delEntorno();
        }

        $datos = json_decode($this->cifrador->descifrar($guardado['valor']), true, 4, JSON_THROW_ON_ERROR);
        return new ConfiguracionSmtp(
            $datos['host'],
            (int) $datos['port'],
            $datos['seguridad'],
            $datos['usuario'],
            $datos['password'],
            $datos['from'],
            $datos['from_name'],
        );
    }

    private function delEntorno(): ConfiguracionSmtp {
        $usuario = Env::get('SMTP_USER', '');
        return new ConfiguracionSmtp(
            Env::get('SMTP_HOST', ''),
            (int) Env::get('SMTP_PORT', '465'),
            Env::get('SMTP_SECURE', ConfiguracionSmtp::SSL),
            $usuario,
            Env::get('SMTP_PASS', ''),
            Env::get('MAIL_FROM', $usuario),
            Env::get('MAIL_FROM_NAME', self::NOMBRE_DEFAULT),
        );
    }
}
