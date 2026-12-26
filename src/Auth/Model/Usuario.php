<?php

namespace App\Auth\Model;

use App\Shared\Entity;
use App\Shared\Exceptions\BusinessValidationException;

class Usuario extends Entity
{
    private const PATRON_UPPER_CASE_PASSWORD = '/[A-Z]/';
    private const PATRON_LOWER_CASE_PASSWORD = '/[a-z]/';
    private const PATRON_DIGITO_PASSWORD = '/[0-9]/';
    private const PASSWORD_MAX_BYTES = 72;
    protected string $nombre;
    protected string $apellido;
    protected string $rol;
    protected string $email;
    protected string $telefono;
    protected bool $activo;
    protected string|null $motivo_baja;
    protected string|null $fecha_baja;
    protected string $password;

    protected function __construct() {}

    public static function create(string $nombre, string $apellido, string $rol, string $email, string $telefono, string $password, bool $activo = true, string|null $motivo_baja = null, string|null $fecha_baja = null): self
    {
        $usuario = new self();
        $usuario->setNombre($nombre);
        $usuario->setApellido($apellido);
        $usuario->setRol($rol);
        $usuario->setEmail($email);
        $usuario->setTelefono($telefono);
        $usuario->setActivo($activo);
        $usuario->setMotivoBaja($motivo_baja);
        $usuario->setFechaBaja($fecha_baja);
        $usuario->setPassword($password);

        return $usuario;
    }

    public function setNombre(string $nombre): void
    {
        $this->maxLength($nombre, 50, 'nombre');
        $this->nombre = $nombre;
    }

    public function setApellido(string $apellido): void
    {
        $this->maxLength($apellido, 70, 'apellido');
        $this->apellido = $apellido;
    }

    public function setRol(string $rol): void
    {
        $this->rol = $rol;
    }

    public function setEmail(string $email): void
    {
        $this->maxLength($email, 150, 'email');
        $this->email = $email;
    }

    public function setTelefono(string $telefono): void
    {
        $this->maxLength($telefono, 45, 'telefono');
        $this->telefono = $telefono;
    }

    public function setActivo(bool $activo): void
    {
        $this->activo = $activo;
    }

    public function setMotivoBaja(string|null $motivo_baja): void
    {
        $this->motivo_baja = $motivo_baja;
    }

    public function setFechaBaja(string|null $fecha_baja): void
    {
        $this->fecha_baja = $fecha_baja;
    }

    /**
     * La misma politica de setPassword, para quien cambia la contraseña sin
     * reconstruir la entidad.
     */
    public static function validarPassword(string $password, string $campo = 'password'): void
    {
        (new self())->setPassword($password, $campo);
    }

    public function setPassword(string $password, string $campo = 'password'): void
    {
        $this->minLength($password, 8, $campo);
        // bcrypt descarta lo que pase de 72 bytes: aceptar mas largo haria
        // que dos passwords distintas funcionen como la misma.
        if (strlen($password) > self::PASSWORD_MAX_BYTES) {
            throw new BusinessValidationException('La contraseña no puede superar los ' . self::PASSWORD_MAX_BYTES . ' caracteres', $campo);
        }
        $this->matchPattern($password, self::PATRON_LOWER_CASE_PASSWORD, $campo, 'La contraseña debe tener al menos una minuscula');
        $this->matchPattern($password, self::PATRON_UPPER_CASE_PASSWORD, $campo, 'La contraseña debe tener al menos una mayuscula');
        $this->matchPattern($password, self::PATRON_DIGITO_PASSWORD, $campo, 'La contraseña debe tener al menos un digito');
        $this->password = $password;
    }

    public function getNombre(): string
    {
        return $this->nombre;
    }

    public function getApellido(): string
    {
        return $this->apellido;
    }

    public function getRol(): string
    {
        return $this->rol;
    }

    public function getEmail(): string
    {
        return $this->email;
    }

    public function getTelefono(): string
    {
        return $this->telefono;
    }

    public function isActivo(): bool
    {
        return $this->activo;
    }

    public function getMotivoBaja(): string|null
    {
        return $this->motivo_baja ?? null;
    }

    public function getFechaBaja(): string|null
    {
        return $this->fecha_baja ?? null;
    }

    /**
     * Columnas que componen una fila de usuario, en el mismo orden que las
     * consume fromDatabase(). Mantener ambas en sincronia: si se agrega un
     * campo hay que tocarlas juntas.
     *
     * Nota: password queda deliberadamente afuera. La unica query que la
     * proyecta es AuthRepository::buscarCredenciales().
     */
    public static function columnasSelect(string $alias = ''): string
    {
        $prefijo = $alias === '' ? '' : $alias . '.';
        $columnas = ['id', 'nombre', 'apellido', 'rol', 'email', 'telefono', 'activo', 'motivo_baja', 'fecha_baja'];

        return implode(', ', array_map(static fn(string $c): string => $prefijo . $c, $columnas));
    }

    public static function fromDatabase(array $data): self
    {
        $usuario = new self();
        $usuario->id = (int) $data["id"];
        $usuario->nombre = $data["nombre"];
        $usuario->apellido = $data["apellido"];
        $usuario->rol = $data["rol"];
        $usuario->email = $data["email"];
        $usuario->telefono = $data["telefono"];
        $usuario->activo = (bool) $data["activo"];
        $usuario->motivo_baja = $data["motivo_baja"];
        $usuario->fecha_baja = $data["fecha_baja"];

        return $usuario;
    }
}
