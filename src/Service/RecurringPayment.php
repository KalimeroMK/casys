<?php

declare(strict_types=1);

namespace Kalimero\Casys\Service;

use Kalimero\Casys\Interfaces\RecurringPaymentInterface;
use Kalimero\Casys\Support\Config;
use Kalimero\Casys\Support\SoapEnvelope;
use Throwable;

/**
 * Subsequent recurring payments and cancellation of a registration (Appendix C), through the
 * RecurringPaymentsWS web service, method sendPayment.
 */
class RecurringPayment implements RecurringPaymentInterface
{
    private const SOAP_ACTION = 'http://tempuri.org/IRecurringPaymentsWS/sendPayment';

    /**
     * Perform a subsequent recurring payment.
     *
     * To cancel a registration, send its RPRef with the request type "C" instead of "R".
     *
     * @param int $amount Amount multiplied by 100, e.g. 100 for 1 MKD.
     * @return array{success: bool, payment_reference?: string, rp_ref?: string, error_description?: string}
     */
    public function sendPayment(string $merchantID, string $rpRef, string $rpRefID, int $amount, string $password): array
    {
        $algorithm = Config::algorithm();
        $hash = Checksum::hash($merchantID . $rpRefID . $rpRef . $amount, $password, $algorithm);
        // Version 3 names the element "Hash", version 2 "MD5".
        $hashElement = $algorithm === Checksum::SHA256 ? 'Hash' : 'MD5';

        // The elements of the request are in alphabetical order, as the data contract requires.
        $body = '<tem:sendPayment xmlns:tem="http://tempuri.org/"'
            . ' xmlns:dais="http://schemas.datacontract.org/2004/07/DAIS.Services.RecurringPaymentsWS">'
            . '<tem:request>'
            . '<dais:Amount>' . $amount . '</dais:Amount>'
            . ($hashElement === 'Hash' ? '<dais:Hash>' . $hash . '</dais:Hash>' : '<dais:MD5>' . $hash . '</dais:MD5>')
            . '<dais:MerchantID>' . SoapEnvelope::escape($merchantID) . '</dais:MerchantID>'
            . '<dais:RPRef>' . SoapEnvelope::escape($rpRef) . '</dais:RPRef>'
            . '<dais:RPRefID>' . SoapEnvelope::escape($rpRefID) . '</dais:RPRefID>'
            . '</tem:request></tem:sendPayment>';

        try {
            $response = SoapEnvelope::post(Config::string('RecurringPaymentUrl'), self::SOAP_ACTION, $body);
        } catch (Throwable $e) {
            return ['success' => false, 'error_description' => $e->getMessage()];
        }

        if (!isset($response['Success'])) {
            return ['success' => false, 'error_description' => 'Invalid response format from SOAP service'];
        }

        if ($response['Success'] !== 'true') {
            return ['success' => false, 'error_description' => ($response['ErrorDecription'] ?? '') ?: 'Unknown error'];
        }

        return [
            'success' => true,
            'payment_reference' => $response['CPayPaymentRef'] ?? '',
            'rp_ref' => $response['RPRef'] ?? '',
        ];
    }
}
