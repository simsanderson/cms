<?php

namespace App\Support;

use App\Models\User;
use Illuminate\Support\Facades\DB;

/**
 * Member numbers, in whatever shape the site writes. {number:3} is the count, {year} the year,
 * and {Question} the answer to that sign-up question ({Question:2} its first two characters;
 * an answer such as "Texas (TX)" gives TX). [..] is left out when an answer in it is empty,
 * and [..|Question=A,B] shows only for those answers. The count runs within whatever else
 * comes out, so each state or year counts for itself.
 */
class MemberNumber
{
    private const TOKEN = '/\{([^{}:]+)(?::(\d{1,2}))?\}/';

    private const PART = '/\[([^\[\]|]*)(?:\|([^\]=]+)=([^\]]*))?\]/';

    public static function settings(): array
    {
        return (Registration::settings()['numbers'] ?? []) + ['on' => false, 'pattern' => '{number:4}', 'start' => 1, 'when' => 'approval'];
    }

    /** What is wrong with a pattern, or null. */
    public static function problem(string $pattern, array $questions): ?string
    {
        preg_match_all(self::TOKEN, $pattern, $tokens);
        preg_match_all(self::PART, $pattern, $parts);
        $known = array_map(fn ($question) => self::name($question['label']), $questions);
        $asked = array_merge($tokens[1], array_filter($parts[2]));

        if (count(array_filter($tokens[1], fn ($token) => self::name($token) === 'number')) !== 1) {
            return __('The pattern needs {number} exactly once.');
        }

        // In a part that can be left out, the count could go missing.
        preg_match_all(self::TOKEN, preg_replace(self::PART, '', $pattern), $always);

        if (! in_array('number', array_map(self::name(...), $always[1]), true)) {
            return __('{number} cannot be inside [square brackets].');
        }

        foreach ($asked as $token) {
            if (! in_array(self::name($token), [...$known, 'number', 'year'], true)) {
                return __('No sign-up question is called :name.', ['name' => $token]);
            }
        }

        $left = preg_replace([self::PART, self::TOKEN], ['$1', ''], $pattern);
        $left = preg_replace(self::TOKEN, '', $left);

        return preg_match('/[\[\]{}@|]/', $left) ? __('The pattern has a bracket or sign that does not belong.') : null;
    }

    /** Whether a number cannot be made without the answer to this question. */
    public static function needs(string $pattern, string $label): bool
    {
        preg_match_all(self::TOKEN, preg_replace(self::PART, '', $pattern), $tokens);

        return in_array(self::name($label), array_map(self::name(...), $tokens[1]), true);
    }

    /** The number this person would be given now, or null if it cannot be made yet. Nothing is kept. */
    public static function preview(User $user): ?string
    {
        $settings = self::settings();

        if (! $settings['on']) {
            return null;
        }

        $answers = collect($user->answers)->mapWithKeys(fn (array $answer) => [self::name($answer['label']) => $answer['value']])->all();

        if (($shape = self::render($settings['pattern'], $answers)) === null) {
            return null;
        }

        $scope = mb_substr(mb_strtolower(preg_replace('/\x00\d+\x00/', '#', $shape)), 0, 190);
        $next = max((int) DB::table('member_counters')->where('scope', $scope)->value('last') + 1, (int) $settings['start']);

        do {
            $number = preg_replace_callback('/\x00(\d+)\x00/', fn ($width) => str_pad((string) $next, (int) $width[1], '0', STR_PAD_LEFT), $shape);
        } while (User::whereRaw('lower(number) = ?', [mb_strtolower($number)])->exists() && ++$next);

        return $number;
    }

    /** Gives this person their number, once. Does nothing where the site uses none. */
    public static function issue(User $user): void
    {
        $settings = self::settings();

        if (! $settings['on'] || $user->number) {
            return;
        }

        $answers = [];

        foreach ($user->answers ?? [] as $answer) {
            $answers[self::name($answer['label'])] = $answer['value'];
        }

        // With a mark where the count goes, what comes out names the count.
        if (($shape = self::render($settings['pattern'], $answers)) === null) {
            return;
        }

        $scope = mb_substr(mb_strtolower(preg_replace('/\x00\d+\x00/', '#', $shape)), 0, 190);

        DB::transaction(function () use ($user, $settings, $shape, $scope) {
            DB::table('member_counters')->insertOrIgnore(['scope' => $scope, 'last' => 0]);
            $next = max((int) DB::table('member_counters')->where('scope', $scope)->lockForUpdate()->value('last') + 1, (int) $settings['start']);

            do {
                $number = preg_replace_callback('/\x00(\d+)\x00/', fn ($width) => str_pad((string) $next, (int) $width[1], '0', STR_PAD_LEFT), $shape);
                $taken = User::whereRaw('lower(number) = ?', [mb_strtolower($number)])->exists();
            } while ($taken && ++$next);

            DB::table('member_counters')->where('scope', $scope)->update(['last' => $next]);
            $user->forceFill(['number' => $number])->save();
        });
    }

    /**
     * The questions as sign-up asks them: one the number cannot be made without is required.
     *
     * @return array<int, array<string, mixed>>
     */
    public static function asking(array $questions): array
    {
        $settings = self::settings();

        return array_map(fn (array $question) => $settings['on'] && $question['type'] !== 'checkbox' && self::needs($settings['pattern'], $question['label'])
            ? ['required' => true] + $question : $question, $questions);
    }

    /** The pattern filled in, with the count still to come. Null if it cannot be made. */
    private static function render(string $pattern, array $answers): ?string
    {
        $value = function (string $token) use ($answers): string {
            if (self::name($token) === 'year') {
                return (string) now()->year;
            }

            $given = trim($answers[self::name($token)] ?? '');
            $code = preg_match('/\(([^()]+)\)\s*$/', $given, $found) ? $found[1] : $given;

            return mb_strtoupper(preg_replace('/[\s\[\]{}@|]+/u', '', $code));
        };

        $fill = function (string $text, bool &$empty) use ($value): string {
            return preg_replace_callback(self::TOKEN, function (array $found) use ($value, &$empty) {
                if (self::name($found[1]) === 'number') {
                    return "\x00".($found[2] ?? 1)."\x00";
                }

                $filled = $value($found[1]);
                $empty = $empty || $filled === '';

                return isset($found[2]) ? mb_substr($filled, 0, (int) $found[2]) : $filled;
            }, $text);
        };

        $pattern = preg_replace_callback(self::PART, function (array $found) use ($fill, $value, $answers) {
            if (isset($found[2])) {
                $wanted = array_map(fn ($one) => mb_strtoupper(preg_replace('/\s+/', '', trim($one))), explode(',', $found[3]));
                $whole = mb_strtoupper(preg_replace('/\s+/', '', $answers[self::name($found[2])] ?? ''));

                if (! in_array($value($found[2]), $wanted, true) && ! in_array($whole, $wanted, true)) {
                    return '';
                }
            }

            $empty = false;
            $text = $fill($found[1], $empty);

            return $empty ? '' : $text;
        }, $pattern);

        $missing = false;
        $shape = $fill($pattern, $missing);

        return $missing || ! str_contains($shape, "\x00") ? null : $shape;
    }

    private static function name(string $label): string
    {
        return mb_strtolower(trim($label));
    }
}
