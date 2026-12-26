<?php
namespace App\Nota\Model;

class TiposArchivosPermitidos {
    public const PDF = "application/pdf";
    public const JPEG = "image/jpeg";
    public const PNG = "image/png";

    /**
     * Tipo MIME real (detectado del contenido) => extensiones validas.
     * La primera es la que se usa al guardar el archivo en disco.
     */
    private const EXTENSIONES = [
        self::PDF => ["pdf"],
        self::JPEG => ["jpg", "jpeg"],
        self::PNG => ["png"],
    ];

    public static function obtenerTodos(): array {
        return array_keys(self::EXTENSIONES);
    }

    public static function esPermitido(string $mime): bool {
        return isset(self::EXTENSIONES[$mime]);
    }

    /**
     * @return list<string>
     */
    public static function extensionesDe(string $mime): array {
        return self::EXTENSIONES[$mime] ?? [];
    }

    public static function extensionPrincipal(string $mime): string {
        return self::EXTENSIONES[$mime][0];
    }
}
