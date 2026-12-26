<?php
namespace App\Admin\Exceptions;

use App\Shared\Exceptions\ConflictException;

/** Lo que un admin no puede hacerse a si mismo desde el panel. */
class OperacionPropiaException extends ConflictException {}
