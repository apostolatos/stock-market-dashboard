<?php

namespace App\Dto;

final readonly class QuoteResponse implements \JsonSerializable
{
    /** @param list<array{date: string, open: float, high: float, low: float, close: float, volume: int}> $quotes */
    public function __construct(
        public array $quotes,
        public string $mode,
    ) {
    }

    /** @return array{quotes: list<array{date: string, open: float, high: float, low: float, close: float, volume: int}>, mode: string} */
    public function jsonSerialize(): array
    {
        return ['quotes' => $this->quotes, 'mode' => $this->mode];
    }
}
