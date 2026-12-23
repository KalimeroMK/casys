<?php

declare(strict_types=1);

namespace Kalimero\Casys\Service;

use InvalidArgumentException;

/**
 * cPay CheckSum, as described in Appendix A of the "cPay Merchant Integration Specification".
 *
 * Header:       NN + "Name1,Name2,...,NameN," + LLL1 LLL2 ... LLLn
 * Input string: header + value1 ... valueN
 *
 * v3.5: CheckSum = HMAC-SHA256 of the input string, keyed with the checksum authentication key (64 hex characters).
 * v2.9: CheckSum = MD5 of the input string followed by the checksum authentication key (32 hex characters).
 */
final class Checksum
{
    public const SHA256 = 'sha256';

    public const MD5 = 'md5';

    /**
     * @param array<string, string> $params Signed parameters in order. Empty values must already be removed.
     * @return array{header: string, checksum: string}
     */
    public static function make(array $params, string $key, string $algorithm = self::SHA256): array
    {
        $lengths = '';
        foreach ($params as $value) {
            $lengths .= sprintf('%03d', mb_strlen($value, 'UTF-8'));
        }

        $header = sprintf('%02d', count($params)) . implode(',', array_keys($params)) . ',' . $lengths;

        return [
            'header' => $header,
            'checksum' => self::hash($header . implode('', $params), $key, $algorithm),
        ];
    }

    /**
     * Hash an input string the way cPay does, for the redirect and for its web services.
     */
    public static function hash(string $input, string $key, string $algorithm = self::SHA256): string
    {
        return match ($algorithm) {
            self::SHA256 => hash_hmac('sha256', $input, $key),
            self::MD5 => strtoupper(md5($input . $key)),
            default => throw new InvalidArgumentException('Unsupported cPay checksum algorithm [' . $algorithm . '].'),
        };
    }

    /**
     * Verify the ReturnCheckSum cPay sends to PaymentOKURL / PaymentFailURL.
     *
     * The checksum is recomputed over the parameters named in ReturnCheckSumHeader, in that order.
     *
     * @param array<array-key, mixed> $callback
     */
    public static function verifyReturn(array $callback, string $key, string $algorithm = self::SHA256): bool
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

        $expected = self::make($params, $key, $algorithm);

        return hash_equals($expected['header'], $header)
            && hash_equals(strtolower($expected['checksum']), strtolower($checksum));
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
