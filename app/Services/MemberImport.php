<?php

namespace App\Services;

use App\Enums\Role;
use App\Models\Order;
use App\Models\User;
use App\Support\Registration;
use Carbon\CarbonImmutable;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;

/**
 * Brings the accounts of an old WordPress shop, with the number each already has. Old passwords
 * cannot be read, so each person sets a new one. Staff are not brought: make their accounts by
 * hand. Nobody is sent anything.
 */
class MemberImport
{
    /** Where each answer comes from, and how the site's question for it is known. */
    private const ANSWERS = [
        'company' => '~church|chapter|organi[sz]ation|company|ministry~i',
        'country' => '~country~i',
        'state' => '~state|province~i',
        'city' => '~city|town~i',
        'phone' => '~phone~i',
    ];

    public function __construct(private WordPressImport $old) {}

    /** @return array{added: int, had: int} */
    public function members(?string $numberField): array
    {
        $added = $had = 0;
        $last = [];

        foreach ($this->old->all('wc/v3/customers?role=all') as $one) {
            $meta = array_column($one['meta_data'] ?? [], 'value', 'key');
            $number = $numberField && is_string($meta[$numberField] ?? null) ? mb_strtoupper(trim($meta[$numberField])) : '';
            $number = mb_strlen($number) <= 60 ? $number : '';

            // Where the count of each part has got to, so the next one follows on. Staff's count too.
            if (preg_match('~^(.*?)(\d{1,9})[A-Z]?$~u', $number, $parts)) {
                $scope = mb_substr(mb_strtolower($parts[1]).'#', 0, 190);
                $last[$scope] = max($last[$scope] ?? 0, (int) $parts[2]);
            }

            $email = mb_strtolower(trim($one['email'] ?? ''));

            if (in_array($one['role'] ?? '', ['administrator', 'editor', 'shop_manager'], true)) {
                if ($number !== '') {
                    DB::table('used_numbers')->insertOrIgnore(['number' => mb_strtolower($number)]);
                }

                continue;
            }

            if ($email === '' || User::where('email', $email)->exists()) {
                $had += $email === '' ? 0 : 1;

                continue;
            }

            if ($number !== '' && User::numberUsed($number)) {
                $this->old->left[] = __('Number :number is held twice; the second account was brought without it.', compact('number'));
                $number = '';
            }

            $this->member($one, $email, $number, ($meta['account_status'] ?? '') === 'pending');
            $added++;
        }

        foreach ($last as $scope => $count) {
            DB::table('member_counters')->insertOrIgnore(['scope' => $scope, 'last' => 0]);
            DB::table('member_counters')->where('scope', $scope)->where('last', '<', $count)->update(['last' => $count]);
        }

        return compact('added', 'had');
    }

    private function member(array $one, string $email, string $number, bool $waiting): void
    {
        $billing = $one['billing'] ?? [];
        $made = CarbonImmutable::parse($one['date_created_gmt'] ?? 'now', 'UTC');
        $name = trim(($one['first_name'] ?? '').' '.($one['last_name'] ?? '')) ?: ($billing['company'] ?? '') ?: ($one['username'] ?? $email);

        $user = new User;
        $user->timestamps = false;
        $user->forceFill([
            'name' => Str::limit($this->old->words($name), 250, ''), 'email' => $email, 'password' => Str::random(40),
            'role' => Role::Member, 'number' => $number ?: null, 'pending' => $waiting ? 'approval' : null,
            'answers' => $this->answers($billing) ?: null,
            'email_verified_at' => $made, 'created_at' => $made, 'updated_at' => $made,
        ])->save();

        Order::whereNull('user_id')->whereRaw('lower(email) = ?', [$email])->update(['user_id' => $user->id]);
    }

    private function label(string $field): string
    {
        return match ($field) {
            'company' => __('Organisation'),
            'country' => __('Country'),
            'state' => __('State'),
            'city' => __('Town or city'),
            default => __('Telephone'),
        };
    }

    /** @return array<int, array{key: string, label: string, value: string}> */
    private function answers(array $billing): array
    {
        $answers = [];
        $questions = collect(Registration::questions());

        foreach (self::ANSWERS as $field => $known) {
            $value = $this->old->words((string) ($billing[$field] ?? ''));

            if ($value === '') {
                continue;
            }

            $question = $questions->first(fn (array $one) => preg_match($known, $one['label']) === 1);
            // A choice written as "Texas (TX)" is the answer for TX.
            $choice = collect($question['options'] ?? [])->first(fn (string $option) => str_ends_with(mb_strtoupper($option), '('.mb_strtoupper($value).')'));

            $answers[] = ['key' => $question['key'] ?? $field, 'label' => $question['label'] ?? $this->label($field), 'value' => $choice ?? Str::limit($value, 500, '')];
        }

        return $answers;
    }
}
