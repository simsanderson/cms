<?php

namespace App\Mail;

use App\Support\SiteUrl;
use Illuminate\Mail\Mailable;
use Illuminate\Mail\Mailables\Content;
use Illuminate\Mail\Mailables\Envelope;

/** Every email of our own looks like this, and like the password reset. */
class SiteNotice extends Mailable
{
    public function __construct(public string $heading, public string $body, public ?string $url = null, public ?string $stop = null)
    {
        $this->url = SiteUrl::own($url);
        $this->stop = $stop === null ? null : SiteUrl::own($stop);
    }

    public function envelope(): Envelope
    {
        return new Envelope(subject: $this->heading);
    }

    public function content(): Content
    {
        return new Content(markdown: 'mail.notice', text: 'mail.notice-text');
    }
}
