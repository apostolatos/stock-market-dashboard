<?php

namespace App\Tests\Service;

use App\Service\MarketData;
use PHPUnit\Framework\TestCase;
use Symfony\Component\HttpClient\MockHttpClient;
use Symfony\Component\HttpClient\Response\MockResponse;

final class MarketDataTest extends TestCase
{
    public function testFiltersAndOrdersQuotes(): void
    {
        $body = json_encode(['Time Series (Daily)' => [
            '2025-01-03' => ['1. open' => '3', '2. high' => '4', '3. low' => '2', '4. close' => '3.5', '5. volume' => '20'],
            '2025-01-02' => ['1. open' => '1', '2. high' => '2', '3. low' => '0.5', '4. close' => '1.5', '5. volume' => '10'],
            '2025-01-01' => ['1. open' => '1', '2. high' => '2', '3. low' => '0.5', '4. close' => '1.5', '5. volume' => '10'],
        ]], JSON_THROW_ON_ERROR);
        $service = new MarketData(new MockHttpClient(new MockResponse($body)), 'test-key');

        $quotes = $service->history('AAPL', '2025-01-02', '2025-01-03');
        self::assertSame(['2025-01-02', '2025-01-03'], array_column($quotes, 'date'));
        self::assertSame(3.5, $quotes[1]['close']);
        self::assertSame(20, $quotes[1]['volume']);
    }

    public function testProviderErrorIsNotReportedAsAnEmptyResult(): void
    {
        $service = new MarketData(new MockHttpClient(new MockResponse('{"Note":"Rate limit"}')), 'test-key');
        $this->expectException(\RuntimeException::class);
        $service->history('AAPL', '2025-01-01', '2025-01-03');
    }

    public function testMissingKeyFailsWithoutCallingProvider(): void
    {
        $service = new MarketData(new MockHttpClient(), '');
        $this->expectExceptionMessage('Market data API key is not configured.');
        $service->history('AAPL', '2025-01-01', '2025-01-03');
    }

    public function testInvalidNumbersAreRejected(): void
    {
        $body = '{"Time Series (Daily)":{"2025-01-02":{"1. open":"invalid","2. high":"2","3. low":"1","4. close":"2","5. volume":"10"}}}';
        $service = new MarketData(new MockHttpClient(new MockResponse($body)), 'test-key');
        $this->expectExceptionMessage('The market data provider returned an invalid quote.');
        $service->history('AAPL', '2025-01-01', '2025-01-03');
    }

    public function testDemoUsesSampleDataWithoutCallingTheProvider(): void
    {
        $client = new MockHttpClient(static function (): never {
            throw new \RuntimeException('The demo must not call the provider.');
        });
        $service = new MarketData($client, '', MarketData::MODE_DEMO);

        self::assertTrue($service->isDemo());
        self::assertSame(['2025-01-03'], array_column($service->history('AAPL', '2025-01-03', '2025-01-03'), 'date'));
        self::assertSame([], $service->history('MSFT', '2025-01-02', '2025-01-06'));
    }

    public function testUnknownModeIsRejected(): void
    {
        $this->expectException(\InvalidArgumentException::class);
        new MarketData(new MockHttpClient(), '', 'unknown');
    }
}
