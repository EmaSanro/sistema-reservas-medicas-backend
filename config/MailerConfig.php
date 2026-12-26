<?php

namespace AppConfig;

use App\Shared\Mail\ConfiguracionSmtp;
use App\Shared\Mail\SmtpConPlazo;
use PHPMailer\PHPMailer\PHPMailer;
use RuntimeException;

class MailerConfig {
    /** Un servidor que no responde no puede dejar colgado el request. */
    private const TIMEOUT_SEGUNDOS = 15;

    public static function getMailer(ConfiguracionSmtp $config): PHPMailer {
        if ($config->host === '') {
            throw new RuntimeException("No hay un servidor de correo configurado");
        }

        $mail = new PHPMailer(true);
        $mail->isSMTP();
        $mail->CharSet = PHPMailer::CHARSET_UTF8;
        $mail->Host = $config->host;
        $mail->Port = $config->port;
        $mail->Timeout = self::TIMEOUT_SEGUNDOS;
        // Timeout corta un silencio; Timelimit, una respuesta que nunca termina
        // (el default de PHPMailer es de 5 minutos).
        $smtp = new SmtpConPlazo();
        $smtp->Timelimit = self::TIMEOUT_SEGUNDOS;
        $mail->setSMTPInstance($smtp);
        $mail->SMTPKeepAlive = true;

        if ($config->seguridad === ConfiguracionSmtp::SIN_CIFRADO) {
            $mail->SMTPSecure = '';
            $mail->SMTPAutoTLS = false;
        } else {
            $mail->SMTPSecure = $config->seguridad === ConfiguracionSmtp::TLS
                ? PHPMailer::ENCRYPTION_STARTTLS
                : PHPMailer::ENCRYPTION_SMTPS;
        }

        $mail->SMTPAuth = $config->usuario !== '';
        $mail->Username = $config->usuario;
        $mail->Password = $config->password;
        $mail->setFrom($config->from !== '' ? $config->from : $config->usuario, $config->fromName);

        return $mail;
    }
}
