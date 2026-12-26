<?php
namespace Tests\Unit;

use App\Auth\Model\PasswordTemporal;
use App\Auth\Model\Usuario;
use PHPUnit\Framework\TestCase;

final class PasswordTemporalTest extends TestCase
{
    public function testCumpleLaPoliticaYNoUsaCaracteresAmbiguos(): void
    {
        $generadas = [];
        for ($i = 0; $i < 200; $i++) {
            $password = PasswordTemporal::generar();
            Usuario::validarPassword($password);
            $this->assertSame(14, strlen($password));
            $this->assertDoesNotMatchRegularExpression('/[0O1lI]/', $password);
            $generadas[$password] = true;
        }

        $this->assertCount(200, $generadas);
    }
}
