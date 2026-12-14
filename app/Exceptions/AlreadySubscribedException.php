<?php

namespace App\Exceptions;

use RuntimeException;

/** Stripe ya tiene una suscripción viva del cliente (aunque la BD local todavía no la refleje). */
class AlreadySubscribedException extends RuntimeException {}
