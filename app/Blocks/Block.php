<?php

namespace App\Blocks;

/**
 * One kind of block: what it is called, what can be filled in, and which view draws it
 * (resources/views/blocks/{key}). The editors, the public page, translation and later AI
 * all work from this. See docs/PAGEBUILDER.md.
 */
abstract class Block
{
    /** The name kept in a page's blocks. Never change one that has been used. */
    abstract public function key(): string;

    abstract public function label(): string;

    abstract public function group(): string;

    /** @return list<array<string, mixed>> */
    public function fields(): array
    {
        return [];
    }

    /** @return list<string> places inside this block that hold more blocks */
    public function slots(): array
    {
        return [];
    }

    /** Whether there is anything to show yet. */
    public function isEmpty(array $props): bool
    {
        foreach ($this->fields() as $field) {
            if (! in_array($field['type'], ['select', 'number', 'toggle'], true) && filled($props[$field['name']] ?? null)) {
                return false;
            }
        }

        return $this->fields() !== [] && $this->slots() === [];
    }

    /** The kinds of template it is offered in; none means it is offered everywhere. @return list<string> */
    public function where(): array
    {
        return [];
    }

    /** Whether it is put on the page as it is, with no box around it. */
    public function bare(array $props): bool
    {
        return false;
    }

    /** More for the view than what was typed. @return array<string, mixed> */
    public function data(array $props): array
    {
        return [];
    }

    protected function field(string $name, string $type, string $label, array $more = []): array
    {
        return compact('name', 'type', 'label') + $more;
    }

    /** A list of like things, each with its own few fields. */
    protected function items(string $label, array $fields, string $name = 'items'): array
    {
        return $this->field($name, 'items', $label, compact('fields'));
    }

    protected function choice(string $name, string $label, array $options): array
    {
        return $this->field($name, 'select', $label, ['options' => $options, 'default' => (string) array_key_first($options)]);
    }
}
