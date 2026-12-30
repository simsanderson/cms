<?php

namespace App\Blocks\Types;

use App\Blocks\Block;

/** The sign-up form itself on any page, under the words that lead up to it. */
class SignupForm extends Block
{
    public function key(): string
    {
        return 'signup-form';
    }

    public function label(): string
    {
        return __('Sign-up form');
    }

    public function group(): string
    {
        return __('From your site');
    }

    public function isEmpty(array $props): bool
    {
        return false;
    }
}
