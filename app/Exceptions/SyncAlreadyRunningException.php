<?php

namespace App\Exceptions;

/**
 * Another registration sync (cron or the admin button) holds the lock.
 */
class SyncAlreadyRunningException extends RegistrationApiException {}
