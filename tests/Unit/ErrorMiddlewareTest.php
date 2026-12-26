<?php
namespace Tests\Unit;

use App\Auth\Exceptions\UsuarioInactivoException;
use App\Auth\Exceptions\WrongCredentialsException;
use App\Middleware\ErrorMiddleware;
use App\Shared\Exceptions\AppException;
use PHPUnit\Framework\TestCase;

final class ErrorMiddlewareTest extends TestCase
{
    public function testCuentaInactivaRespondeCodigoYContacto(): void
    {
        $contacto = ['email' => 'soporte@clinica.com', 'telefono' => '+54 291 450-0000'];
        $e = new UsuarioInactivoException(contacto: $contacto);

        $this->assertSame(401, $e->getStatusCode());
        $this->assertSame([
            'message' => $e->getSafeMessage(),
            'code' => 'USUARIO_INACTIVO',
            'contacto' => $contacto,
        ], $this->cuerpo($e));
    }

    public function testSinContactoConfiguradoLaClaveNoViaja(): void
    {
        $cuerpo = $this->cuerpo(new UsuarioInactivoException(contacto: []));

        $this->assertSame('USUARIO_INACTIVO', $cuerpo['code']);
        $this->assertArrayNotHasKey('contacto', $cuerpo);
    }

    public function testUnErrorSinCodigoNoAgregaClaves(): void
    {
        $e = new WrongCredentialsException();

        $this->assertSame(['message' => $e->getSafeMessage()], $this->cuerpo($e));
    }

    public function testLosExtrasNoPisanElMensajeNiElCodigo(): void
    {
        $e = new class extends AppException {
            public function getStatusCode(): int { return 400; }
            public function getSafeMessage(): string { return 'mensaje real'; }
            public function getErrorCode(): ?string { return 'CODIGO_REAL'; }
            public function getExtra(): array { return ['message' => 'pisado', 'code' => 'pisado', 'otro' => 1]; }
        };

        $this->assertSame(['message' => 'mensaje real', 'code' => 'CODIGO_REAL', 'otro' => 1], $this->cuerpo($e));
    }

    /** @return array<string, mixed> */
    private function cuerpo(\Throwable $e): array
    {
        ob_start();
        ErrorMiddleware::handleException($e);
        $json = ob_get_clean();

        return json_decode($json, true, flags: JSON_THROW_ON_ERROR);
    }
}
