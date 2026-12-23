<?php

declare(strict_types=1);

namespace Kalimero\Casys\Tests;

use InvalidArgumentException;
use Kalimero\Casys\Service\Checksum;
use PHPUnit\Framework\TestCase as BaseTestCase;

final class ChecksumTest extends BaseTestCase
{
    /**
     * The example from Appendix A ("The Input String") of the cPay Merchant Integration Specification v2.9.
     */
    public function testItReproducesTheExampleFromSpecificationV29(): void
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
        ], 'TEST_PASS', Checksum::MD5);

        $this->assertSame(
            '08PaymentOKURL,PaymentFailURL,AmountToPay,AmountCurrency,PayToMerchant,Details1,Details2,'
            . 'MerchantName,025027005003010017011009',
            $signed['header'],
        );
        $this->assertSame('34F2872495067872C7D11C4D0F6A3DE2', $signed['checksum']);
    }

    /**
     * Hash examples from Appendix C v1.6 (recurring) and Appendix D v1.4 (completion): HMAC-SHA256
     * with the merchant password as the key.
     */
    public function testItReproducesTheSha256ExamplesFromTheAppendices(): void
    {
        $this->assertSame(
            '85efdbfb7c1900e8d0db5c14866173291bc2deb00456bdcfe9f27aa396798f96',
            Checksum::hash('100000000304fc32b0f77b412345678906079310ef123422512R,1D,12,1000,20240705100', 'TEST_PASS'),
        );
        $this->assertSame(
            'ad1f46823ec6d917f271433f33a22c8c750e6e598066003ed57076abdc4b9f47',
            Checksum::hash('1001234567765432100', 'TEST_PASS'),
        );
    }

    /**
     * The example from Appendix A of specification v3.5. Its input string spells Details1 as
     * "Invoice1000" while the header gives it 12 characters; the published hash matches that input.
     */
    public function testItReproducesTheExampleFromSpecificationV35(): void
    {
        $header = '18AmountToPay,PayToMerchant,MerchantName,AmountCurrency,Details1,Details2,PaymentOKURL,'
            . 'PaymentFailURL,FirstName,LastName,Address,City,Zip,Country,Telephone,Email,OriginalAmount,'
            . 'OriginalCurrency,004010008003012009024026005008015006004003014019003003';

        $signed = Checksum::make([
            'AmountToPay' => '1300',
            'PayToMerchant' => '1000000047',
            'MerchantName' => 'MKPAYMK1',
            'AmountCurrency' => 'MKD',
            'Details1' => 'Invoice 1000',
            'Details2' => '123456789',
            'PaymentOKURL' => 'http://merchantOKurl.com',
            'PaymentFailURL' => 'http://merchantFailurl.com',
            'FirstName' => 'Dejan',
            'LastName' => 'Pavlovic',
            'Address' => 'Orce Nikolov 71',
            'City' => 'Skopje',
            'Zip' => '1000',
            'Country' => '807',
            'Telephone' => '+389 2 125 495',
            'Email' => 'filmfest@mol.com.mk',
            'OriginalAmount' => '150',
            'OriginalCurrency' => 'EUR',
        ], 'TEST_PASS');

        $this->assertSame($header, $signed['header']);
        $this->assertSame(
            'aa535a028a74cb1b86429cdeb221f1b1d8955eedcb8ddc56ee030c4d40fbeb4e',
            Checksum::hash(
                $header . '13001000000047MKPAYMK1MKDInvoice1000123456789http://merchantOKurl.com'
                . 'http://merchantFailurl.comDejanPavlovicOrce Nikolov 71Skopje1000807+389 2 125 495'
                . 'filmfest@mol.com.mk150EUR',
                'TEST_PASS',
            ),
        );
    }

    public function testAnUnknownAlgorithmIsRejected(): void
    {
        $this->expectException(InvalidArgumentException::class);

        Checksum::hash('input', 'key', 'sha1');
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
        $this->assertFalse(Checksum::verifyReturn($callback, 'TEST_PASS', Checksum::MD5));
        $this->assertTrue(Checksum::verifyReturn(
            ['ReturnCheckSum' => strtoupper($callback['ReturnCheckSum'])] + $callback,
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
