<?php

namespace App\Services\Registrars;

use RuntimeException;

// Only safe, user-facing messages. Never include request or response bodies.
final class RegistrarApiException extends RuntimeException {}
