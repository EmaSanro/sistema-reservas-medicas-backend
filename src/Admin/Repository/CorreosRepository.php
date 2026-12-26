<?php
namespace App\Admin\Repository;

use App\Admin\Model\EstadoCorreo;
use App\Admin\Validators\CorreoSearchValidator;
use App\Shared\Repository;
use App\Shared\Search\SearchQueryBuilder;
use LogicException;

class CorreosRepository extends Repository {

    /** Un envio reclamado hace mas que esto se considera abandonado (request cortado). */
    private const MINUTOS_RECLAMO = 5;

    private const SELECT = "
        SELECT c.id, c.usuario_id, CONCAT(u.nombre, ' ', u.apellido) AS usuario, c.destinatario, c.tipo,
               c.asunto, c.mensaje, c.estado, CONCAT(a.nombre, ' ', a.apellido) AS enviado_por,
               c.created_at, c.enviado_en
        FROM correo_enviado c
        JOIN usuario u ON u.id = c.usuario_id
        LEFT JOIN usuario a ON a.id = c.enviado_por
    ";

    protected function getTableName(): string {
        return "correo_enviado";
    }

    protected function getEntityClass(): string {
        throw new LogicException("correo_enviado no mapea a una entidad");
    }

    /**
     * Deja un correo registrado como pendiente. El destinatario se toma de la
     * cuenta: nunca llega una direccion desde afuera.
     */
    public function encolar(int $usuarioId, string $tipo, string $asunto, string $mensaje, ?int $enviadoPor): int {
        return $this->insertAndGetId(
            "INSERT INTO correo_enviado (usuario_id, destinatario, tipo, asunto, mensaje, estado, enviado_por)
             SELECT id, email, :tipo, :asunto, :mensaje, :estado, :enviado_por FROM usuario WHERE id = :usuario",
            [
                "tipo" => $tipo,
                "asunto" => $asunto,
                "mensaje" => $mensaje,
                "estado" => EstadoCorreo::PENDIENTE,
                "enviado_por" => $enviadoPor,
                "usuario" => $usuarioId,
            ]
        );
    }

    /**
     * @param array<string, string> $filtros
     * @return array{data: list<array<string, mixed>>, total: int}
     */
    public function listar(array $filtros, int $page, int $limit): array {
        $built = SearchQueryBuilder::build(CorreoSearchValidator::definitions(), $filtros);
        $sql = self::SELECT
            . ($built['where'] === [] ? "" : " WHERE " . implode(" AND ", $built['where']))
            . " ORDER BY c.id DESC";

        return $this->findPaginatedByQueryAs($sql, static fn(array $row): array => $row, $built['params'], $page, $limit);
    }

    /** @return array<string, mixed>|null */
    public function obtener(int $id): ?array {
        return $this->fetchOneRow(self::SELECT . " WHERE c.id = :id", ["id" => $id]);
    }

    /**
     * Ids de lo que falta enviar: primero lo que nunca se intento.
     *
     * @return list<int>
     */
    public function idsPorEnviar(int $limite): array {
        $filas = $this->fetchRows(
            "SELECT id FROM correo_enviado WHERE " . self::condicionPorEnviar() . "
             ORDER BY estado = :fallido, id LIMIT " . max(1, $limite),
            $this->parametrosPorEnviar() + ["fallido" => EstadoCorreo::FALLIDO]
        );

        return array_map(static fn(array $fila): int => (int) $fila["id"], $filas);
    }

    public function contarPorEnviar(): int {
        return (int) $this->fetchOneRow(
            "SELECT COUNT(*) AS total FROM correo_enviado WHERE " . self::condicionPorEnviar(),
            $this->parametrosPorEnviar()
        )["total"];
    }

    /**
     * Toma un correo para enviarlo. Devuelve false si ya se envio o lo esta
     * enviando otro request: asi nadie recibe el mismo aviso dos veces.
     */
    public function reclamar(int $id): bool {
        return $this->executeQuery(
            "UPDATE correo_enviado SET estado = :enviando, reclamado_en = NOW()
             WHERE id = :id AND " . self::condicionPorEnviar(),
            $this->parametrosPorEnviar() + ["enviando" => EstadoCorreo::ENVIANDO, "id" => $id]
        );
    }

    public function marcarResultado(int $id, bool $enviado): void {
        $this->prepareAndExecute(
            "UPDATE correo_enviado SET estado = :estado, enviado_en = IF(:enviado, NOW(), NULL) WHERE id = :id",
            ["estado" => $enviado ? EstadoCorreo::ENVIADO : EstadoCorreo::FALLIDO, "enviado" => (int) $enviado, "id" => $id]
        );
    }

    private static function condicionPorEnviar(): string {
        return "(estado IN (:pendiente, :fallido_previo)
                 OR (estado = :abandonado AND reclamado_en < NOW() - INTERVAL " . self::MINUTOS_RECLAMO . " MINUTE))";
    }

    /** @return array<string, string> */
    private function parametrosPorEnviar(): array {
        return [
            "pendiente" => EstadoCorreo::PENDIENTE,
            "fallido_previo" => EstadoCorreo::FALLIDO,
            "abandonado" => EstadoCorreo::ENVIANDO,
        ];
    }
}
