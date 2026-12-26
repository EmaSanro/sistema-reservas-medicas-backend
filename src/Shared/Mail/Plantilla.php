<?php
namespace App\Shared\Mail;

/**
 * Arma los correos a partir de texto plano. Todo lo que entra se escapa: el
 * mensaje lo escribe una persona y nunca se interpreta como HTML.
 */
final class Plantilla {
    /**
     * @param array{email?: string, telefono?: string, horario?: string} $contacto
     */
    public static function correo(string $destinatario, string $asunto, string $mensaje, array $contacto = []): Correo {
        $pie = self::pie($contacto);
        $escapar = static fn(string $t): string => nl2br(htmlspecialchars($t, ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8'), false);

        $html = '<div style="font-family:Arial,sans-serif;color:#0b1f3f;line-height:1.6">'
            . '<p>' . $escapar($mensaje) . '</p>'
            . ($pie === '' ? '' : '<hr><p style="color:#64748b;font-size:13px">' . $escapar($pie) . '</p>')
            . '</div>';

        return new Correo(
            $destinatario,
            $asunto,
            $html,
            $pie === '' ? $mensaje : "{$mensaje}\n\n--\n{$pie}",
            $contacto['email'] ?? null,
        );
    }

    /** @param array{email?: string, telefono?: string, horario?: string} $contacto */
    private static function pie(array $contacto): string {
        $etiquetas = ['email' => 'Email', 'telefono' => 'Teléfono', 'horario' => 'Horario de atención'];
        $lineas = [];
        foreach ($etiquetas as $campo => $etiqueta) {
            if (isset($contacto[$campo])) {
                $lineas[] = "{$etiqueta}: {$contacto[$campo]}";
            }
        }
        return implode("\n", $lineas);
    }
}
