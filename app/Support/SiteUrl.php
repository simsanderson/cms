<?php

namespace App\Support;

/**
 * Links that leave the site, in email and notifications, always point at the site's own address,
 * whatever address a request claimed to be for. The site still answers on any address.
 */
class SiteUrl
{
    public static function own(?string $url): ?string
    {
        $site = parse_url((string) config('app.url'));
        $given = parse_url((string) $url);
        $bare = fn (array $parts) => preg_replace('/^www\./', '', strtolower($parts['host'] ?? ''));

        if (! $url || ! isset($site['scheme'], $site['host']) || $site['host'] === 'localhost' || $bare($given) === $bare($site)) {
            return $url;
        }

        return $site['scheme'].'://'.$site['host'].(isset($site['port']) ? ':'.$site['port'] : '')
            .($given['path'] ?? '/').(isset($given['query']) ? '?'.$given['query'] : '');
    }
}
