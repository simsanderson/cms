<?php

namespace App\Services;

use App\Models\Setting;
use App\Models\Translation;
use Illuminate\Support\Facades\Http;
use RuntimeException;

/** Translates wording from English through OpenRouter, with the site's own key. */
class MachineTranslator
{
    public const DEFAULT_MODEL = 'anthropic/claude-haiku-5.5';

    public const PER_REQUEST = 40;

    public static function ready(): bool
    {
        return filled(Setting::group('translator')['key'] ?? null);
    }

    /** One string, for a form the person has not saved yet. */
    public function preview(string $english, string $locale): ?string
    {
        return $this->request([$english], $locale)[0] ?? null;
    }

    /**
     * The parts of one page together, so they are worded alike.
     *
     * @param  array<string, string>  $strings  name => text
     * @return array<string, string> without any that came back wrong
     */
    public function several(array $strings, string $locale): array
    {
        $names = array_keys($strings);
        $done = [];

        foreach ($this->request(array_values($strings), $locale) as $number => $text) {
            $done[$names[$number]] = $text;
        }

        return $done;
    }

    /**
     * Translates and saves. A result that lost a :placeholder is thrown away.
     *
     * @param  array<string, string>  $strings  key => English
     * @return int how many were saved
     */
    public function translate(array $strings, string $locale): int
    {
        $saved = 0;

        foreach (array_chunk($strings, self::PER_REQUEST, true) as $batch) {
            $keys = array_keys($batch);

            foreach ($this->request(array_values($batch), $locale) as $number => $text) {
                Translation::put($locale, $keys[$number], $text, $batch[$keys[$number]]);
                $saved++;
            }
        }

        return $saved;
    }

    /**
     * @param  list<string>  $strings  English
     * @return array<int, string> translations by position, leaving out any that came back wrong
     */
    private function request(array $strings, string $locale): array
    {
        $settings = Setting::group('translator');

        if (blank($settings['key'] ?? null)) {
            throw new RuntimeException(__('The AI is not switched on yet. Add your OpenRouter key under Settings, AI.'));
        }

        $response = Http::withToken($settings['key'])->timeout(90)->post('https://openrouter.ai/api/v1/chat/completions', [
            'model' => $settings['model'] ?? self::DEFAULT_MODEL,
            'messages' => [
                ['role' => 'system', 'content' => 'You translate the wording of a website and its admin screens from English into '
                    .(Languages::AVAILABLE[$locale] ?? $locale)." ($locale). You get a JSON object of numbered strings and answer with only a JSON object "
                    .'with the same numbers and the translations. Keep every :placeholder, HTML tag, "|" separator and {0} or [2,*] marker exactly as it is.'],
                ['role' => 'user', 'content' => json_encode((object) $strings, JSON_UNESCAPED_UNICODE)],
            ],
        ]);

        if (! $response->successful()) {
            throw new RuntimeException(__('The translation service refused the request.').' '.$response->json('error.message'));
        }

        $answer = (string) $response->json('choices.0.message.content');
        $start = (int) strpos($answer, '{');
        $answer = json_decode(substr($answer, $start, (int) strrpos($answer, '}') - $start + 1), true);

        if (! is_array($answer)) {
            throw new RuntimeException(__('The translation service sent back something unreadable.'));
        }

        return array_filter(
            array_intersect_key($answer, $strings),
            fn ($text, $number) => is_string($text) && $text !== '' && $this->placeholders($text) === $this->placeholders($strings[$number]),
            ARRAY_FILTER_USE_BOTH,
        );
    }

    /** @return array<string> */
    private function placeholders(string $text): array
    {
        preg_match_all('/:[a-zA-Z_]+/', $text, $found);
        $names = array_map('strtolower', $found[0]);
        sort($names);

        return $names;
    }
}
