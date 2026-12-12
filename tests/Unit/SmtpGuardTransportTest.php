<?php

declare(strict_types=1);

namespace Tests\Unit;

use PHPUnit\Framework\TestCase;
use Symfony\Component\EventDispatcher\EventDispatcher;
use Symfony\Component\Mailer\Envelope;
use Symfony\Component\Mailer\SentMessage;
use Symfony\Component\Mailer\Transport\AbstractTransport;
use Symfony\Component\Mime\Address;
use Symfony\Component\Mime\Email;
use Tests\Support\SmtpGuardTransportListener;

final class SmtpGuardTransportTest extends TestCase
{
    public function test_approved_envelope_reaches_in_memory_transport(): void
    {
        $dispatcher = new EventDispatcher;
        SmtpGuardTransportListener::attach($dispatcher);
        $transport = new class($dispatcher) extends AbstractTransport
        {
            public int $sent = 0;

            protected function doSend(SentMessage $message): void
            {
                $this->sent++;
            }

            public function __toString(): string
            {
                return 'memory://';
            }
        };
        $email = (new Email)->from('sender@example.org')->to('muhammadirzaldi@gmail.com')->text('test');

        self::assertNotNull($transport->send($email));
        self::assertSame(1, $transport->sent);
    }

    public function test_unauthorized_explicit_envelope_never_reaches_transport_send(): void
    {
        $dispatcher = new EventDispatcher;
        SmtpGuardTransportListener::attach($dispatcher);
        $transport = new class($dispatcher) extends AbstractTransport
        {
            public int $sent = 0;

            protected function doSend(SentMessage $message): void
            {
                $this->sent++;
            }

            public function __toString(): string
            {
                return 'memory://';
            }
        };
        $email = (new Email)->from('sender@example.org')->to('muhammadirzaldi@gmail.com')->text('test');
        $envelope = new Envelope(new Address('sender@example.org'), [new Address('outside@example.org')]);

        try {
            $transport->send($email, $envelope);
            self::fail('The unauthorized envelope was accepted.');
        } catch (\RuntimeException $exception) {
            self::assertSame('SMTP envelope recipient is not approved.', $exception->getMessage());
        }

        self::assertSame(0, $transport->sent);
    }
}
