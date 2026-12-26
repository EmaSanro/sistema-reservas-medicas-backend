<?php
namespace App\Admin\Service;

use App\Admin\DTOs\Request\SmtpRequest;
use App\Admin\DTOs\Response\RespuestaContacto;
use App\Admin\DTOs\Response\RespuestaSmtp;
use App\Auditoria\Model\Operacion;
use App\Auditoria\Service\AuditoriaService;
use App\Auth\Repository\AuthRepository;
use App\Auth\Service\RateLimiter;
use App\Security\UsuarioAutenticado;
use App\Shared\Configuracion\Cifrador;
use App\Shared\Configuracion\ConfiguracionRepository;
use App\Shared\Exceptions\BusinessValidationException;
use App\Shared\Mail\ConfiguracionSmtp;
use App\Shared\Mail\Mailer;
use App\Shared\Mail\ProveedorSmtp;
use App\Soporte\ContactoSoporte;
use RuntimeException;

class ConfiguracionService {
    private const PUERTO_TLS = 587;

    public function __construct(
        private ConfiguracionRepository $repo,
        private ContactoSoporte $contacto,
        private ProveedorSmtp $proveedor,
        private Cifrador $cifrador,
        private Mailer $mailer,
        private AuthRepository $authRepo,
        private RateLimiter $rateLimiter,
        private AuditoriaService $auditoria,
    ) {}

    public function obtenerContacto(): RespuestaContacto {
        $guardado = $this->repo->obtener(ContactoSoporte::CLAVE);
        $contacto = $this->contacto->obtener();

        return new RespuestaContacto(
            $contacto["email"] ?? "",
            $contacto["telefono"] ?? "",
            $contacto["horario"] ?? "",
            $guardado === null ? "env" : "panel",
            $guardado["actualizado_en"] ?? null,
            $guardado["actualizado_por"] ?? null,
        );
    }

    /**
     * @param array<string, string> $input ya validado; un dato vacio deja de mostrarse
     */
    public function guardarContacto(array $input, UsuarioAutenticado $admin): RespuestaContacto {
        $antes = $this->contacto->obtener();
        $nuevo = [];
        foreach (["email", "telefono", "horario"] as $campo) {
            $valor = trim($input[$campo] ?? "");
            if ($valor !== "") {
                $nuevo[$campo] = $valor;
            }
        }

        $this->repo->guardar(ContactoSoporte::CLAVE, json_encode((object) $nuevo, JSON_UNESCAPED_UNICODE), false, $admin->id);
        $this->auditoria->registrar(Operacion::CONFIGURACION_CONTACTO, null, [
            "cambios" => AuditoriaService::diferencias(
                $antes + ["email" => "", "telefono" => "", "horario" => ""],
                $nuevo + ["email" => "", "telefono" => "", "horario" => ""],
            ),
        ]);

        return $this->obtenerContacto();
    }

    public function obtenerSmtp(): RespuestaSmtp {
        $guardado = $this->repo->obtener(ProveedorSmtp::CLAVE);
        $actual = $this->configuracionActual();

        return new RespuestaSmtp(
            $actual?->host ?? "",
            $actual?->port ?? 465,
            $actual?->seguridad ?? ConfiguracionSmtp::SSL,
            $actual?->from ?? "",
            $actual?->fromName ?? "",
            ($actual?->usuario ?? "") !== "",
            ($actual?->password ?? "") !== "",
            $this->cifrador->disponible(),
            $actual !== null,
            $guardado === null ? "env" : "panel",
            $guardado["actualizado_en"] ?? null,
            $guardado["actualizado_por"] ?? null,
        );
    }

    /**
     * Guarda la configuracion SMTP cifrada, despues de comprobar que conecta.
     *
     * La contraseña guardada no se puede "redirigir": cambiar el servidor, el
     * puerto o el usuario obliga a escribirla de nuevo, y guardar exige la
     * contraseña del admin.
     */
    public function guardarSmtp(SmtpRequest $request, UsuarioAutenticado $admin, string $ip): RespuestaSmtp {
        $this->confirmarPassword($request->passwordActual, $admin, $ip);

        if (!$this->cifrador->disponible()) {
            throw new BusinessValidationException("Falta configurar CONFIG_KEY en el servidor para guardar credenciales");
        }

        $actual = $this->configuracionActual();
        $cambiaDestino = $actual === null
            || strcasecmp($actual->host, $request->host) !== 0
            || $actual->port !== $request->port;

        if ($request->password === "" && ($cambiaDestino || $request->usuario !== "" || $actual->password === "")) {
            throw new BusinessValidationException(
                "Escribí la contraseña SMTP: es obligatoria al cambiar el servidor, el puerto o el usuario",
                "password"
            );
        }
        $usuario = $request->usuario !== "" ? $request->usuario : ($actual?->usuario ?? "");
        if ($usuario === "") {
            throw new BusinessValidationException("Escribí el usuario SMTP", "usuario");
        }

        $nueva = new ConfiguracionSmtp(
            $request->host,
            $request->port,
            $request->port === self::PUERTO_TLS ? ConfiguracionSmtp::TLS : ConfiguracionSmtp::SSL,
            $usuario,
            $request->password !== "" ? $request->password : $actual->password,
            $request->from,
            $request->fromName,
        );

        if (!$this->mailer->verificarConexion($nueva)) {
            throw new BusinessValidationException(
                "No se pudo conectar con esos datos. Se mantiene la configuración anterior."
            );
        }

        $this->repo->guardar(ProveedorSmtp::CLAVE, $this->cifrador->cifrar(json_encode([
            "host" => $nueva->host,
            "port" => $nueva->port,
            "seguridad" => $nueva->seguridad,
            "usuario" => $nueva->usuario,
            "password" => $nueva->password,
            "from" => $nueva->from,
            "from_name" => $nueva->fromName,
        ], JSON_THROW_ON_ERROR)), true, $admin->id);

        // Solo que campos cambiaron, sin ningun valor.
        $campos = array_keys(array_filter([
            "host" => $actual?->host !== $nueva->host,
            "port" => $actual?->port !== $nueva->port,
            "usuario" => $actual?->usuario !== $nueva->usuario,
            "clave_smtp" => $request->password !== "",
            "from" => $actual?->from !== $nueva->from,
            "from_name" => $actual?->fromName !== $nueva->fromName,
        ]));
        $this->auditoria->registrar(Operacion::CONFIGURACION_SMTP, null, ["campos" => $campos]);

        return $this->obtenerSmtp();
    }

    /** null si lo guardado no se puede leer (por ejemplo, cambio CONFIG_KEY). */
    private function configuracionActual(): ?ConfiguracionSmtp {
        try {
            return $this->proveedor->obtener();
        } catch (RuntimeException | \JsonException $e) {
            error_log("No se pudo leer la configuracion SMTP guardada: {$e->getMessage()}");
            return null;
        }
    }

    private function confirmarPassword(#[\SensitiveParameter] string $password, UsuarioAutenticado $admin, string $ip): void {
        $clave = "config-smtp:{$admin->id}";
        $this->rateLimiter->checkLogin($clave, $ip);

        $hash = $this->authRepo->obtenerHash($admin->id);
        if ($hash === null || !password_verify($password, $hash)) {
            $this->rateLimiter->recordLoginFailure($clave, $ip);
            throw new BusinessValidationException("La contraseña actual no es correcta", "password_actual");
        }
        $this->rateLimiter->clearLoginAttempts($clave);
    }
}
