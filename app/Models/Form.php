<?php

namespace App\Models;

use App\Support\Questions;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Support\Facades\DB;

class Form extends Model
{
    public const TYPES = ['text', 'email', 'tel', 'textarea', 'select', 'checkbox', 'file', 'number', 'heading'];

    protected $fillable = ['name', 'slug', 'fields', 'button', 'thanks', 'notify', 'open', 'automations', 'payment', 'members', 'drafts'];

    protected $casts = ['fields' => 'array', 'notify' => 'array', 'open' => 'boolean', 'members' => 'boolean', 'drafts' => 'boolean', 'automations' => 'array', 'payment' => 'array'];

    protected static function booted(): void
    {
        // The database takes the entries with the form without saying so; their files go first.
        static::deleting(fn (Form $form) => $form->entries()->each(fn (FormEntry $entry) => $entry->delete()));
    }

    public function entries(): HasMany
    {
        return $this->hasMany(FormEntry::class);
    }

    /** What this person had filled in when they last saved it. @return array<string, string> */
    public function draftOf(?User $user): array
    {
        if (! $user || ! $this->drafts) {
            return [];
        }

        $kept = DB::table('form_drafts')->where('form_id', $this->id)->where('user_id', $user->id)->value('answers');

        return $kept ? (json_decode($kept, true) ?: []) : [];
    }

    /** Keeps what has been typed so far. Attached files are not kept. */
    public function keepDraft(User $user, array $sent): void
    {
        $asked = collect(Questions::asked($this->fields))->reject(fn (array $field) => $field['type'] === 'file')->pluck('key');
        $answers = collect($sent)->only($asked)->filter(fn ($value) => is_string($value) && $value !== '')->map(fn (string $value) => mb_substr($value, 0, 5000));

        DB::table('form_drafts')->updateOrInsert(['form_id' => $this->id, 'user_id' => $user->id], ['answers' => $answers->toJson(), 'updated_at' => now()]);
    }

    public function forgetDraft(?User $user): void
    {
        if ($user) {
            DB::table('form_drafts')->where('form_id', $this->id)->where('user_id', $user->id)->delete();
        }
    }

    /** What the numbers asked for come to, at the price of each. */
    public function total(array $sent): float
    {
        return array_sum(array_map(fn (array $field) => ($field['price'] ?? 0) * (int) ($sent[$field['key']] ?? 0), $this->fields));
    }

    /** Puts each form where its code, [form:address], stands on a line of its own. */
    public static function place(string $html): string
    {
        return preg_replace_callback('~<p>\s*\[form:([a-z0-9-]+)\]\s*</p>~', function (array $found) {
            $form = static::where('slug', $found[1])->where('open', true)->first();

            return $form ? view('forms.form', ['form' => $form])->render() : '';
        }, $html);
    }
}
