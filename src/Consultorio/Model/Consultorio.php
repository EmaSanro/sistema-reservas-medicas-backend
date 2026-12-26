<?php
namespace App\Consultorio\Model;

use App\Shared\Entity;
use App\Shared\Exceptions\BusinessValidationException;
use App\Shared\Validators\Reglas;

class Consultorio extends Entity
{
    private string $ciudad;
    private string $direccion;
    private string $horario_apertura;
    private string $horario_cierre;
    private int|null $idprofesional;

    private function __construct()
    {

    }

    public static function create(string $ciudad, string $direccion, string $horario_apertura, string $horario_cierre, int|null $idprofesional): self
    {
        $consultorio = new self();
        $consultorio->setCiudad($ciudad);
        $consultorio->setDireccion($direccion);
        $consultorio->setHorarioApertura($horario_apertura);
        $consultorio->setHorarioCierre($horario_cierre);
        $consultorio->setIdprofesional($idprofesional);
        $consultorio->validarHorarios();

        return $consultorio;
    }

    public function setCiudad(string $ciudad): void
    {
        $this->maxLength($ciudad, 60, 'ciudad');
        $this->ciudad = $ciudad;
    }

    public function setDireccion(string $direccion): void
    {
        $this->maxLength($direccion, 100, 'direccion');
        $this->direccion = $direccion;
    }

    public function setHorarioApertura(string $horario_apertura): void
    {
        $this->validarFormatoHorario($horario_apertura, 'horario_apertura');
        $this->horario_apertura = $horario_apertura;
    }

    public function setHorarioCierre(string $horario_cierre): void
    {
        $this->validarFormatoHorario($horario_cierre, 'horario_cierre');
        $this->horario_cierre = $horario_cierre;
    }

    /**
     * Invariante del consultorio: abre antes de cerrar. Va en la entidad y no
     * solo en el validator porque una actualizacion parcial puede traer un
     * unico horario, y recien al combinarlo con el persistido se sabe si el
     * par resultante es coherente.
     */
    public function validarHorarios(): void
    {
        if ($this->horario_apertura >= $this->horario_cierre) {
            throw new BusinessValidationException("El horario de cierre debe ser posterior al de apertura", 'horario_cierre');
        }
    }

    /**
     * Indica si un turno que arranca a $horaInicio y termina a $horaFin
     * (ambas "HH:MM") cae completo dentro del horario de atencion.
     */
    public function atiendeEntre(string $horaInicio, string $horaFin): bool
    {
        return $horaInicio >= $this->horario_apertura
            && $horaFin <= $this->horario_cierre
            && $horaInicio < $horaFin;
    }

    private function validarFormatoHorario(string $horario, string $campo): void
    {
        if (!Reglas::esHorario($horario)) {
            throw new BusinessValidationException("El campo {$campo} debe tener formato HH:MM (24hs)", $campo);
        }
    }

    public function setIdprofesional(int|null $idprofesional): void
    {
        $this->idprofesional = $idprofesional;
    }

    public function getCiudad(): string
    {
        return $this->ciudad;
    }

    public function getDireccion(): string
    {
        return $this->direccion;
    }

    public function getHorarioApertura(): string
    {
        return $this->horario_apertura;
    }

    public function getHorarioCierre(): string
    {
        return $this->horario_cierre;
    }

    public function getIdProfesional(): int|null
    {
        return $this->idprofesional ?? null;
    }

    public static function fromDatabase(array $data): self
    {
        $consultorio = new self();
        $consultorio->id = (int) $data["id"];
        $consultorio->ciudad = $data["ciudad"];
        $consultorio->direccion = $data["direccion"];
        $consultorio->horario_apertura = date("H:i", strtotime($data["horario_apertura"]));
        $consultorio->horario_cierre = date("H:i", strtotime($data["horario_cierre"]));
        $consultorio->idprofesional = isset($data["idprofesional"]) ? (int) $data["idprofesional"] : null;

        return $consultorio;
    }
}
