<?php

namespace App\Exceptions\Vault;

use RuntimeException;

/**
 * A device login that cannot continue. The code is one of the error codes of RFC 8628 that the plugin understands.
 */
class DeviceLoginException extends RuntimeException
{
    public const PENDING = 'authorization_pending';

    public const SLOW_DOWN = 'slow_down';

    public const EXPIRED = 'expired_token';

    public const DENIED = 'access_denied';

    public function __construct(public readonly string $errorCode)
    {
        parent::__construct($errorCode);
    }

    public static function make(string $errorCode): self
    {
        return new self($errorCode);
    }
}
