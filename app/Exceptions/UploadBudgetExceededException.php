<?php

namespace App\Exceptions;

use Exception;

/** The bytes of the new secret do not fit the per-IP upload budget. */
class UploadBudgetExceededException extends Exception
{
}
