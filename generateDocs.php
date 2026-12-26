<?php
require_once __DIR__ . '/vendor/autoload.php';

/**
 * Genera dos documentos:
 *  - public/openapi.json: la API publica, la que sirve /api/docs.
 *  - docs/openapi-admin.json: los endpoints de /admin. Queda fuera de public/
 *    a proposito (no se sirve por web) y se puede importar en Postman.
 */
function generar(array $carpetas, string $destino): void {
    $openapi = (new \OpenApi\Generator())->generate(
        array_map(static fn(string $carpeta): string => __DIR__ . "/src/{$carpeta}", $carpetas)
    );

    if (!is_dir(dirname(__DIR__ . "/{$destino}"))) {
        mkdir(dirname(__DIR__ . "/{$destino}"), 0775, true);
    }
    file_put_contents(__DIR__ . "/{$destino}", $openapi->toJson());

    echo "Documentacion generada en {$destino}\n";
}

$modulos = ['Auth', 'Consultorio', 'Nota', 'Pacientes', 'Profesionales', 'Reservas'];

generar([
    'Shared',
    ...array_map(static fn(string $m): string => "{$m}/Controller", $modulos),
    ...array_map(static fn(string $m): string => "{$m}/DTOs", $modulos),
], 'public/openapi.json');

generar(['Shared', 'Admin', 'Reservas/DTOs'], 'docs/openapi-admin.json');
