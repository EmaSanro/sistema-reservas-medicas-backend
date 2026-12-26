<?php
namespace App\Shared\Exceptions;

class AlreadyExistsException extends AppException {

    public function __construct(private string $entidad, private string $campo, private mixed $valor) {
        parent::__construct(sprintf("el %s ya esta en uso", $campo));
    }

    public function getField(): string {
        return $this->campo;
    }

    public function getStatusCode(): int {
        return 409;
    }

    public function getSafeMessage(): string
    {
        return sprintf("el %s ya esta en uso",$this->campo);
    }
}