<?php

declare(strict_types=1);

namespace App\Exceptions;

/**
 * Google no longer accepts the stored tokens, so the user has to connect the account again.
 */
class GoogleCalendarReconnectRequiredException extends GoogleCalendarException {}
