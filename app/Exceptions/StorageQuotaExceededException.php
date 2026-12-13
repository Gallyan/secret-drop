<?php

namespace App\Exceptions;

use Exception;

/** The global storage quota is reached: no new secret, text or file, can be stored. */
class StorageQuotaExceededException extends Exception
{
}
