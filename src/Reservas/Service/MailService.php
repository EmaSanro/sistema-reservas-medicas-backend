<?php

namespace App\Reservas\Service;

use App\Shared\Mail\Correo;
use App\Shared\Mail\Mailer;

class MailService {
    public function __construct(private Mailer $mailer) {}

    public function enviarRecordatorio(string $emailPaciente, string $fecha, string $contenidoIcs): bool {
        $texto = "Tienes una reserva mañana "
            . date("d/m/Y", strtotime($fecha))
            . " a las " . date("H:i", strtotime($fecha))
            . ". Por favor, no olvides asistir.";

        $this->mailer->enviar(new Correo(
            $emailPaciente,
            "Recordatorio de Reserva",
            $texto,
            $texto,
            adjuntos: [["contenido" => $contenidoIcs, "nombre" => "reserva-medica.ics", "tipo" => "text/calendar"]],
        ));

        return true;
    }
}
