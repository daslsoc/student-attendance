<?php

namespace App\Exceptions;

/**
 * A single sync would have unenrolled a large share of the students, so it was
 * stopped before saving anything. Re-run with `--force` to go ahead.
 */
class MassDeletionGuardException extends RegistrationApiException {}
