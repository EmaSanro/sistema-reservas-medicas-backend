<?php
/**
 * Servidor SMTP de mentira para las pruebas: acepta todo y guarda cada mensaje
 * en un archivo, sin reenviarlo. Rechaza los destinatarios que contengan
 * "rechazado", para probar los envios fallidos.
 *
 *   php tests/e2e/smtp_sink.php [directorio] [puerto]
 */
$dir = $argv[1] ?? '/tmp/smtp-sink';
if (!is_dir($dir)) {
    mkdir($dir, 0777, true);
}
array_map('unlink', glob("$dir/*.eml"));

$servidor = stream_socket_server('tcp://127.0.0.1:' . (int) ($argv[2] ?? 1025), $errno, $error);
if ($servidor === false) {
    fwrite(STDERR, "No se pudo abrir el puerto: $error\n");
    exit(1);
}

$numero = 0;
while (true) {
    $cliente = @stream_socket_accept($servidor, -1);
    if ($cliente === false) {
        continue;
    }
    stream_set_timeout($cliente, 20);
    fwrite($cliente, "220 sink\r\n");

    while (($linea = fgets($cliente)) !== false) {
        $comando = strtoupper(substr($linea, 0, 4));
        if ($comando === 'DATA') {
            fwrite($cliente, "354 adelante\r\n");
            $mensaje = '';
            while (($parte = fgets($cliente)) !== false && rtrim($parte, "\r\n") !== '.') {
                $mensaje .= $parte;
            }
            file_put_contents(sprintf('%s/%04d.eml', $dir, ++$numero), $mensaje);
            fwrite($cliente, "250 recibido\r\n");
        } elseif ($comando === 'RCPT' && str_contains($linea, 'rechazado')) {
            fwrite($cliente, "550 casilla inexistente\r\n");
        } elseif ($comando === 'QUIT') {
            fwrite($cliente, "221 chau\r\n");
            break;
        } else {
            fwrite($cliente, "250 ok\r\n");
        }
    }
    fclose($cliente);
}
