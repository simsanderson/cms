<?php

namespace App\Support;

use App\Models\User;
use Illuminate\Support\Collection;
use Illuminate\Support\Str;

/** Accounts that are likely the same person again: same name, mailbox or telephone number. */
class Duplicates
{
    /** @var array<string, array<int, object>>|null who has each mark */
    private ?array $marks = null;

    /** @var array<int, string>|null the sign-up questions that ask for a telephone number */
    private ?array $phones = null;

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

    /** @return array<int, string> */
    private function marksOf(User $user): array
    {
        // The same words in any order, without accents or punctuation.
        // A word with no plain-letter spelling, as in Chinese or Korean, is kept as written.
        $words = array_map(fn (string $word) => trim(Str::ascii($word)) ?: $word,
            preg_split('/[^\p{L}\p{M}\p{N}]+/u', mb_strtolower($user->name), -1, PREG_SPLIT_NO_EMPTY));
        sort($words);
        $marks = count($words) > 1 ? ['name:'.implode(' ', $words)] : [];

        [$box, $domain] = explode('@', Str::lower($user->email), 2) + [1 => ''];
        $box = Str::before($box, '+');

        // Gmail reads these as one mailbox.
        if (in_array($domain, ['gmail.com', 'googlemail.com'], true)) {
            [$box, $domain] = [str_replace('.', '', $box), 'gmail.com'];
        }

        $marks[] = "mail:{$box}@{$domain}";

        $this->phones ??= collect(Registration::questions())->where('type', 'tel')->pluck('key')->all();

        foreach ((array) $user->answers as $answer) {
            $digits = preg_replace('/\D/', '', (string) ($answer['value'] ?? ''));

            if (in_array($answer['key'] ?? null, $this->phones, true) && strlen($digits) >= 7) {
                $marks[] = 'phone:'.substr($digits, -10);
            }
        }

        return $marks;
    }
}
