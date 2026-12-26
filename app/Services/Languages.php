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

    /** @return array<string, string> code => name, English first */
    public static function all(): array
    {
        try {
            $added = Setting::group('languages')['codes'] ?? [];
        } catch (Throwable) {
            $added = []; // not set up yet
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

        Setting::saveGroup('languages', ['codes' => array_values(array_unique([...array_keys(self::others()), $code]))]);
    }

    /** Its translations are kept, so adding it again brings them back. */
    public static function remove(string $code): void
    {
        Setting::saveGroup('languages', ['codes' => array_values(array_diff(array_keys(self::others()), [$code]))]);
    }

    public static function direction(): string
    {
        return in_array(app()->getLocale(), ['ar', 'he', 'fa'], true) ? 'rtl' : 'ltr';
    }
}
