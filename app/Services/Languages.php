<?php

namespace App\Services;

use App\Models\Setting;
use Throwable;

/** English is built in; the site adds the others. */
class Languages
{
    /** Codes match the folder names translation packs usually use. */
    public const AVAILABLE = [
        'en' => 'English', 'es' => 'Español', 'fr' => 'Français', 'de' => 'Deutsch', 'it' => 'Italiano',
        'pt_BR' => 'Português (Brasil)', 'pt_PT' => 'Português (Portugal)', 'nl' => 'Nederlands', 'pl' => 'Polski',
        'ro' => 'Română', 'ru' => 'Русский', 'uk' => 'Українська', 'el' => 'Ελληνικά', 'sv' => 'Svenska',
        'da' => 'Dansk', 'no' => 'Norsk', 'fi' => 'Suomi', 'cs' => 'Čeština', 'hu' => 'Magyar', 'tr' => 'Türkçe',
        'ar' => 'العربية', 'he' => 'עברית', 'fa' => 'فارسی', 'hi' => 'हिन्दी', 'bn' => 'বাংলা', 'th' => 'ไทย',
        'vi' => 'Tiếng Việt', 'id' => 'Indonesia', 'zh_CN' => '简体中文', 'zh_TW' => '繁體中文', 'ja' => '日本語',
        'ko' => '한국어', 'sw' => 'Kiswahili',
    ];

    /** Translated in the box, so a new site has them. */
    public const SHIPPED = ['es'];

    /** @return array<string, string> code => name, English first */
    public static function all(): array
    {
        try {
            $added = Setting::group('languages')['codes'] ?? self::SHIPPED;
        } catch (Throwable) {
            $added = self::SHIPPED; // not set up yet
        }

        return ['en' => 'English'] + array_intersect_key(self::AVAILABLE, array_flip($added));
    }

    /** @return array<string, string> */
    public static function others(): array
    {
        return array_diff_key(self::all(), ['en' => true]);
    }

    public static function add(string $code): void
    {
        abort_unless(isset(self::AVAILABLE[$code]), 422);

        self::save(array_values(array_unique([...array_keys(self::others()), $code])), self::site());
    }

    /** Its translations are kept, so adding it again brings them back. */
    public static function remove(string $code): void
    {
        self::save(array_values(array_diff(array_keys(self::others()), [$code])), self::site() === $code ? 'en' : self::site());
    }

    /** What a visitor reads before picking, and what staff are written to in. */
    public static function site(): string
    {
        try {
            $code = Setting::group('languages')['site'] ?? 'en';
        } catch (Throwable) {
            return 'en';
        }

        return isset(self::all()[$code]) ? $code : 'en';
    }

    public static function useForSite(string $code): void
    {
        abort_unless(isset(self::all()[$code]), 422);

        self::save(array_keys(self::others()), $code);
    }

    /** @param  list<string>  $codes */
    private static function save(array $codes, string $site): void
    {
        Setting::saveGroup('languages', ['codes' => $codes, 'site' => $site]);
    }

    /** Runs something in the site's language, whoever set it off. */
    public static function inSiteLanguage(callable $work): mixed
    {
        return self::in(self::site(), $work);
    }

    public static function in(string $code, callable $work): mixed
    {
        $before = app()->getLocale();
        app()->setLocale($code);

        try {
            return $work();
        } finally {
            app()->setLocale($before);
        }
    }

    public static function direction(): string
    {
        return in_array(app()->getLocale(), ['ar', 'he', 'fa'], true) ? 'rtl' : 'ltr';
    }
}
