<?php
namespace App\Shared\Mail;

/** Salida de correo del sistema. Los tests la reemplazan por una falsa. */
interface Mailer {
    /**
     * @throws EnvioCorreoException
     */
    public function enviar(Correo $correo): void;

    /** Abre y autentica una conexion con $config, sin enviar nada. */
    public function verificarConexion(ConfiguracionSmtp $config): bool;
}
