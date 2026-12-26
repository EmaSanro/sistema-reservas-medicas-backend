<?php

use App\Auditoria\Repository\AuditoriaRepository;
use App\Auditoria\Service\AuditoriaService;
use App\Auth\Model\Roles;
use App\Auth\Repository\AuthRepository;
use App\Profesionales\Controller\ProfesionalesController;
use App\Profesionales\Repository\ProfesionalesRepository;
use App\Profesionales\Service\ProfesionalesService;

$profesionalesRepository = new ProfesionalesRepository();
$authRepository = new AuthRepository();
$profesionalesService = new ProfesionalesService($profesionalesRepository, $authRepository, new AuditoriaService(new AuditoriaRepository()));
$profesionalesController = new ProfesionalesController($profesionalesService);

$router->get('/api/profesionales', [$profesionalesController, "listar"]);
$router->get('/api/profesionales/:id', [$profesionalesController, "obtenerPorId"]);
$router->patch("/api/profesionales/:id", [$profesionalesController, "actualizarProfesional"], [Roles::PROFESIONAL, Roles::ADMIN]);
