<?php
namespace Tests\Unit;

use App\Nota\Model\TiposArchivosPermitidos;
use App\Nota\Service\ArchivoNotaService;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;

final class ArchivoNotaTest extends TestCase
{
    #[DataProvider('nombres')]
    public function testSanitizarNombre(string $entrada, string $esperado): void
    {
        $this->assertSame($esperado, ArchivoNotaService::sanitizarNombre($entrada));
    }

    public static function nombres(): array
    {
        return [
            'normal' => ['informe (final).PDF', 'informe (final).PDF'],
            'path traversal unix' => ['../../etc/passwd', 'passwd'],
            'ruta de windows' => ['C:\\Users\\ana\\foto ñ.png', 'foto ñ.png'],
            'caracteres de control' => ["a\x00b\r\n.pdf", 'ab.pdf'],
            'bytes que no son utf-8' => ["\xF1ame.png", '?ame.png'],
            'vacio' => ['', 'archivo'],
            'solo una ruta' => ['carpeta/', 'archivo'],
        ];
    }

    public function testElNombreSeRecortaConservandoLaExtension(): void
    {
        $nombre = ArchivoNotaService::sanitizarNombre(str_repeat('a', 300) . '.pdf');

        $this->assertSame(255, mb_strlen($nombre));
        $this->assertStringEndsWith('.pdf', $nombre);
    }

    public function testSoloPdfJpegYPng(): void
    {
        $this->assertTrue(TiposArchivosPermitidos::esPermitido('application/pdf'));
        $this->assertSame(['jpg', 'jpeg'], TiposArchivosPermitidos::extensionesDe('image/jpeg'));
        $this->assertFalse(TiposArchivosPermitidos::esPermitido('text/html'));
        $this->assertFalse(TiposArchivosPermitidos::esPermitido('application/x-php'));
        $this->assertFalse(TiposArchivosPermitidos::esPermitido('image/svg+xml'));
    }
}
