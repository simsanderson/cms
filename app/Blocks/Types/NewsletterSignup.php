<?php

namespace App\Blocks\Types;

use App\Blocks\Block;
use App\Services\Newsletter\Services;

class NewsletterSignup extends Block
{
    public function key(): string
    {
        return 'newsletter';
    }

    public function label(): string
    {
        return __('Newsletter sign-up');
    }

    public function group(): string
    {
        return __('From your site');
    }

    public function isEmpty(array $props): bool
    {
        return false;
    }

    public function data(array $props): array
    {
        return ['ready' => Services::ready()];
    }
}
