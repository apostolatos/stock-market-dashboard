<?php

namespace App\Tests\Dto;

use App\Dto\QuoteRequest;
use PHPUnit\Framework\TestCase;

final class QuoteRequestTest extends TestCase
{
    public function testNormalizesInputAndHandlesUnexpectedTypes(): void
    {
        $request = QuoteRequest::fromArray([
            'symbol' => ' aapl ',
            'startDate' => ['not a date'],
            'endDate' => '2025-01-03',
            'email' => ' person@example.com ',
        ]);

        self::assertSame('AAPL', $request->symbol);
        self::assertSame('', $request->startDate);
        self::assertSame('2025-01-03', $request->endDate);
        self::assertSame('person@example.com', $request->email);
    }
}
