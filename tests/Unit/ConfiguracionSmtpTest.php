<?php
namespace Tests\Unit;

use App\Admin\DTOs\Request\SmtpRequest;
use App\Admin\Service\ConfiguracionService;
use App\Auditoria\Repository\AuditoriaRepository;
use App\Auditoria\Service\AuditoriaService;
use App\Auth\Repository\AccessAttemptRepository;
use App\Auth\Repository\AuthRepository;
use App\Auth\Service\RateLimiter;
use App\Security\UsuarioAutenticado;
use App\Shared\Configuracion\Cifrador;
use App\Shared\Configuracion\ConfiguracionRepository;
use App\Shared\Exceptions\BusinessValidationException;
use App\Shared\Mail\Mailer;
use App\Shared\Mail\ProveedorSmtp;
use App\Soporte\ContactoSoporte;
use PHPUnit\Framework\TestCase;

final class ConfiguracionSmtpTest extends TestCase
{
    private const PASSWORD_ADMIN = 'ClaveAdmin1';

    private array $envPrevio;
    /** @var array<string, array{valor: string, actualizado_en: string, actualizado_por: string}> */
    private array $guardado = [];
    /** @var list<array<string, mixed>> */
    private array $eventos = [];
    private bool $conecta = true;

    protected function setUp(): void
    {
        $this->envPrevio = $_ENV;
        $_ENV = [
            'SMTP_HOST' => 'smtp.actual.com',
            'SMTP_PORT' => '465',
            'SMTP_USER' => 'usuario-actual',
            'SMTP_PASS' => 'clave-actual',
        ] + $_ENV;
    }

    protected function tearDown(): void
    {
        $_ENV = $this->envPrevio;
    }

    public function testGuardaCifradoYNuncaDevuelveLasCredenciales(): void
    {
        $respuesta = $this->guardar($this->pedido('smtp.nuevo.com', usuario: 'usuario-nuevo', password: 'clave-nueva'));

        $this->assertSame('smtp.nuevo.com', $respuesta->host);
        $this->assertSame('panel', $respuesta->origen);
        $this->assertTrue($respuesta->usuario_configurado);
        $this->assertTrue($respuesta->password_configurada);

        foreach ([json_encode($respuesta), $this->guardado['smtp']['valor'], json_encode($this->eventos)] as $texto) {
            $this->assertStringNotContainsString('usuario-nuevo', $texto);
            $this->assertStringNotContainsString('clave-nueva', $texto);
        }
    }

    public function testMismoServidorConservaLasCredenciales(): void
    {
        $respuesta = $this->guardar($this->pedido('smtp.actual.com'));

        $this->assertTrue($respuesta->password_configurada);
    }

    public function testCambiarDeServidorExigeVolverAEscribirLaClave(): void
    {
        $this->assertRechazo('password', $this->pedido('smtp.ajeno.com'));
    }

    public function testCambiarDePuertoExigeVolverAEscribirLaClave(): void
    {
        $this->assertRechazo('password', $this->pedido('smtp.actual.com', port: 587));
    }

    public function testCambiarDeUsuarioExigeVolverAEscribirLaClave(): void
    {
        $this->assertRechazo('password', $this->pedido('smtp.actual.com', usuario: 'otro'));
    }

    public function testSiNoConectaNoSeGuarda(): void
    {
        $this->conecta = false;

        $this->assertRechazo(null, $this->pedido('smtp.nuevo.com', password: 'clave-nueva'));
    }

    public function testSinLaContrasenaDelAdminNoSeGuarda(): void
    {
        $this->assertRechazo('password_actual', $this->pedido('smtp.actual.com', passwordActual: 'Otra12345'));
    }

    private function assertRechazo(?string $campo, SmtpRequest $pedido): void
    {
        try {
            $this->guardar($pedido);
            $this->fail('Debia rechazarse');
        } catch (BusinessValidationException $e) {
            $this->assertSame($campo, $e->getField());
            $this->assertSame([], $this->guardado);
        }
    }

    private function pedido(string $host, int $port = 465, string $usuario = '', string $password = '', string $passwordActual = self::PASSWORD_ADMIN): SmtpRequest
    {
        return new SmtpRequest($host, $port, 'avisos@x.com', 'Clinica', $passwordActual, $usuario, $password);
    }

    private function guardar(SmtpRequest $pedido): object
    {
        $repo = $this->createStub(ConfiguracionRepository::class);
        $repo->method('obtener')->willReturnCallback(fn(string $clave) => $this->guardado[$clave] ?? null);
        $repo->method('guardar')->willReturnCallback(function (string $clave, string $valor): void {
            $this->guardado[$clave] = ['valor' => $valor, 'actualizado_en' => '2026-12-26 10:00:00', 'actualizado_por' => 'Admin'];
        });

        $auth = $this->createStub(AuthRepository::class);
        $auth->method('obtenerHash')->willReturn(password_hash(self::PASSWORD_ADMIN, PASSWORD_BCRYPT, ['cost' => 4]));
        $intentos = $this->createStub(AccessAttemptRepository::class);
        $intentos->method('countSince')->willReturn(['attempts' => 0, 'last' => null]);
        $auditoria = $this->createStub(AuditoriaRepository::class);
        $auditoria->method('insertar')->willReturnCallback(function (array $evento): void {
            $this->eventos[] = $evento;
        });
        $mailer = $this->createStub(Mailer::class);
        $mailer->method('verificarConexion')->willReturn($this->conecta);

        $cifrador = new Cifrador(str_repeat('k', 40));
        $servicio = new ConfiguracionService(
            $repo,
            new ContactoSoporte($repo),
            new ProveedorSmtp($repo, $cifrador),
            $cifrador,
            $mailer,
            $auth,
            new RateLimiter($intentos),
            new AuditoriaService($auditoria),
        );

        return $servicio->guardarSmtp($pedido, new UsuarioAutenticado(9, 'Admin', 'Admin General'), '127.0.0.1');
    }
}
