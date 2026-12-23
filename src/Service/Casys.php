<?php

declare(strict_types=1);

namespace Kalimero\Casys\Service;

use Illuminate\Support\Str;
use InvalidArgumentException;
use stdClass;

class Casys
{
    /**
     * Generate Casys data for payment processing.
     *
     * @param stdClass $client An object containing client data (name, last_name, country, email).
     * @param float $amount The amount to be paid, in whole currency units.
     * @param string|null $paymentReference Unique reference of the payment at the e-shop, sent as Details2
     *                                      (max 10 characters, 0-9 a-z A-Z). Generated when omitted.
     * @param string|null $description Description of the payment, sent as Details1 (max 32 characters).
     * @return array{checkSum: string, required: array<string, string>, user: array<string, string>, checkSumHeader: string, url: string}
     */
    public function getCasysData(
        stdClass $client,
        float $amount,
        ?string $paymentReference = null,
        ?string $description = null,
    ): array {
        $wholeAmount = (int) round($amount);
        if ($wholeAmount <= 0) {
            throw new InvalidArgumentException('cPay does not allow a payment on zero amount.');
        }

        $paymentReference ??= Str::random(10);
        if (preg_match('/^[0-9a-zA-Z]{1,10}$/', $paymentReference) !== 1) {
            throw new InvalidArgumentException('Details2 must be 1-10 characters of 0-9, a-z, A-Z.');
        }

        $currency = $this->config('AmountCurrency');

        $requiredData = [
            // Multiplied by 100; the last two digits must always be 00.
            'AmountToPay' => (string) ($wholeAmount * 100),
            'PayToMerchant' => $this->config('PayToMerchant'),
            'MerchantName' => $this->config('MerchantName'),
            'AmountCurrency' => $currency,
            'Details1' => $this->clean($description ?? 'Order ' . $paymentReference, 32),
            'Details2' => $paymentReference,
            'PaymentOKURL' => $this->config('PaymentOKURL'),
            'PaymentFailURL' => $this->config('PaymentFailURL'),
            'OriginalAmount' => (string) $wholeAmount,
            'OriginalCurrency' => $currency,
        ];

        $country = $this->property($client, 'country');

        // Parameters with empty values must be left out of both the form and the CheckSumHeader.
        $userData = array_filter([
            'FirstName' => $this->clean($this->property($client, 'name'), 64),
            'LastName' => $this->clean($this->property($client, 'last_name'), 64),
            // cPay accepts only the ISO 3166-1 numeric code (e.g. 807); anything else is not sent.
            'Country' => preg_match('/^\d{3}$/', $country) === 1 ? $country : '',
            'Email' => $this->clean($this->property($client, 'email'), 64),
        ], static fn (string $value): bool => $value !== '');

        $signed = Checksum::make(array_merge($requiredData, $userData), $this->config('Password'));

        return [
            'checkSum' => $signed['checksum'],
            'required' => $requiredData,
            'user' => $userData,
            'checkSumHeader' => $signed['header'],
            'url' => $this->config('PaymentUrl'),
        ];
    }

    /**
     * Whether a request to PaymentOKURL / PaymentFailURL was signed by cPay.
     *
     * @param array<array-key, mixed> $callback
     */
    public function verifyReturn(array $callback): bool
    {
        return Checksum::verifyReturn($callback, $this->config('Password'));
    }

    /**
     * Whether a request to PaymentOKURL is a signed, completed payment: cPay must have signed its own
     * payment reference together with the e-shop reference and the amount.
     *
     * @param array<array-key, mixed> $callback
     */
    public function isPaid(array $callback): bool
    {
        if (!$this->verifyReturn($callback)) {
            return false;
        }

        $header = $callback['ReturnCheckSumHeader'];
        $signed = Checksum::signedNames(is_string($header) ? $header : '');

        return array_diff(['Details2', 'AmountToPay', 'cPayPaymentRef'], $signed) === []
            && is_scalar($callback['cPayPaymentRef'] ?? null)
            && (string) $callback['cPayPaymentRef'] !== '';
    }

    private function config(string $key): string
    {
        $value = config('casys.' . $key);

        return is_scalar($value) ? (string) $value : '';
    }

    private function property(stdClass $client, string $name): string
    {
        $value = $client->{$name} ?? '';

        return is_scalar($value) ? trim((string) $value) : '';
    }

    /**
     * cPay blocks the buyer's IP address when a value contains a quote or two consecutive "@".
     */
    private function clean(string $value, int $maxLength): string
    {
        $value = str_replace("'", '', $value);
        $value = (string) preg_replace('/@{2,}/', '@', $value);

        return mb_substr(trim($value), 0, $maxLength, 'UTF-8');
    }
}
