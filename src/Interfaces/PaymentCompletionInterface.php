<?php

declare(strict_types=1);

namespace Kalimero\Casys\Interfaces;

interface PaymentCompletionInterface
{
    /**
     * Complete a preauthorization (two step payment, Appendix D).
     *
     * @param int $cPayPaymentRef Reference number of the preauthorization in cPay.
     * @param int $amount Amount of the completion multiplied by 100, at most the preauthorized amount.
     * @return array{success: bool, reason_of_decline?: int, error_description?: string}
     */
    public function complete(int $cPayPaymentRef, int $amount, ?string $merchantID = null, ?string $password = null): array;
}
