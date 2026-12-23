<?php

declare(strict_types=1);

namespace Kalimero\Casys\Support;

use Kalimero\Casys\Service\Checksum;

/**
 * Reads config/casys.php and derives what depends on the version of the cPay specification in use.
 */
final class Config
{
    public static function string(string $key): string
    {
        $value = config('casys.' . $key);

        return is_scalar($value) ? trim((string) $value) : '';
    }

    /**
     * "3" follows specification v3.5 (HMAC-SHA256), "2" follows v2.9 (MD5).
     */
    public static function apiVersion(): string
    {
        return self::string('ApiVersion') === '2' ? '2' : '3';
    }

    public static function algorithm(): string
    {
        return self::apiVersion() === '2' ? Checksum::MD5 : Checksum::SHA256;
    }

    public static function paymentUrl(): string
    {
        $url = self::string('PaymentUrl');
        if ($url !== '') {
            return $url;
        }

        $language = self::string('Language') ?: 'mk-MK';

        return self::apiVersion() === '2'
            ? 'https://www.cpay.com.mk/client/Page/default.aspx?xml_id=/' . $language . '/.loginToPay/.simple/'
            : 'https://vpos.cpay.com.mk/' . $language;
    }
}
