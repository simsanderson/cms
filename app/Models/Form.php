<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\HasMany;

class Form extends Model
{
    public const TYPES = ['text', 'email', 'tel', 'textarea', 'select', 'checkbox', 'file', 'number', 'heading'];

    protected $fillable = ['name', 'slug', 'fields', 'button', 'thanks', 'notify', 'open', 'automations', 'payment'];

    protected $casts = ['fields' => 'array', 'notify' => 'array', 'open' => 'boolean', 'automations' => 'array', 'payment' => 'array'];

    protected static function booted(): void
    {
        // The database takes the entries with the form without saying so; their files go first.
        static::deleting(fn (Form $form) => $form->entries()->each(fn (FormEntry $entry) => $entry->delete()));
    }

    public function entries(): HasMany
    {
        return $this->hasMany(FormEntry::class);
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
