<?php

declare(strict_types=1);

namespace Kalimero\Casys\Events;

final class PaymentSucceeded
{
    /**
     * @param array<array-key, mixed> $payload The parameters cPay sent to the callback URL.
     * @param bool $verified Whether the ReturnCheckSum is valid.
     */
    public function __construct(
        public readonly array $payload,
        public readonly bool $verified,
    ) {}
}
