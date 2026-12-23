<?php

declare(strict_types=1);

namespace Kalimero\Casys\Tests;

use Kalimero\Casys\Service\Checksum;
use PHPUnit\Framework\TestCase as BaseTestCase;

final class ChecksumTest extends BaseTestCase
{
    /**
     * The example from Appendix A ("The Input String") of the cPay Merchant Integration Specification v2.9.
     */
    public function testItReproducesTheExampleFromTheSpecification(): void
    {
        $signed = Checksum::make([
            'PaymentOKURL' => 'https://bookstore/ok.html',
            'PaymentFailURL' => 'https://bookstore/fail.html',
            'AmountToPay' => '12300',
            'AmountCurrency' => 'MKD',
            'PayToMerchant' => '1000000003',
            'Details1' => 'purchase of books',
            'Details2' => 'Order 25467',
            'MerchantName' => 'Bookstore',
        ], 'TEST_PASS');

        $this->assertSame(
            '08PaymentOKURL,PaymentFailURL,AmountToPay,AmountCurrency,PayToMerchant,Details1,Details2,'
            . 'MerchantName,025027005003010017011009',
            $signed['header'],
        );
        $this->assertSame('34F2872495067872C7D11C4D0F6A3DE2', $signed['checksum']);
    }

    public function testLengthsCountCharactersNotBytes(): void
    {
        $signed = Checksum::make(['Details1' => 'Книга'], 'TEST_PASS');

        $this->assertSame('01Details1,005', $signed['header']);
    }

    public function testItVerifiesAReturnChecksum(): void
    {
        $callback = $this->signedCallback();

        $this->assertTrue(Checksum::verifyReturn($callback, 'TEST_PASS'));
        $this->assertTrue(Checksum::verifyReturn(
            ['ReturnCheckSum' => strtolower($callback['ReturnCheckSum'])] + $callback,
            'TEST_PASS',
        ));
    }

    public function testItRejectsATamperedOrUnsignedCallback(): void
    {
        $callback = $this->signedCallback();

        $this->assertFalse(Checksum::verifyReturn(['AmountToPay' => '100'] + $callback, 'TEST_PASS'));
        $this->assertFalse(Checksum::verifyReturn($callback, 'another-key'));
        $this->assertFalse(Checksum::verifyReturn([], 'TEST_PASS'));
        $this->assertFalse(Checksum::verifyReturn(['ReturnCheckSumHeader' => '', 'ReturnCheckSum' => ''], 'TEST_PASS'));
    }

    public function testItListsTheSignedNames(): void
    {
        $this->assertSame(
            ['PaymentFailURL', 'PaymentOKURL', 'cPayPaymentRef'],
            Checksum::signedNames('03PaymentFailURL,PaymentOKURL,cPayPaymentRef,019017006'),
        );
    }

    /**
     * @return array<string, string>
     */
    private function signedCallback(): array
    {
        // cPay switches the first two parameters and appends its own payment reference.
        $params = [
            'PaymentFailURL' => 'https://shop.test/fail',
            'PaymentOKURL' => 'https://shop.test/ok',
            'AmountToPay' => '10000',
            'AmountCurrency' => 'MKD',
            'PayToMerchant' => '1000000003',
            'Details1' => 'Two books',
            'Details2' => 'ORD42',
            'MerchantName' => 'Test Shop',
            'cPayPaymentRef' => '123456',
        ];
        $signed = Checksum::make($params, 'TEST_PASS');

        return $params + ['ReturnCheckSumHeader' => $signed['header'], 'ReturnCheckSum' => $signed['checksum']];
    }
}
