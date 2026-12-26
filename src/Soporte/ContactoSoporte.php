<?php
namespace App\Soporte;

use App\Shared\Configuracion\ConfiguracionRepository;
use AppConfig\SoporteConfig;

/**
 * Contacto de la clinica que ve un usuario que necesita ayuda. Manda lo que el
 * admin cargo en el panel; si nunca cargo nada, lo que diga el .env.
 */
class ContactoSoporte {
    public const CLAVE = 'contacto';

    public function __construct(private ConfiguracionRepository $repo) {}

    /**
     * @return array{email?: string, telefono?: string, horario?: string}
     */
    public function obtener(): array {
        $guardado = $this->repo->obtener(self::CLAVE);
        if ($guardado === null) {
            return SoporteConfig::contacto();
        }

        $valores = json_decode($guardado['valor'], true);
        return SoporteConfig::validar(is_array($valores) ? $valores : []);
    }
}
