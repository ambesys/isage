<?php

namespace Modules\Shared\Support;

/**
 * Key for per-visitor rate limits. One IPv6 connection owns at least a /64
 * (2^64 addresses), so IPv6 visitors are counted per /64 and IPv4 visitors
 * per address. The key is a keyed hash, so counters never hold an address.
 */
final class ClientNetwork
{
    public static function key(?string $ip): string
    {
        return hash_hmac('sha256', self::network($ip), (string) config('app.key'));
    }

    public static function network(?string $ip): string
    {
        $packed = $ip !== null && filter_var($ip, FILTER_VALIDATE_IP) ? (string) inet_pton($ip) : '';

        if (strlen($packed) !== 16) {
            return (string) $ip;
        }

        // IPv4 written as IPv6 (::ffff:192.0.2.1) is still one IPv4 address.
        if (str_starts_with($packed, str_repeat("\0", 10)."\xff\xff")) {
            return (string) inet_ntop(substr($packed, 12));
        }

        return inet_ntop(substr($packed, 0, 8).str_repeat("\0", 8)).'/64';
    }
}
