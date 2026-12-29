<?php

namespace App\Services\Newsletter;

use App\Models\Newsletter;

/**
 * An email service that holds the readers' list and does the sending. To add another, write one
 * of these and name it in Services::all(). Each throws a RuntimeException with words to show.
 */
interface EmailService
{
    public function name(): string;

    /** Whether the site's key is saved, so signing in can be offered. */
    public function hasKey(): bool;

    public function connected(): bool;

    /** Where the owner signs in to let the site in. */
    public function signInUrl(string $returnTo, string $state): string;

    public function connect(string $code, string $returnTo): void;

    public function disconnect(): void;

    /** @return array<string, string> the lists there, id => name */
    public function lists(): array;

    /** @return list<string> the addresses the account may send from */
    public function senders(): array;

    public function subscribe(string $email, ?string $name, string $list): void;

    /** Makes the email there and sets when it goes. */
    public function deliver(Newsletter $newsletter, string $list, string $from, string $fromName): void;
}
