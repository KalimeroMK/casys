<?php

declare(strict_types=1);

namespace Kalimero\Casys\Tests;

use InvalidArgumentException;
use Kalimero\Casys\Service\Casys;
use stdClass;

final class CasysDataTest extends TestCase
{
    public function testItBuildsTheRequiredMerchantFields(): void
    {
        $data = (new Casys())->getCasysData($this->client(), 100.0, 'ORD42', 'Two books');

        $this->assertSame('MERCHANT-1', $data['required']['PayToMerchant']);
        $this->assertSame('Test Shop', $data['required']['MerchantName']);
        $this->assertSame('10000', $data['required']['AmountToPay']);
        $this->assertSame('100', $data['required']['OriginalAmount']);
        $this->assertSame('Two books', $data['required']['Details1']);
        $this->assertSame('ORD42', $data['required']['Details2']);
    }

    public function testDetails2IsGeneratedAsAUniqueTenCharacterReference(): void
    {
        $first = (new Casys())->getCasysData($this->client(), 100.0);
        $second = (new Casys())->getCasysData($this->client(), 100.0);

        $this->assertMatchesRegularExpression('/^[0-9a-zA-Z]{10}$/', $first['required']['Details2']);
        $this->assertNotSame($first['required']['Details2'], $second['required']['Details2']);
    }

    public function testItRejectsAPaymentReferenceCpayWouldNotAccept(): void
    {
        $this->expectException(InvalidArgumentException::class);

        (new Casys())->getCasysData($this->client(), 100.0, 'Price 100MKD');
    }

    public function testItRejectsAZeroAmount(): void
    {
        $this->expectException(InvalidArgumentException::class);

        (new Casys())->getCasysData($this->client(), 0.0);
    }

    public function testTheCheckSumDoesNotLeakTheMerchantPassword(): void
    {
        $data = (new Casys())->getCasysData($this->client(), 100.0);

        $this->assertMatchesRegularExpression('/^[0-9a-f]{64}$/', $data['checkSum']);
        $this->assertStringNotContainsString(md5('super-secret-merchant-password'), $data['checkSum']);
    }

    public function testTheCheckSumHeaderListsTheCountNamesAndLengths(): void
    {
        $data = (new Casys())->getCasysData($this->client(), 100.0, 'ORD42', 'Two books');

        // Country "MK" is not an ISO 3166-1 numeric code, so it is left out of the form and the header.
        $this->assertArrayNotHasKey('Country', $data['user']);
        $this->assertSame(
            '13AmountToPay,PayToMerchant,MerchantName,AmountCurrency,Details1,Details2,'
            . 'PaymentOKURL,PaymentFailURL,OriginalAmount,OriginalCurrency,FirstName,LastName,Email,'
            . '005010009003009005020022003003003007015',
            $data['checkSumHeader'],
        );
    }

    public function testANumericCountryCodeIsSentAndSigned(): void
    {
        $client = $this->client();
        $client->country = '807';

        $data = (new Casys())->getCasysData($client, 100.0);

        $this->assertSame('807', $data['user']['Country']);
        $this->assertStringContainsString(',Country,', $data['checkSumHeader']);
    }

    public function testCharactersThatMakeCpayBlockTheBuyerAreRemoved(): void
    {
        $client = $this->client();
        $client->last_name = "O'Brien";

        $data = (new Casys())->getCasysData($client, 100.0);

        $this->assertSame('OBrien', $data['user']['LastName']);
    }

    public function testVersion3PostsToVposWithIsSimpleOutsideTheChecksum(): void
    {
        $data = (new Casys())->getCasysData($this->client(), 100.0);

        $this->assertSame('https://vpos.cpay.com.mk/mk-MK', $data['url']);
        $this->assertSame(['isSimple' => 'true'], $data['extra']);
        $this->assertStringNotContainsString('isSimple', $data['checkSumHeader']);
    }

    public function testVersion2UsesMd5AndTheOldCardEntryForm(): void
    {
        config(['casys.ApiVersion' => '2', 'casys.Language' => 'en-US']);

        $data = (new Casys())->getCasysData($this->client(), 100.0);

        $this->assertMatchesRegularExpression('/^[0-9A-F]{32}$/', $data['checkSum']);
        $this->assertSame([], $data['extra']);
        $this->assertSame(
            'https://www.cpay.com.mk/client/Page/default.aspx?xml_id=/en-US/.loginToPay/.simple/',
            $data['url'],
        );
    }

    public function testAnExplicitPaymentUrlWins(): void
    {
        config(['casys.PaymentUrl' => 'https://vpos.cpay.com.mk/mk-MK/TestChecksum']);

        $data = (new Casys())->getCasysData($this->client(), 100.0);

        $this->assertSame('https://vpos.cpay.com.mk/mk-MK/TestChecksum', $data['url']);
    }

    public function testOptionalParametersAreSentAndSigned(): void
    {
        $client = $this->client();
        $client->city = 'Skopje';

        $data = (new Casys())->getCasysData($client, 100.0, 'ORD42', null, [
            'Installment' => '08',
            'RPRef' => 'R,1M,12,10000,00000000',
            'CRef' => '-2',
            'isPreauthorization' => true,
        ]);

        $this->assertSame('08', $data['user']['Installment']);
        $this->assertSame('R,1M,12,10000,00000000', $data['user']['RPRef']);
        $this->assertSame('-2', $data['user']['CRef']);
        $this->assertSame('true', $data['user']['isPreauthorization']);
        $this->assertSame('Skopje', $data['user']['City']);
        foreach (['Installment', 'RPRef', 'CRef', 'isPreauthorization', 'City'] as $name) {
            $this->assertStringContainsString(',' . $name . ',', $data['checkSumHeader']);
        }
    }

    public function testAnInvalidInstallmentIsRejected(): void
    {
        $this->expectException(InvalidArgumentException::class);

        (new Casys())->getCasysData($this->client(), 100.0, null, null, ['Installment' => '1']);
    }

    public function testAnUnknownOptionIsRejected(): void
    {
        $this->expectException(InvalidArgumentException::class);

        (new Casys())->getCasysData($this->client(), 100.0, null, null, ['Instalment' => '08']);
    }

    public function testAZeroAmountIsAllowedForACardVerification(): void
    {
        $data = (new Casys())->getCasysData($this->client(), 0.0, null, null, ['TransactionType' => '006', 'CRef' => '-1']);

        $this->assertSame('0', $data['required']['AmountToPay']);
    }

    private function client(): stdClass
    {
        $client = new stdClass();
        $client->name = 'Ana';
        $client->last_name = 'Petrova';
        $client->country = 'MK';
        $client->email = 'ana@example.com';

        return $client;
    }
}
