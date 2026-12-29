<?php

declare(strict_types=1);

namespace Extensions\SSO\App\Exceptions;

use RuntimeException;
use Throwable;

/**
 * A refused sign-in. The message is for the log, the user message is shown on the login page.
 */
class SSOLoginException extends RuntimeException
{
    public const string TRY_AGAIN = 'Logging in with Moonly failed. Please try again.';

    public function __construct(
        string $message,
        public readonly string $userMessage = self::TRY_AGAIN,
        ?Throwable $previous = null,
    ) {
        parent::__construct($message, 0, $previous);
    }
}
