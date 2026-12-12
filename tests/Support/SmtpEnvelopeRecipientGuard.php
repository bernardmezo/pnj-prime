<?php

declare(strict_types=1);

namespace Tests\Support;

use Symfony\Component\Mailer\Event\MessageEvent;
use Symfony\Component\Mime\Address;

/** Test-only listener: attach immediately before the transport sends. */
final class SmtpEnvelopeRecipientGuard
{
    private const APPROVED = 'muhammadirzaldi@gmail.com';

    public function __invoke(MessageEvent $event): void
    {
        $recipients = $event->getEnvelope()->getRecipients();

        if ($recipients === []) {
            throw new \RuntimeException('SMTP envelope has no recipients.');
        }

        foreach ($recipients as $recipient) {
            if (! $recipient instanceof Address || $recipient->getAddress() !== self::APPROVED) {
                throw new \RuntimeException('SMTP envelope recipient is not approved.');
            }
        }
    }
}
