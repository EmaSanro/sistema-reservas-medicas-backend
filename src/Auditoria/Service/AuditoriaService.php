<?php
namespace App\Auditoria\Service;

use App\Auditoria\Model\Actor;
use App\Auditoria\Model\Operacion;
use App\Auditoria\Repository\AuditoriaRepository;
use App\Security\RequestContext;
use Throwable;

/**
 * Punto unico para dejar constancia de lo que pasa en el sistema. Lo llaman
 * los services despues de que la operacion salio bien.
 */
class AuditoriaService {

    /** Claves que nunca se guardan, vengan de donde vengan. */
    private const SENSIBLES = ['password', 'password_actual', 'password_nueva', 'password_temporal', 'token', 'texto_nota'];

    private const JSON = JSON_UNESCAPED_UNICODE | JSON_INVALID_UTF8_SUBSTITUTE;

    public function __construct(private AuditoriaRepository $repo) {}

    /**
     * Para cambios que ya se guardaron: si el registro falla, la operacion no
     * se deshace (ya ocurrio) y el evento completo queda en el log.
     *
     * @param array<string, mixed> $detalle
     * @param list<int> $usuarios ids de las cuentas involucradas, para filtrar el historial de cada una
     */
    public function registrar(
        Operacion $operacion,
        ?int $entidadId = null,
        array $detalle = [],
        array $usuarios = [],
        bool $exito = true,
        ?Actor $actor = null,
    ): void {
        $evento = $this->evento($operacion, $entidadId, $detalle, $usuarios, $exito, $actor);
        try {
            $this->repo->insertar($evento);
        } catch (Throwable $e) {
            error_log("AUDITORIA SIN GUARDAR ({$e->getMessage()}): " . json_encode($evento, self::JSON));
        }
    }

    /**
     * Para lecturas de datos clinicos: si no se puede dejar constancia, la
     * excepcion sube y los datos no se entregan.
     *
     * @param list<int> $usuarios
     * @param array<string, mixed> $detalle
     */
    public function registrarLectura(Operacion $operacion, int $entidadId, array $usuarios = [], array $detalle = []): void {
        $this->repo->insertar($this->evento($operacion, $entidadId, $detalle, $usuarios, true, null));
    }

    /**
     * Solo los campos que cambiaron, como {campo: {antes, despues}}.
     *
     * @param array<string, mixed> $antes
     * @param array<string, mixed> $despues
     * @return array<string, array{antes: mixed, despues: mixed}>
     */
    public static function diferencias(array $antes, array $despues): array {
        $cambios = [];
        foreach ($despues as $campo => $valor) {
            $previo = $antes[$campo] ?? null;
            if ($previo !== $valor && !in_array($campo, self::SENSIBLES, true)) {
                $cambios[$campo] = ['antes' => $previo, 'despues' => $valor];
            }
        }
        return $cambios;
    }

    /**
     * @param array<string, mixed> $detalle
     * @param list<int> $usuarios
     * @return array<string, mixed>
     */
    private function evento(Operacion $operacion, ?int $entidadId, array $detalle, array $usuarios, bool $exito, ?Actor $actor): array {
        $actor ??= self::actorActual();

        $detalle = array_diff_key($detalle, array_flip(self::SENSIBLES));
        $usuarios = array_values(array_unique(array_map('intval', $usuarios)));
        if ($usuarios !== []) {
            $detalle['usuarios'] = $usuarios;
        }

        return [
            'operacion' => $operacion->value,
            'entidad' => $operacion->entidad(),
            'entidad_id' => $entidadId,
            'actor_id' => $actor->id,
            'actor_nombre' => mb_substr($actor->nombre, 0, 121),
            'actor_rol' => $actor->rol,
            'resultado' => $exito ? 'exito' : 'fallo',
            'detalle' => $detalle === [] ? null : json_encode($detalle, self::JSON),
            'ip' => RequestContext::ip(),
        ];
    }

    private static function actorActual(): Actor {
        if (RequestContext::tieneUsuario()) {
            $usuario = RequestContext::usuario();
            return new Actor($usuario->id, $usuario->nombre, $usuario->rol);
        }
        return PHP_SAPI === 'cli' ? Actor::sistema() : Actor::anonimo();
    }
}
