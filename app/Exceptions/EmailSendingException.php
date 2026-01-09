<?php

declare(strict_types=1);

namespace App\Exceptions;

use Exception;

/**
 * EmailSendingException
 *
 * Excepción para errores de envío de correo.
 */
class EmailSendingException extends Exception
{
    protected string $errorCode;

    public function __construct(string $message, string $errorCode, ?\Throwable $previous = null)
    {
        parent::__construct($message, 0, $previous);
        $this->errorCode = $errorCode;
    }

    public function getErrorCode(): string
    {
        return $this->errorCode;
    }
}
