<?php

declare(strict_types=1);

namespace Tests\Unit;

use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;
use Symfony\Component\Mailer\Envelope;
use Symfony\Component\Mailer\Event\MessageEvent;
use Symfony\Component\Mime\Address;
use Symfony\Component\Mime\Email;
use Tests\Support\SmtpEnvelopeRecipientGuard;

final class SmtpEnvelopeRecipientGuardTest extends TestCase
{
    public function test_approved_envelope_is_allowed(): void
    {
        $email = (new Email)->to('muhammadirzaldi@gmail.com');
        $event = new MessageEvent($email, Envelope::create($email), 'test');

        (new SmtpEnvelopeRecipientGuard)($event);

        self::assertFalse($event->isRejected());
    }

    #[DataProvider('unapprovedHeaders')]
    public function test_disallowed_header_recipient_is_blocked(string $header): void
    {
        $email = (new Email)->to('muhammadirzaldi@gmail.com');
        $email->$header('outside@example.org');
        $this->expectException(\RuntimeException::class);
        (new SmtpEnvelopeRecipientGuard)(new MessageEvent($email, Envelope::create($email), 'test'));
    }

    public static function unapprovedHeaders(): array
    {
        return [['addTo'], ['addCc'], ['addBcc']];
    }

    public function test_explicit_envelope_overrides_safe_headers_and_is_blocked(): void
    {
        $email = (new Email)->to('muhammadirzaldi@gmail.com');
        $envelope = new Envelope(new Address('sender@example.org'), [new Address('outside@example.org')]);
        $this->expectException(\RuntimeException::class);
        (new SmtpEnvelopeRecipientGuard)(new MessageEvent($email, $envelope, 'test'));
    }

    public function test_approved_explicit_envelope_is_allowed_even_with_other_headers(): void
    {
        $email = (new Email)->to('outside@example.org');
        $envelope = new Envelope(new Address('sender@example.org'), [new Address('muhammadirzaldi@gmail.com', 'Approved')]);
        $event = new MessageEvent($email, $envelope, 'test');
        (new SmtpEnvelopeRecipientGuard)($event);
        self::assertFalse($event->isRejected());
    }

    public function test_empty_delayed_envelope_is_blocked(): void
    {
        $email = new Email;
        $this->expectException(\RuntimeException::class);
        (new SmtpEnvelopeRecipientGuard)(new MessageEvent($email, Envelope::create($email), 'test'));
    }

    public function test_similar_address_is_blocked(): void
    {
        $email = (new Email)->to('muhammadirzaldi+test@gmail.com');
        $this->expectException(\RuntimeException::class);
        (new SmtpEnvelopeRecipientGuard)(new MessageEvent($email, Envelope::create($email), 'test'));
    }

    public function test_delayed_envelope_is_checked_at_invocation_not_creation(): void
    {
        $email = (new Email)->to('muhammadirzaldi@gmail.com');
        $envelope = Envelope::create($email);
        $email->addBcc('outside@example.org');
        $this->expectException(\RuntimeException::class);
        (new SmtpEnvelopeRecipientGuard)(new MessageEvent($email, $envelope, 'test'));
    }
}
