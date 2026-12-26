<?php

namespace App\Auth\Exceptions;

use App\Shared\Exceptions\AppException;
use AppConfig\SoporteConfig;

/**
 * La cuenta existe pero esta dada de baja.
 *
 * Responde 401 porque la sesion no sirve para operar: asi el cliente la
 * cierra igual que con un token vencido. El codigo USUARIO_INACTIVO le permite
 * distinguir este caso y mostrar como contactarse para reactivarla.
 *
 * Solo se lanza ante quien ya demostro ser el dueño de la cuenta (contraseña
 * correcta en el login o un token firmado vigente), asi que revelar el estado
 * no permite averiguar que cuentas existen. El motivo de la baja no se expone:
 * lo escribe el admin y puede ser una nota interna.
 *
 * No confundir con UserAlreadyInactiveException, que es 409 y aplica al
 * intentar dar de baja a alguien que ya esta inactivo.
 */
class UsuarioInactivoException extends AppException
{
    public const CODIGO = "USUARIO_INACTIVO";

    /** @var array{email?: string, telefono?: string, horario?: string} */
    private array $contacto;

    /**
     * @param array{email?: string, telefono?: string, horario?: string}|null $contacto
     *        null = el contacto configurado en el .env
     */
    public function __construct(
        string $message = "Tu cuenta está inactiva. Para reactivarla, comunicate con la administración de la clínica.",
        ?array $contacto = null,
    ) {
        parent::__construct($message);
        $this->contacto = $contacto ?? SoporteConfig::contacto();
    }

    public function getStatusCode(): int
    {
        return 401;
    }

    public function getSafeMessage(): string
    {
        return $this->message;
    }

    public function getErrorCode(): ?string
    {
        return self::CODIGO;
    }

    public function getExtra(): array
    {
        // Un array vacio se serializa como [] y no como objeto: si no hay
        // contacto configurado, la clave directamente no va.
        return $this->contacto === [] ? [] : ["contacto" => $this->contacto];
    }
}
