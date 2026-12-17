<?php

namespace App\Service;

use Symfony\Contracts\HttpClient\HttpClientInterface;

final class MarketData
{
    public function __construct(private HttpClientInterface $client, private string $apiKey) {}

    /** @return list<array{date: string, open: float, high: float, low: float, close: float, volume: int}> */
    public function history(string $symbol, string $start, string $end): array
    {
        if ($this->apiKey === '') {
            throw new \RuntimeException('Market data API key is not configured.');
        }

        try {
            $data = $this->client->request('GET', 'https://www.alphavantage.co/query', [
                'query' => ['function' => 'TIME_SERIES_DAILY', 'symbol' => $symbol, 'outputsize' => 'compact', 'apikey' => $this->apiKey],
                'timeout' => 10,
            ])->toArray();
        } catch (\Throwable $e) {
            throw new \RuntimeException('Market data is temporarily unavailable.', previous: $e);
        }

        if (!isset($data['Time Series (Daily)']) || !is_array($data['Time Series (Daily)'])) {
            throw new \RuntimeException('The market data provider returned an error or its rate limit was reached.');
        }

        $rows = [];
        foreach ($data['Time Series (Daily)'] as $date => $quote) {
            if ($date < $start || $date > $end || !is_array($quote)) {
                continue;
            }
            if (!isset($quote['1. open'], $quote['2. high'], $quote['3. low'], $quote['4. close'], $quote['5. volume'])) {
                throw new \RuntimeException('The market data provider returned an incomplete quote.');
            }
            foreach (['1. open', '2. high', '3. low', '4. close', '5. volume'] as $field) {
                if (!is_numeric($quote[$field])) {
                    throw new \RuntimeException('The market data provider returned an invalid quote.');
                }
            }
            $rows[] = [
                'date' => $date, 'open' => (float) $quote['1. open'], 'high' => (float) $quote['2. high'],
                'low' => (float) $quote['3. low'], 'close' => (float) $quote['4. close'], 'volume' => (int) $quote['5. volume'],
            ];
        }
        usort($rows, static fn (array $a, array $b) => $a['date'] <=> $b['date']);
        return $rows;
    }
}
