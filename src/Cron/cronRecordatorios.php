<?php

use App\Auditoria\Repository\AuditoriaRepository;
use App\Auditoria\Service\AuditoriaService;
use App\Helper\GeneradorIcs;
use App\Reservas\Repository\ReservasRepository;
use App\Reservas\Service\MailService;
use App\Reservas\Service\RecordatorioService;
use App\Reservas\Service\WhatsappService;
use App\Shared\Configuracion\Cifrador;
use App\Shared\Configuracion\ConfiguracionRepository;
use App\Shared\Mail\PhpMailerMailer;
use App\Shared\Mail\ProveedorSmtp;
use AppConfig\Env;

require_once __DIR__ . '/../../vendor/autoload.php';

Env::load();

$recordatorioService = new RecordatorioService(
    new ReservasRepository(),
    new MailService(new PhpMailerMailer(new ProveedorSmtp(new ConfiguracionRepository(), new Cifrador()))),
    new WhatsappService(),
    new GeneradorIcs(),
    new AuditoriaService(new AuditoriaRepository()),
);

$recordatorioService->enviarPendientes();
