<?php

namespace App\Support;

/** The only addresses this site answers to: its own, with or without www. */
class SiteHosts
{
    /** @return array<int, string> patterns; none means any, for a site not set up yet */
    public static function patterns(): array
    {
        $host = parse_url((string) config('app.url'), PHP_URL_HOST);

        if (! $host || $host === 'localhost' || getenv('CMS_NEEDS_SETUP') || ! empty($_SERVER['CMS_NEEDS_SETUP'])) {
            return [];
        }

        return ['^(www\.)?'.preg_quote((string) preg_replace('/^www\./i', '', $host)).'$'];
    }
}
