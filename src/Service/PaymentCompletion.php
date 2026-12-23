<?php

declare(strict_types=1);

namespace Kalimero\Casys\Service;

use Kalimero\Casys\Interfaces\PaymentCompletionInterface;
use Kalimero\Casys\Support\Config;
use Kalimero\Casys\Support\SoapEnvelope;
use Throwable;

/**
 * Completion of a preauthorization (Appendix D), through the PaymentCompletionWS web service.
 */
class PaymentCompletion implements PaymentCompletionInterface
{
    private const SOAP_ACTION = 'http://tempuri.org/completeAuthorization';

    public function complete(int $cPayPaymentRef, int $amount, ?string $merchantID = null, ?string $password = null): array
    {
        $merchantID ??= Config::string('PayToMerchant');
        $algorithm = Config::algorithm();
        $hash = Checksum::hash($merchantID . $cPayPaymentRef . $amount, $password ?? Config::string('Password'), $algorithm);

        $body = '<rq xmlns="http://tempuri.org/">'
            . '<MerchantID>' . SoapEnvelope::escape($merchantID) . '</MerchantID>'
            . '<cPayPaymentRef>' . $cPayPaymentRef . '</cPayPaymentRef>'
            . '<Amount>' . $amount . '</Amount>'
            . ($algorithm === Checksum::SHA256 ? '<Hash>' . $hash . '</Hash>' : '<MD5>' . $hash . '</MD5>')
            . '</rq>';

        try {
            $response = SoapEnvelope::post(Config::string('PaymentCompletionUrl'), self::SOAP_ACTION, $body);
        } catch (Throwable $e) {
            return ['success' => false, 'error_description' => $e->getMessage()];
        }

        if (!isset($response['Success'])) {
            return ['success' => false, 'error_description' => 'Invalid response format from SOAP service'];
        }

        if ($response['Success'] === 'true') {
            return ['success' => true];
        }

        return [
            'success' => false,
            'reason_of_decline' => (int) ($response['ReasonOfDecline'] ?? 0),
            'error_description' => ($response['ErrorDecription'] ?? '') ?: 'Unknown error',
        ];
    }
}
