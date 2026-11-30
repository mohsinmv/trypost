<?php

declare(strict_types=1);

namespace App\Enums\SocialAccount;

enum Status: string
{
    case Connected = 'connected';
    case Disconnected = 'disconnected';
    case TokenExpired = 'token_expired';
    /** Added by hand to plan posts for a network that is not connected yet: no token, never published to. */
    case Planned = 'planned';

    public function label(): string
    {
        return match ($this) {
            self::Connected => 'Connected',
            self::Disconnected => 'Disconnected',
            self::TokenExpired => 'Token Expired',
            self::Planned => 'Planned',
        };
    }

    public function color(): string
    {
        return match ($this) {
            self::Connected => 'green',
            self::Disconnected => 'red',
            self::TokenExpired => 'red',
            self::Planned => 'blue',
        };
    }
}
