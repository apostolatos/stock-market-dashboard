<?php

namespace App\Dto;

final readonly class QuoteRequest
{
    public function __construct(
        public string $symbol,
        public string $startDate,
        public string $endDate,
        public string $email,
    ) {
    }

    /** @param array<string, mixed> $data */
    public static function fromArray(array $data): self
    {
        return new self(
            is_string($data['symbol'] ?? null) ? strtoupper(trim($data['symbol'])) : '',
            is_string($data['startDate'] ?? null) ? $data['startDate'] : '',
            is_string($data['endDate'] ?? null) ? $data['endDate'] : '',
            is_string($data['email'] ?? null) ? trim($data['email']) : '',
        );
    }
}
