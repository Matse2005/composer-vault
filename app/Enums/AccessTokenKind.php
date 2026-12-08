<?php

namespace App\Enums;

enum AccessTokenKind: string
{
    /** A token for a server that runs composer install. Made by an admin, it can be limited to IP addresses. */
    case Server = 'server';

    /** A personal token of a developer for their own machine. It never works from a production address. */
    case Local = 'local';

    /**
     * Get the name of the kind as shown in the interface.
     */
    public function label(): string
    {
        return match ($this) {
            self::Server => __('Server'),
            self::Local => __('Local'),
        };
    }
}
