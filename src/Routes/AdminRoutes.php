<?php

use App\Admin\Controller\AdminAuditoriaController;
use App\Admin\Controller\AdminConfiguracionController;
use App\Admin\Controller\AdminCorreosController;
use App\Admin\Controller\AdminMetricasController;
use App\Admin\Controller\AdminReservasController;
use App\Admin\Controller\AdminUsuariosController;
use App\Admin\Repository\AdminUsuariosRepository;
use App\Admin\Repository\AuditoriaConsultaRepository;
use App\Admin\Repository\CorreosRepository;
use App\Admin\Repository\MetricasRepository;
use App\Admin\Service\AdminUsuariosService;
use App\Admin\Service\AuditoriaConsultaService;
use App\Admin\Service\BajaUsuarioService;
use App\Admin\Service\ConfiguracionService;
use App\Admin\Service\CorreosService;
use App\Admin\Service\MetricasService;
use App\Auditoria\Repository\AuditoriaRepository;
use App\Auditoria\Service\AuditoriaService;
use App\Auth\Model\Roles;
use App\Auth\Repository\AccessAttemptRepository;
use App\Auth\Repository\AuthRepository;
use App\Auth\Service\RateLimiter;
use App\Consultorio\Repository\ConsultorioRepository;
use App\Profesionales\Repository\ProfesionalesRepository;
use App\Reservas\Repository\ReservasRepository;
use App\Reservas\Service\ReservasService;
use App\Shared\Configuracion\Cifrador;
use App\Shared\Configuracion\ConfiguracionRepository;
use App\Shared\Mail\PhpMailerMailer;
use App\Shared\Mail\ProveedorSmtp;
use App\Soporte\ContactoSoporte;

$adminUsuariosRepository = new AdminUsuariosRepository();
$reservasRepository = new ReservasRepository();
$correosRepository = new CorreosRepository();
$authRepository = new AuthRepository();
$configuracionRepository = new ConfiguracionRepository();
$auditoriaService = new AuditoriaService(new AuditoriaRepository());
$rateLimiter = new RateLimiter(new AccessAttemptRepository());
$contactoSoporte = new ContactoSoporte($configuracionRepository);
$cifrador = new Cifrador();
$proveedorSmtp = new ProveedorSmtp($configuracionRepository, $cifrador);
$mailer = new PhpMailerMailer($proveedorSmtp);

$correosService = new CorreosService($correosRepository, $adminUsuariosRepository, $mailer, $contactoSoporte, $auditoriaService);

$adminUsuariosController = new AdminUsuariosController(
    new AdminUsuariosService($adminUsuariosRepository, $authRepository, $rateLimiter, $auditoriaService),
    new BajaUsuarioService($adminUsuariosRepository, $reservasRepository, $correosRepository, $correosService, $auditoriaService),
);
$adminReservasController = new AdminReservasController(new ReservasService(
    $reservasRepository,
    new ProfesionalesRepository(),
    new ConsultorioRepository(),
    $auditoriaService,
));
$adminCorreosController = new AdminCorreosController($correosService);
$adminAuditoriaController = new AdminAuditoriaController(new AuditoriaConsultaService(new AuditoriaConsultaRepository()));
$adminMetricasController = new AdminMetricasController(
    new MetricasService(new MetricasRepository(), $reservasRepository, $correosRepository)
);
$adminConfiguracionController = new AdminConfiguracionController(new ConfiguracionService(
    $configuracionRepository,
    $contactoSoporte,
    $proveedorSmtp,
    $cifrador,
    $mailer,
    $authRepository,
    $rateLimiter,
    $auditoriaService,
));

// Para quien no es admin, nada bajo /api/admin existe.
$router->ocultar("/api/admin", [Roles::ADMIN]);

$router->get("/api/admin/metricas", [$adminMetricasController, "resumen"], [Roles::ADMIN]);

$router->get("/api/admin/usuarios", [$adminUsuariosController, "listar"], [Roles::ADMIN]);
$router->post("/api/admin/usuarios", [$adminUsuariosController, "crear"], [Roles::ADMIN]);
$router->get("/api/admin/usuarios/:id", [$adminUsuariosController, "obtener"], [Roles::ADMIN]);
$router->post("/api/admin/usuarios/:id/baja", [$adminUsuariosController, "darDeBaja"], [Roles::ADMIN]);
$router->post("/api/admin/usuarios/:id/reactivar", [$adminUsuariosController, "reactivar"], [Roles::ADMIN]);
$router->post("/api/admin/usuarios/:id/password-temporal", [$adminUsuariosController, "restablecerPassword"], [Roles::ADMIN]);
$router->post("/api/admin/usuarios/:id/correos", [$adminCorreosController, "enviar"], [Roles::ADMIN]);

$router->get("/api/admin/correos", [$adminCorreosController, "listar"], [Roles::ADMIN]);
$router->post("/api/admin/correos/pendientes", [$adminCorreosController, "enviarPendientes"], [Roles::ADMIN]);

$router->get("/api/admin/reservas", [$adminReservasController, "listar"], [Roles::ADMIN]);
$router->get("/api/admin/auditoria", [$adminAuditoriaController, "listar"], [Roles::ADMIN]);

$router->get("/api/admin/configuracion/contacto", [$adminConfiguracionController, "obtenerContacto"], [Roles::ADMIN]);
$router->put("/api/admin/configuracion/contacto", [$adminConfiguracionController, "guardarContacto"], [Roles::ADMIN]);
$router->get("/api/admin/configuracion/smtp", [$adminConfiguracionController, "obtenerSmtp"], [Roles::ADMIN]);
$router->put("/api/admin/configuracion/smtp", [$adminConfiguracionController, "guardarSmtp"], [Roles::ADMIN]);
