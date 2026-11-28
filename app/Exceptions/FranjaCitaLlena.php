<?php

namespace App\Exceptions;

use RuntimeException;

/** La franja elegida se llenó mientras el usuario elegía (AgendaCitas::reservar). Se muestra junto al selector. */
class FranjaCitaLlena extends RuntimeException {}
