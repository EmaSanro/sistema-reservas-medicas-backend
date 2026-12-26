<?php

require_once __DIR__ . '/../vendor/autoload.php';

// Los tests unitarios no leen el .env: fijan la zona horaria de la clinica
// para que las reglas que dependen de "ahora" sean deterministas.
date_default_timezone_set('America/Argentina/Buenos_Aires');
