<?php

declare(strict_types=1);

namespace Kalimero\Casys\Service;

/**
 * cPay CheckSum, as described in Appendix A of the "cPay Merchant Integration Specification" v2.9.
 *
 * Header:       NN + "Name1,Name2,...,NameN," + LLL1 LLL2 ... LLLn
 * Input string: header + value1 ... valueN + checksum authentication key
 * CheckSum:     MD5 of the UTF-8 input string, 32 hex characters
 */
final class Checksum
{
    /**
     * @param array<string, string> $params Signed parameters in order. Empty values must already be removed.
     * @return array{header: string, checksum: string}
     */
    public static function make(array $params, string $key): array
    {
        $lengths = '';
        foreach ($params as $value) {
            $lengths .= sprintf('%03d', mb_strlen($value, 'UTF-8'));
        }

        $header = sprintf('%02d', count($params)) . implode(',', array_keys($params)) . ',' . $lengths;

        return [
            'header' => $header,
            'checksum' => strtoupper(md5($header . implode('', $params) . $key)),
        ];
    }

    /**
     * Verify the ReturnCheckSum cPay sends to PaymentOKURL / PaymentFailURL.
     *
     * The checksum is recomputed over the parameters named in ReturnCheckSumHeader, in that order.
     *
     * @param array<array-key, mixed> $callback
     */
    public static function verifyReturn(array $callback, string $key): bool
    {
        $header = $callback['ReturnCheckSumHeader'] ?? null;
        $checksum = $callback['ReturnCheckSum'] ?? null;

        if (!is_string($header) || !is_string($checksum) || $header === '' || $checksum === '') {
            return false;
        }

        $params = [];
        foreach (self::signedNames($header) as $name) {
            $value = $callback[$name] ?? '';
            $params[$name] = is_scalar($value) ? (string) $value : '';
        }

        $expected = self::make($params, $key);

        return hash_equals($expected['header'], $header)
            && hash_equals($expected['checksum'], strtoupper($checksum));
    }

    /**
     * The parameter names a checksum header signs.
     *
     * @return list<string>
     */
    public static function signedNames(string $header): array
    {
        $names = explode(',', substr($header, 2));
        array_pop($names);

        return array_values(array_filter($names, static fn (string $name): bool => $name !== ''));
    }
}
