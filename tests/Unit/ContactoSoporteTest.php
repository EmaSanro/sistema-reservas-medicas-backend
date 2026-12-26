<?php
namespace Tests\Unit;

use App\Shared\Configuracion\ConfiguracionRepository;
use App\Soporte\ContactoSoporte;
use PHPUnit\Framework\TestCase;

final class ContactoSoporteTest extends TestCase
{
    private array $envPrevio;

    protected function setUp(): void
    {
        $this->envPrevio = $_ENV;
        $_ENV['SOPORTE_EMAIL'] = 'env@x.com';
        unset($_ENV['SOPORTE_TELEFONO'], $_ENV['SOPORTE_HORARIO']);
    }

    protected function tearDown(): void
    {
        $_ENV = $this->envPrevio;
    }

    public function testSinNadaGuardadoUsaElEnv(): void
    {
        $this->assertSame(['email' => 'env@x.com'], $this->contacto(null)->obtener());
    }

    public function testLoGuardadoEnElPanelTienePrioridad(): void
    {
        $this->assertSame(['email' => 'panel@x.com'], $this->contacto('{"email":"panel@x.com"}')->obtener());
    }

    public function testVaciarElContactoEnElPanelNoVuelveAlEnv(): void
    {
        $this->assertSame([], $this->contacto('{}')->obtener());
    }

    private function contacto(?string $guardado): ContactoSoporte
    {
        $repo = $this->createStub(ConfiguracionRepository::class);
        $repo->method('obtener')->willReturn($guardado === null ? null : ['valor' => $guardado]);

        return new ContactoSoporte($repo);
    }
}
