<?php

namespace App\Controller;

use App\Dto\QuoteRequest;
use App\Dto\QuoteResponse;
use App\Service\MarketData;
use App\Service\QuoteNotifier;
use App\Service\QuoteRequestValidator;
use Symfony\Bundle\FrameworkBundle\Controller\AbstractController;
use Symfony\Component\HttpFoundation\JsonResponse;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\RateLimiter\RateLimiterFactory;
use Symfony\Component\Routing\Attribute\Route;

final class DefaultController extends AbstractController
{
    #[Route('/', name: 'home', methods: ['GET'])]
    public function index(MarketData $marketData): Response
    {
        return $this->render('default/index.html.twig', ['demo' => $marketData->isDemo()]);
    }

    #[Route('/api/quotes', name: 'quotes', methods: ['POST'])]
    public function quotes(
        Request $request,
        MarketData $marketData,
        QuoteRequestValidator $validator,
        QuoteNotifier $notifier,
        RateLimiterFactory $quotesLimiter,
    ): JsonResponse {
        if (!$quotesLimiter->create($request->getClientIp() ?? 'unknown')->consume()->isAccepted()) {
            return $this->json(['error' => 'Too many requests. Please try again later.'], Response::HTTP_TOO_MANY_REQUESTS);
        }
        if (!$this->isCsrfTokenValid('quotes', (string) $request->headers->get('X-CSRF-Token'))) {
            return $this->json(['error' => 'Invalid session token. Reload the page.'], Response::HTTP_FORBIDDEN);
        }
        try {
            $input = QuoteRequest::fromArray($request->toArray());
        } catch (\JsonException|\Symfony\Component\HttpFoundation\Exception\JsonException) {
            return $this->json(['error' => 'Invalid JSON body.'], Response::HTTP_BAD_REQUEST);
        }

        $errors = $validator->validate($input, $marketData->isDemo());
        if ($errors !== []) {
            return $this->json(['errors' => $errors], Response::HTTP_UNPROCESSABLE_ENTITY);
        }

        try {
            $quotes = $marketData->history($input->symbol, $input->startDate, $input->endDate);
        } catch (\RuntimeException $e) {
            return $this->json(['error' => $e->getMessage()], Response::HTTP_SERVICE_UNAVAILABLE);
        }

        if (!$marketData->isDemo() && $quotes !== []) {
            try {
                $notifier->send($input);
            } catch (\Throwable) {
                return $this->json(['error' => 'Prices were retrieved, but the email could not be sent.'], Response::HTTP_SERVICE_UNAVAILABLE);
            }
        }

        return $this->json(new QuoteResponse($quotes, $marketData->isDemo() ? MarketData::MODE_DEMO : MarketData::MODE_LIVE));
    }
}
