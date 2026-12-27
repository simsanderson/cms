<?php

namespace App\Support;

/** Addresses the server may be told to call: only ones out on the internet. */
class SafeAddress
{
    /** The address a name leads to, or nothing if it leads inside this server or its network. */
    public static function public(string $host): ?string
    {
        $host = trim($host, '[]');
        $addresses = filter_var($host, FILTER_VALIDATE_IP) ? [$host] : (gethostbynamel($host) ?: []);

        foreach ($addresses as $address) {
            if (! self::isPublic($address)) {
                return null;
            }
        }

        return $addresses[0] ?? null;
    }

    public static function isPublic(string $address): bool
    {
        return (bool) filter_var($address, FILTER_VALIDATE_IP, FILTER_FLAG_NO_PRIV_RANGE | FILTER_FLAG_NO_RES_RANGE | FILTER_FLAG_GLOBAL_RANGE);
    }
}
