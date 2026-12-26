<?php
namespace App\Shared\Configuracion;

use AppConfig\Env;
use RuntimeException;
use SensitiveParameter;

/**
 * Cifrado de los secretos que se guardan en la base (sodium secretbox). La
 * clave sale de CONFIG_KEY y nunca se guarda junto a los datos: un volcado de
 * la base no alcanza para leerlos.
 */
class Cifrador {
    private const LARGO_MINIMO = 32;

    private ?string $clave;

    public function __construct(#[SensitiveParameter] ?string $clave = null) {
        $this->clave = $clave ?? Env::get('CONFIG_KEY');
    }

    public function disponible(): bool {
        return $this->clave !== null && strlen($this->clave) >= self::LARGO_MINIMO;
    }

    public function cifrar(#[SensitiveParameter] string $texto): string {
        $nonce = random_bytes(SODIUM_CRYPTO_SECRETBOX_NONCEBYTES);
        return base64_encode($nonce . sodium_crypto_secretbox($texto, $nonce, $this->claveDerivada()));
    }

    /**
     * @throws RuntimeException si falta la clave, cambio o el dato esta dañado
     */
    public function descifrar(string $cifrado): string {
        $datos = base64_decode($cifrado, true);
        if ($datos === false || strlen($datos) <= SODIUM_CRYPTO_SECRETBOX_NONCEBYTES) {
            throw new RuntimeException("Valor cifrado dañado");
        }

        $texto = sodium_crypto_secretbox_open(
            substr($datos, SODIUM_CRYPTO_SECRETBOX_NONCEBYTES),
            substr($datos, 0, SODIUM_CRYPTO_SECRETBOX_NONCEBYTES),
            $this->claveDerivada()
        );
        if ($texto === false) {
            throw new RuntimeException("No se pudo descifrar: CONFIG_KEY no es la que se uso para guardar");
        }

        return $texto;
    }

    private function claveDerivada(): string {
        if (!$this->disponible()) {
            throw new RuntimeException("CONFIG_KEY no esta configurada o tiene menos de " . self::LARGO_MINIMO . " caracteres");
        }
        return sodium_crypto_generichash($this->clave, '', SODIUM_CRYPTO_SECRETBOX_KEYBYTES);
    }
}
