<?php

declare(strict_types=1);

namespace App\Exceptions;

use RuntimeException;

/**
 * Google Calendar could not be reached or returned an unexpected response.
 * Note: The message must never contain tokens or the content of events.
 */
class GoogleCalendarException extends RuntimeException {}
