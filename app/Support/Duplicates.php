<?php

namespace App\Support;

use App\Models\User;
use Illuminate\Support\Collection;
use Illuminate\Support\Str;

/**
 * Accounts that are likely the same person again. Each site chooses what is compared: the name,
 * the mailbox and any sign-up answer, and words in names that say nothing ("Jr", "Pastor").
 */
class Duplicates
{
    /** @var array<string, array<int, object>>|null who has each mark */
    private ?array $marks = null;

    /** @var array{compare: array<int, string>, ignore: array<int, string>, phones: array<int, string>}|null */
    private ?array $chosen = null;

    /** @return array{compare: array<int, string>, ignore: string} as saved, or name, email and telephone numbers */
    public static function settings(): array
    {
        $saved = Registration::settings()['duplicates'] ?? [];

        return [
            'compare' => $saved['compare'] ?? ['name', 'email', ...collect(Registration::questions())->where('type', 'tel')->pluck('key')->all()],
            'ignore' => $saved['ignore'] ?? '',
        ];
    }

    /** @return Collection<int, object> each with id, name and email */
    public function of(User $user): Collection
    {
        // One account at a time, keeping only what a warning shows: there may be many.
        if ($this->marks === null) {
            $marks = [];

            foreach (User::query()->select(['id', 'name', 'email', 'answers'])->lazyById(500) as $other) {
                $kept = (object) ['id' => $other->id, 'name' => $other->name, 'email' => $other->email];

                foreach ($this->marksOf($other) as $mark) {
                    $marks[$mark][] = $kept;
                }
            }

            $this->marks = $marks;
        }

        return collect($this->marksOf($user))->flatMap(fn (string $mark) => $this->marks[$mark] ?? [])
            ->where('id', '!=', $user->id)->unique('id')->values();
    }

    public function line(User $user): ?string
    {
        $found = $this->of($user);

        return $found->isEmpty() ? null : __('Possibly the same person as :who', [
            'who' => $found->take(3)->map(fn (object $other) => "{$other->name} ({$other->email})")->implode(', '),
        ]);
    }

    private static function plain(string $word): string
    {
        return trim(Str::ascii($word)) ?: $word;
    }

    /** @return array<int, string> */
    private static function words(string $text): array
    {
        return array_map(self::plain(...), preg_split('/[^\p{L}\p{M}\p{N}]+/u', mb_strtolower($text), -1, PREG_SPLIT_NO_EMPTY));
    }

    /** @return array<int, string> */
    private function marksOf(User $user): array
    {
        $this->chosen ??= [
            'compare' => self::settings()['compare'],
            'ignore' => self::words(self::settings()['ignore']),
            'phones' => collect(Registration::questions())->where('type', 'tel')->pluck('key')->all(),
        ];
        ['compare' => $compare, 'ignore' => $ignore, 'phones' => $phones] = $this->chosen;
        $marks = [];

        if (in_array('name', $compare, true)) {
            // The same words in any order, without accents or punctuation.
            // A word with no plain-letter spelling, as in Chinese or Korean, is kept as written.
            $words = array_values(array_diff(self::words($user->name), $ignore));
            sort($words);

            if (count($words) > 1) {
                $marks[] = 'name:'.implode(' ', $words);
            }
        }

        if (in_array('email', $compare, true)) {
            [$box, $domain] = explode('@', Str::lower($user->email), 2) + [1 => ''];
            $box = Str::before($box, '+');

            // Gmail reads these as one mailbox.
            if (in_array($domain, ['gmail.com', 'googlemail.com'], true)) {
                [$box, $domain] = [str_replace('.', '', $box), 'gmail.com'];
            }

            $marks[] = "mail:{$box}@{$domain}";
        }

        foreach ((array) $user->answers as $answer) {
            $key = $answer['key'] ?? null;

            if (! in_array($key, $compare, true)) {
                continue;
            }

            $value = (string) ($answer['value'] ?? '');

            if (in_array($key, $phones, true)) {
                $digits = preg_replace('/\D/', '', $value);

                if (strlen($digits) >= 7) {
                    $marks[] = 'phone:'.substr($digits, -10);
                }
            } elseif (($words = self::words($value)) !== []) {
                $marks[] = $key.':'.implode(' ', $words);
            }
        }

        return $marks;
    }
}
