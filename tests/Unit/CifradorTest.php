<?php
namespace Tests\Unit;

use App\Shared\Configuracion\Cifrador;
use PHPUnit\Framework\TestCase;
use RuntimeException;

final class CifradorTest extends TestCase
{
    private const CLAVE = 'clave-de-prueba-de-al-menos-32-caracteres';

    public function testCifraYDescifraSinRepetirElResultado(): void
    {
        $cifrador = new Cifrador(self::CLAVE);
        $uno = $cifrador->cifrar('secreto ñandú');
        $otro = $cifrador->cifrar('secreto ñandú');

        $this->assertNotSame($uno, $otro);
        $this->assertStringNotContainsString('secreto', base64_decode($uno));
        $this->assertSame('secreto ñandú', $cifrador->descifrar($uno));
    }

    public function testOtraClaveNoDescifra(): void
    {
        $cifrado = (new Cifrador(self::CLAVE))->cifrar('secreto');

        $this->expectException(RuntimeException::class);
        (new Cifrador(strrev(self::CLAVE)))->descifrar($cifrado);
    }

    public function testUnValorAlteradoSeRechaza(): void
    {
        $cifrador = new Cifrador(self::CLAVE);
        $bytes = base64_decode($cifrador->cifrar('secreto'));
        $bytes[strlen($bytes) - 1] = $bytes[strlen($bytes) - 1] ^ "\x01";

        $this->expectException(RuntimeException::class);
        $cifrador->descifrar(base64_encode($bytes));
    }

    public function testUnaClaveCortaNoSirve(): void
    {
        $cifrador = new Cifrador('corta');

        $this->assertFalse($cifrador->disponible());
        $this->expectException(RuntimeException::class);
        $cifrador->cifrar('secreto');
    }
}
