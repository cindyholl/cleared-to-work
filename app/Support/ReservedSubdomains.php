<?php

namespace App\Support;

class ReservedSubdomains
{
    /**
     * @return list<string>
     */
    public static function all(): array
    {
        return [
            'www',
            'admin',
            'api',
            'mail',
            'app',
            'login',
            'dashboard',
            'companies',
            'settings',
            'enquiries',
            'signup',
            'privacy',
            'terms',
        ];
    }

    public static function contains(string $subdomain): bool
    {
        return in_array(strtolower($subdomain), self::all(), true);
    }
}
