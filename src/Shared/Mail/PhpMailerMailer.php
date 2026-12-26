<?php
namespace App\Shared\Mail;

use AppConfig\MailerConfig;
use PHPMailer\PHPMailer\PHPMailer;
use Throwable;

class PhpMailerMailer implements Mailer {
    private ?PHPMailer $mailer = null;

    public function __construct(private ProveedorSmtp $proveedor) {}

    public function enviar(Correo $correo): void {
        try {
            // Se reutiliza la conexion entre envios del mismo request.
            $mail = $this->mailer ??= MailerConfig::getMailer($this->proveedor->obtener());

            // PHPMailer acumula destinatarios y adjuntos entre llamadas.
            $mail->clearAllRecipients();
            $mail->clearReplyTos();
            $mail->clearAttachments();

            $mail->addAddress($correo->destinatario);
            if ($correo->responderA !== null) {
                $mail->addReplyTo($correo->responderA);
            }
            $mail->isHTML(true);
            $mail->Subject = $correo->asunto;
            $mail->Body = $correo->html;
            $mail->AltBody = $correo->texto;
            foreach ($correo->adjuntos as $adjunto) {
                $mail->addStringAttachment($adjunto['contenido'], $adjunto['nombre'], PHPMailer::ENCODING_BASE64, $adjunto['tipo']);
            }

            $mail->send();
        } catch (Throwable $e) {
            throw new EnvioCorreoException($e);
        }
    }

    public function verificarConexion(ConfiguracionSmtp $config): bool {
        try {
            $mail = MailerConfig::getMailer($config);
            $conectado = $mail->smtpConnect();
            $mail->smtpClose();
            return $conectado;
        } catch (Throwable $e) {
            error_log("No se pudo conectar al servidor de correo: {$e->getMessage()}");
            return false;
        }
    }
}
