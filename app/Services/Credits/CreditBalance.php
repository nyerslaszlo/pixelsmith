<?php

namespace App\Services\Credits;

readonly class CreditBalance
{
    public function __construct(
        public string $purchased,
        public string $charged,
        public string $reserved,
        public string $available,
    ) {}

    /** @return array{purchased: string, charged: string, reserved: string, available: string} */
    public function toArray(): array
    {
        return [
            'purchased' => $this->purchased,
            'charged' => $this->charged,
            'reserved' => $this->reserved,
            'available' => $this->available,
        ];
    }
}
