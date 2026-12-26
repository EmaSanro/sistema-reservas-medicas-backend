<?php
namespace App\Shared\Mail;

use PHPMailer\PHPMailer\SMTP;

/**
 * PHPMailer aplica Timelimit a cada comando por separado y despues sigue con
 * el siguiente: un servidor que contesta a cuentagotas retiene el request
 * varias veces ese tiempo. Aca, al primer comando vencido se corta la conexion.
 */
final class SmtpConPlazo extends SMTP {

    protected function get_lines() {
        $inicio = microtime(true);
        $respuesta = parent::get_lines();
        if (microtime(true) - $inicio >= $this->Timelimit) {
            $this->close();
            return '';
        }
        return $respuesta;
    }
}
