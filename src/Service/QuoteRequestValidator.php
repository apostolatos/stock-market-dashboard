<?php

namespace App\Service;

use App\Dto\QuoteRequest;
use App\Repository\SymbolRepository;

final readonly class QuoteRequestValidator
{
    public function __construct(private SymbolRepository $symbols)
    {
    }

    /** @return array<string, string> */
    public function validate(QuoteRequest $request, bool $demo): array
    {
        $errors = [];
        if ($demo) {
            if ($request->symbol !== MarketData::DEMO_SYMBOL) {
                $errors['symbol'] = 'The demo uses the AAPL sample.';
            }
        } elseif (!preg_match('/\A[A-Z0-9.\-]{1,20}\z/', $request->symbol)
            || !$this->symbols->findOneBy(['symbol' => $request->symbol])) {
            $errors['symbol'] = 'Enter a symbol from the list.';
        }

        foreach (['startDate' => $request->startDate, 'endDate' => $request->endDate] as $field => $date) {
            $parsed = \DateTimeImmutable::createFromFormat('!Y-m-d', $date);
            if (!$parsed || $parsed->format('Y-m-d') !== $date) {
                $errors[$field] = 'Enter a valid date.';
            }
        }

        if (!isset($errors['startDate']) && !isset($errors['endDate']) && $request->startDate > $request->endDate) {
            $errors['endDate'] = 'End date must be on or after the start date.';
        }
        if (!$demo && (!filter_var($request->email, FILTER_VALIDATE_EMAIL) || strlen($request->email) > 254)) {
            $errors['email'] = 'Enter a valid email address.';
        }

        return $errors;
    }
}
