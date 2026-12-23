<?php

declare(strict_types=1);

namespace Kalimero\Casys\Support;

use Illuminate\Support\Facades\Http;
use RuntimeException;
use SimpleXMLElement;

/**
 * Posts a hand-built SOAP 1.1 envelope to a cPay web service.
 *
 * The published WSDL files still describe the hash element as "MD5", so a WSDL-driven client drops the
 * "Hash" element that the SHA256 version of the specification requires. The envelopes are therefore
 * written exactly as the appendices show them.
 */
final class SoapEnvelope
{
    /**
     * @return array<string, string> Leaf elements of the response body, keyed by local name.
     */
    public static function post(string $url, string $soapAction, string $body): array
    {
        $envelope = '<?xml version="1.0" encoding="utf-8"?>'
            . '<soapenv:Envelope xmlns:soapenv="http://schemas.xmlsoap.org/soap/envelope/">'
            . '<soapenv:Header/><soapenv:Body>' . $body . '</soapenv:Body></soapenv:Envelope>';

        $response = Http::withHeaders(['SOAPAction' => '"' . $soapAction . '"'])
            ->timeout(30)
            ->withBody($envelope, 'text/xml; charset=utf-8')
            ->post($url);

        $xml = @simplexml_load_string($response->body());
        if (!$xml instanceof SimpleXMLElement) {
            throw new RuntimeException('cPay returned HTTP ' . $response->status() . ' with a body that is not XML.');
        }

        $values = [];
        foreach ($xml->xpath('//*[not(*)]') ?: [] as $leaf) {
            $values[$leaf->getName()] = trim((string) $leaf);
        }

        if (isset($values['faultstring'])) {
            throw new RuntimeException('cPay SOAP fault: ' . $values['faultstring']);
        }

        return $values;
    }

    public static function escape(string $value): string
    {
        return htmlspecialchars($value, ENT_XML1 | ENT_QUOTES, 'UTF-8');
    }
}
