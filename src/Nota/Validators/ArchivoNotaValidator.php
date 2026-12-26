<?php
namespace App\Nota\Validators;

use App\Nota\Exceptions\SubidaArchivoException;
use App\Nota\Exceptions\TamanioArchivoException;
use App\Nota\Exceptions\TipoArchivoInvalidoException;
use App\Nota\Model\TiposArchivosPermitidos;
use finfo;

class ArchivoNotaValidator {

    public const TAMANIO_MAXIMO_BYTES = 5 * 1024 * 1024;

    /**
     * Valida un archivo subido y devuelve su tipo MIME real.
     *
     * Nada de lo que declara el cliente (el "type" y el "size" de $_FILES, la
     * extension del nombre) es confiable: cualquiera puede mandar un HTML o un
     * ejecutable diciendo que es un PDF. El tipo se detecta leyendo el
     * contenido y el tamaño se mide sobre el archivo recibido.
     *
     * @param array{name: string, tmp_name: string, error: int} $archivo
     */
    public static function validarArchivo(array $archivo): string {
        if (($archivo['error'] ?? UPLOAD_ERR_NO_FILE) !== UPLOAD_ERR_OK || !is_uploaded_file($archivo['tmp_name'] ?? '')) {
            throw new SubidaArchivoException("Error al subir archivo");
        }

        $tamanio = filesize($archivo['tmp_name']);
        if ($tamanio === false || $tamanio === 0) {
            throw new SubidaArchivoException("El archivo está vacío");
        }
        if ($tamanio > self::TAMANIO_MAXIMO_BYTES) {
            throw new TamanioArchivoException("El archivo no puede superar 5MB");
        }

        $mime = (new finfo(FILEINFO_MIME_TYPE))->file($archivo['tmp_name']);
        if ($mime === false || !TiposArchivosPermitidos::esPermitido($mime)) {
            throw new TipoArchivoInvalidoException("Solo se permiten archivos PDF, JPG, JPEG y PNG");
        }

        // La extension tiene que corresponder al contenido: un PDF llamado
        // "foto.png" suele ser un error del usuario o un intento de engaño.
        $extension = strtolower(pathinfo($archivo['name'] ?? '', PATHINFO_EXTENSION));
        if (!in_array($extension, TiposArchivosPermitidos::extensionesDe($mime), true)) {
            throw new TipoArchivoInvalidoException("La extensión del archivo no coincide con su contenido");
        }

        return $mime;
    }
}
