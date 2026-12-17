<?php

namespace App\Controller;

use App\Entity\Symbol;
use App\Service\MarketData;
use Doctrine\ORM\EntityManagerInterface;
use Symfony\Bundle\FrameworkBundle\Controller\AbstractController;
use Symfony\Component\DependencyInjection\Attribute\Autowire;
use Symfony\Component\HttpFoundation\JsonResponse;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\Mailer\MailerInterface;
use Symfony\Component\Mime\Email;
use Symfony\Component\RateLimiter\RateLimiterFactory;
use Symfony\Component\Routing\Attribute\Route;

final class DefaultController extends AbstractController
{
    #[Route('/', name: 'home', methods: ['GET'])]
    public function index(): Response
    {
        return $this->render('default/index.html.twig');
    }

    #[Route('/api/quotes', name: 'quotes', methods: ['POST'])]
    public function quotes(Request $request, EntityManagerInterface $em, MarketData $marketData, MailerInterface $mailer, RateLimiterFactory $quotesLimiter, #[Autowire('%env(MAIL_FROM)%')] string $mailFrom): JsonResponse
    {
        if (!$quotesLimiter->create($request->getClientIp() ?? 'unknown')->consume()->isAccepted()) {
            return $this->json(['error' => 'Too many requests. Please try again later.'], 429);
        }
        if (!$this->isCsrfTokenValid('quotes', (string) $request->headers->get('X-CSRF-Token'))) {
            return $this->json(['error' => 'Invalid session token. Reload the page.'], 403);
        }
        try {
            $data = $request->toArray();
        } catch (\Throwable) {
            return $this->json(['error' => 'Invalid JSON body.'], 400);
        }

        $symbol = is_string($data['symbol'] ?? null) ? strtoupper(trim($data['symbol'])) : '';
        $start = is_string($data['startDate'] ?? null) ? $data['startDate'] : '';
        $end = is_string($data['endDate'] ?? null) ? $data['endDate'] : '';
        $email = is_string($data['email'] ?? null) ? trim($data['email']) : '';
        $errors = [];
        if (!preg_match('/\A[A-Z0-9.\-]{1,20}\z/', $symbol) || !$em->getRepository(Symbol::class)->findOneBy(['symbol' => $symbol])) {
            $errors['symbol'] = 'Enter a symbol from the list.';
        }
        foreach (['startDate' => $start, 'endDate' => $end] as $field => $date) {
            $parsed = \DateTimeImmutable::createFromFormat('!Y-m-d', $date);
            if (!$parsed || $parsed->format('Y-m-d') !== $date) {
                $errors[$field] = 'Enter a valid date.';
            }
        }
        if (!isset($errors['startDate']) && !isset($errors['endDate']) && $start > $end) {
            $errors['endDate'] = 'End date must be on or after the start date.';
        }
        if (!filter_var($email, FILTER_VALIDATE_EMAIL) || strlen($email) > 254) {
            $errors['email'] = 'Enter a valid email address.';
        }
        if ($errors !== []) {
            return $this->json(['errors' => $errors], 422);
        }

        try {
            $quotes = $marketData->history($symbol, $start, $end);
        } catch (\RuntimeException $e) {
            return $this->json(['error' => $e->getMessage()], 503);
        }
        if ($quotes !== []) {
            try {
                $mailer->send((new Email())->from($mailFrom)->to($email)
                    ->subject('Stock prices for '.$symbol)
                    ->text(sprintf('%s: %s to %s', $symbol, $start, $end)));
            } catch (\Throwable) {
                return $this->json(['error' => 'Prices were retrieved, but the email could not be sent.'], 503);
            }
        }

        return $this->json(['quotes' => $quotes]);
    }
}
