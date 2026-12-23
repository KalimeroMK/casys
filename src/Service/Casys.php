<?php

declare(strict_types=1);

namespace Kalimero\Casys\Service;

use Illuminate\Support\Str;
use InvalidArgumentException;
use Kalimero\Casys\Support\Config;
use stdClass;

class Casys
{
    /**
     * Optional redirect parameters accepted in $options, with the appendix that describes each.
     * All of them are signed. Those marked "bank" need an additional agreement with the bank.
     */
    private const OPTIONS = [
        'Fee' => 16,
        'CRef' => 50,               // Appendix E, card on file: -1 / -2 to register, a CRefID to pay (bank)
        'TransactionType' => 3,     // 004 refund, 006 card verification (bank)
        'Installment' => 2,         // Appendix B, 02-99 (bank)
        'RPRef' => 50,              // Appendix C, recurring registration (bank)
        'isPreauthorization' => 4,  // Appendix D, two step payment (bank)
        'Address' => 50,
        'City' => 50,
        'Zip' => 16,
        'Telephone' => 15,
    ];

    /**
     * Generate Casys data for payment processing.
     *
     * @param stdClass $client An object containing client data (name, last_name, country, email and
     *                         optionally address, city, zip, telephone).
     * @param float $amount The amount to be paid, in whole currency units.
     * @param string|null $paymentReference Unique reference of the payment at the e-shop, sent as Details2
     *                                      (max 10 characters, 0-9 a-z A-Z). Generated when omitted.
     * @param string|null $description Description of the payment, sent as Details1 (max 32 characters).
     * @param array<string, scalar|null> $options Optional cPay parameters, see {@see Casys::OPTIONS}.
     * @return array{checkSum: string, required: array<string, string>, user: array<string, string>, extra: array<string, string>, checkSumHeader: string, url: string}
     */
    public function getCasysData(
        stdClass $client,
        float $amount,
        ?string $paymentReference = null,
        ?string $description = null,
        array $options = [],
    ): array {
        $wholeAmount = (int) round($amount);
        // A zero amount is allowed only for a card verification (TransactionType 006, Appendix E).
        $minimum = (string) ($options['TransactionType'] ?? '') === '006' ? 0 : 1;
        if ($wholeAmount < $minimum) {
            throw new InvalidArgumentException('cPay does not allow a payment on zero amount.');
        }

        $paymentReference ??= Str::random(10);
        if (preg_match('/^[0-9a-zA-Z]{1,10}$/', $paymentReference) !== 1) {
            throw new InvalidArgumentException('Details2 must be 1-10 characters of 0-9, a-z, A-Z.');
        }

        $unknown = array_diff(array_keys($options), array_keys(self::OPTIONS));
        if ($unknown !== []) {
            throw new InvalidArgumentException('Unknown cPay parameter [' . implode(', ', $unknown) . '].');
        }

        $installment = (string) ($options['Installment'] ?? '');
        if ($installment !== '' && preg_match('/^(0[2-9]|[1-9]\d)$/', $installment) !== 1) {
            throw new InvalidArgumentException('Installment must be two digits, 02-99.');
        }

        $currency = Config::string('AmountCurrency');

        $requiredData = [
            // Multiplied by 100; the last two digits must always be 00.
            'AmountToPay' => (string) ($wholeAmount * 100),
            'PayToMerchant' => Config::string('PayToMerchant'),
            'MerchantName' => Config::string('MerchantName'),
            'AmountCurrency' => $currency,
            'Details1' => $this->clean($description ?? 'Order ' . $paymentReference, 32),
            'Details2' => $paymentReference,
            'PaymentOKURL' => Config::string('PaymentOKURL'),
            'PaymentFailURL' => Config::string('PaymentFailURL'),
            'OriginalAmount' => (string) $wholeAmount,
            'OriginalCurrency' => $currency,
        ];

        $country = $this->property($client, 'country');

        $optional = [
            'FirstName' => $this->clean($this->property($client, 'name'), 64),
            'LastName' => $this->clean($this->property($client, 'last_name'), 64),
            // cPay accepts only the ISO 3166-1 numeric code (e.g. 807); anything else is not sent.
            'Country' => preg_match('/^\d{3}$/', $country) === 1 ? $country : '',
            'Email' => $this->clean($this->property($client, 'email'), 64),
            'Address' => $this->clean($this->property($client, 'address'), 50),
            'City' => $this->clean($this->property($client, 'city'), 50),
            'Zip' => $this->clean($this->property($client, 'zip'), 16),
            'Telephone' => $this->clean($this->property($client, 'telephone'), 15),
        ];

        foreach ($options as $name => $value) {
            if (is_bool($value)) {
                $value = $value ? 'true' : '';
            }

            $optional[$name] = $this->clean((string) $value, self::OPTIONS[$name]);
        }

        // Parameters with empty values must be left out of both the form and the CheckSumHeader.
        $userData = array_filter($optional, static fn (string $value): bool => $value !== '');

        $signed = Checksum::make(
            array_merge($requiredData, $userData),
            Config::string('Password'),
            Config::algorithm(),
        );

        return [
            'checkSum' => $signed['checksum'],
            'required' => $requiredData,
            'user' => $userData,
            // Sent with the form but, as the specification requires, not part of the checksum.
            'extra' => Config::apiVersion() === '3' ? ['isSimple' => 'true'] : [],
            'checkSumHeader' => $signed['header'],
            'url' => Config::paymentUrl(),
        ];
    }

    /**
     * Whether a request to PaymentOKURL / PaymentFailURL was signed by cPay.
     *
     * @param array<array-key, mixed> $callback
     */
    public function verifyReturn(array $callback): bool
    {
        return Checksum::verifyReturn($callback, Config::string('Password'), Config::algorithm());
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
