<?php

use App\Auditoria\Repository\AuditoriaRepository;
use App\Auditoria\Service\AuditoriaService;
use App\Auth\Controller\AuthController;
use App\Auth\Repository\AccessAttemptRepository;
use App\Auth\Repository\AuthRepository;
use App\Auth\Service\AuthService;
use App\Auth\Service\RateLimiter;
use App\Shared\Configuracion\ConfiguracionRepository;
use App\Soporte\ContactoSoporte;

$authRepository = new AuthRepository();
$rateLimiter = new RateLimiter(new AccessAttemptRepository());
$authService = new AuthService(
    $authRepository,
    $rateLimiter,
    new ContactoSoporte(new ConfiguracionRepository()),
    new AuditoriaService(new AuditoriaRepository()),
);
$authController = new AuthController($authService);

$router->post("/api/auth/login", [$authController, "login"]);
$router->get("/api/auth/me", [$authController, "me"], [], true);
$router->patch("/api/auth/password", [$authController, "cambiarPassword"], [], true);