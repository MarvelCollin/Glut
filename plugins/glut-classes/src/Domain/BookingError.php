<?php

namespace Glut\Classes\Domain;

use RuntimeException;

final class BookingError extends RuntimeException
{
    public function __construct(public readonly string $reason, string $message, public readonly int $status = 409)
    {
        parent::__construct($message);
    }
}
