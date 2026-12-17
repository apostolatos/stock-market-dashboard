<?php

namespace App\Service;

use App\Dto\QuoteRequest;
use Symfony\Component\DependencyInjection\Attribute\Autowire;
use Symfony\Component\Mailer\MailerInterface;
use Symfony\Component\Mime\Email;

final readonly class QuoteNotifier
{
    public function __construct(
        private MailerInterface $mailer,
        #[Autowire('%env(MAIL_FROM)%')] private string $mailFrom,
    ) {
    }

    public function send(QuoteRequest $request): void
    {
        $this->mailer->send((new Email())
            ->from($this->mailFrom)
            ->to($request->email)
            ->subject('Stock prices for '.$request->symbol)
            ->text(sprintf('%s: %s to %s', $request->symbol, $request->startDate, $request->endDate)));
    }
}
