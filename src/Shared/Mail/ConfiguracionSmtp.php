<?php
namespace App\Shared\Mail;

use SensitiveParameter;

/** Con que servidor y remitente se mandan los correos. */
final class ConfiguracionSmtp {
    public const SSL = 'ssl';
    public const TLS = 'tls';
    /** Sin cifrado: solo se puede activar desde el .env, para pruebas locales. */
    public const SIN_CIFRADO = 'none';

    public function __construct(
        public readonly string $host,
        public readonly int $port,
        public readonly string $seguridad,
        #[SensitiveParameter] public readonly string $usuario,
        #[SensitiveParameter] public readonly string $password,
        public readonly string $from,
        public readonly string $fromName,
    ) {}
}
