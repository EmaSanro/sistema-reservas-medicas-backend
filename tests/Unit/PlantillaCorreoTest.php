<?php
namespace Tests\Unit;

use App\Shared\Mail\Plantilla;
use PHPUnit\Framework\TestCase;

final class PlantillaCorreoTest extends TestCase
{
    public function testEscapaElMensajeYConservaLosSaltosDeLinea(): void
    {
        $correo = Plantilla::correo('a@x.com', 'Asunto', "Hola\n<a href=\"http://x\">click</a>");

        $this->assertStringNotContainsString('<a href', $correo->html);
        $this->assertStringContainsString('&lt;a href=&quot;', $correo->html);
        $this->assertStringContainsString("Hola<br>", $correo->html);
        $this->assertNull($correo->responderA);
    }

    public function testElContactoVaAlPieYEsLaDireccionDeRespuesta(): void
    {
        $correo = Plantilla::correo('a@x.com', 'Asunto', 'Hola', ['email' => 'ayuda@x.com', 'telefono' => '2915550000']);

        $this->assertSame('ayuda@x.com', $correo->responderA);
        $this->assertStringContainsString('Email: ayuda@x.com', $correo->texto);
        $this->assertStringContainsString('Teléfono: 2915550000', $correo->html);
    }
}
