<?php
/**
 * Crea una cuenta de administrador con una contraseña temporal, que se muestra
 * una sola vez. Sirve para el primer admin; los demas se crean desde el panel.
 *
 *   docker compose exec app php bin/crear-admin.php Nombre Apellido email telefono
 */

use App\Admin\Repository\AdminUsuariosRepository;
use App\Admin\Service\AdminUsuariosService;
use App\Admin\Validators\AdminValidator;
use App\Admin\Mapper\AdminMapper;
use App\Auditoria\Repository\AuditoriaRepository;
use App\Auditoria\Service\AuditoriaService;
use App\Auth\Model\Roles;
use App\Auth\Repository\AccessAttemptRepository;
use App\Auth\Repository\AuthRepository;
use App\Auth\Service\RateLimiter;
use App\Shared\Exceptions\AppException;
use App\Shared\Exceptions\ValidationException;
use AppConfig\Env;

if (PHP_SAPI !== 'cli') {
    http_response_code(404);
    exit;
}

require_once __DIR__ . '/../vendor/autoload.php';
mb_internal_encoding('UTF-8');
Env::load();

if ($argc !== 5) {
    fwrite(STDERR, "Uso: php bin/crear-admin.php <nombre> <apellido> <email> <telefono>\n");
    exit(2);
}
[, $nombre, $apellido, $email, $telefono] = $argv;
$input = ["rol" => Roles::ADMIN, "nombre" => $nombre, "apellido" => $apellido, "email" => $email, "telefono" => $telefono];

try {
    AdminValidator::validarAlta($input);

    $service = new AdminUsuariosService(
        new AdminUsuariosRepository(),
        new AuthRepository(),
        new RateLimiter(new AccessAttemptRepository()),
        new AuditoriaService(new AuditoriaRepository()),
    );
    $creado = $service->crear(AdminMapper::toCrearUsuarioRequest($input));
} catch (ValidationException $e) {
    fwrite(STDERR, implode("\n", $e->getErrors()) . "\n");
    exit(1);
} catch (AppException $e) {
    fwrite(STDERR, $e->getSafeMessage() . "\n");
    exit(1);
}

echo "Admin creado (id {$creado['usuario']->id}).\n";
echo "Contraseña temporal: {$creado['password_temporal']}\n";
echo "Se pide cambiarla en el primer ingreso y no se vuelve a mostrar.\n";
