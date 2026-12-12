<?php

declare(strict_types=1);

namespace Tests\Support;

use Symfony\Component\EventDispatcher\EventDispatcher;
use Symfony\Component\Mailer\Event\MessageEvent;

/** Attach to the dispatcher passed to the transport, not the mailer. */
final class SmtpGuardTransportListener
{
    public static function attach(EventDispatcher $dispatcher): void
    {
        $dispatcher->addListener(MessageEvent::class, new SmtpEnvelopeRecipientGuard, PHP_INT_MIN);
    }
}
