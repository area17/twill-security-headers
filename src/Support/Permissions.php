<?php

namespace A17\TwillSecurityHeaders\Support;

use Illuminate\Support\Facades\Config;

final class Permissions
{
    public static function gated(): bool
    {
        return Config::boolean('twill-security-headers.permissions.gated', true);
    }

    public static function ability(): string
    {
        return Config::string('twill-security-headers.permissions.ability', 'manage-twill-security-headers');
    }
}
