<?php
namespace AppConfig;

use PHPMailer\PHPMailer\PHPMailer;
use PHPMailer\PHPMailer\Exception;

class MailerConfig {

    public static function getMailer() {
        $mail = new PHPMailer(true);

        Env::load();

        $SMTP_HOST = Env::require("SMTP_HOST");
        $SMTP_USER = Env::require("SMTP_USER");
        $SMTP_PASS = Env::require("SMTP_PASS");
        try {
            $mail->isSMTP();
            $mail->Host = $SMTP_HOST;
            $mail->SMTPAuth = true;
            $mail->Username = $SMTP_USER;
            $mail->Password = $SMTP_PASS;
            $mail->SMTPSecure = PHPMailer::ENCRYPTION_SMTPS;
            $mail->Port = 465;
            $mail->setFrom(Env::get("MAIL_FROM", $SMTP_USER), Env::get("MAIL_FROM_NAME", "Sistema de Reservas"));
            return $mail;
        } catch (\Exception $e) {
            throw new \Exception("Mailer Error: $mail->ErrorInfo");
        }
    }

}