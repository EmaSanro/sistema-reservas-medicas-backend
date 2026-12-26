<?php
namespace App\Shared\Mail;

/** Un correo listo para enviar. */
final class Correo {
    /**
     * @param list<array{contenido: string, nombre: string, tipo: string}> $adjuntos
     */
    public function __construct(
        public readonly string $destinatario,
        public readonly string $asunto,
        public readonly string $html,
        public readonly string $texto,
        public readonly ?string $responderA = null,
        public readonly array $adjuntos = [],
    ) {}
}
