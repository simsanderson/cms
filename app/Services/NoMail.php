<?php

namespace App\Services;

use Symfony\Component\Mailer\Exception\TransportException;
use Symfony\Component\Mailer\SentMessage;
use Symfony\Component\Mailer\Transport\AbstractTransport;

/** Stands where a mail server would be on a site that has none. */
class NoMail extends AbstractTransport
{
    protected function doSend(SentMessage $message): void
    {
        throw new TransportException(__('Email is not set up yet'));
    }

    public function __toString(): string
    {
        return 'none://';
    }
}
