<?php

namespace App\Exceptions\Vault;

use RuntimeException;

class LocalAccessException extends RuntimeException
{
    public static function unavailable(): self
    {
        return new self(__('This project does not allow local access.'));
    }

    public static function notYours(): self
    {
        return new self(__('A local token can only be changed by its owner.'));
    }
}
