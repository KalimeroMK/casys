<?php

declare(strict_types=1);

namespace Kalimero\Casys\Tests;

use Illuminate\Http\Client\Request;
use Illuminate\Support\Facades\Http;
use Kalimero\Casys\Service\PaymentCompletion;
use Kalimero\Casys\Service\RecurringPayment;

final class WebServiceTest extends TestCase
{
    private const RECURRING_OK = '<s:Envelope xmlns:s="http://schemas.xmlsoap.org/soap/envelope/"><s:Body>'
        . '<sendPaymentResponse xmlns="http://tempuri.org/"><sendPaymentResult '
        . 'xmlns:a="http://schemas.datacontract.org/2004/07/DAIS.Services.RecurringPaymentsWS" '
        . 'xmlns:i="http://www.w3.org/2001/XMLSchema-instance"><a:CPayPaymentRef>123987</a:CPayPaymentRef>'
        . '<a:ErrorDecription i:nil="true"/><a:RPRef>R,1D,12,1000,20240705</a:RPRef><a:Success>true</a:Success>'
        . '</sendPaymentResult></sendPaymentResponse></s:Body></s:Envelope>';

    private const RECURRING_FAILED = '<s:Envelope xmlns:s="http://schemas.xmlsoap.org/soap/envelope/"><s:Body>'
        . '<sendPaymentResponse xmlns="http://tempuri.org/"><sendPaymentResult '
        . 'xmlns:a="http://schemas.datacontract.org/2004/07/DAIS.Services.RecurringPaymentsWS" '
        . 'xmlns:i="http://www.w3.org/2001/XMLSchema-instance"><a:CPayPaymentRef i:nil="true"/>'
        . '<a:ErrorDecription>HASH DOES NOT MATCH</a:ErrorDecription><a:RPRef>R,1D,,0,20240705</a:RPRef>'
        . '<a:Success>false</a:Success></sendPaymentResult></sendPaymentResponse></s:Body></s:Envelope>';

    private const COMPLETION_FAILED = '<soap:Envelope xmlns:soap="http://schemas.xmlsoap.org/soap/envelope/">'
        . '<soap:Body><Success>false</Success><ReasonOfDecline>2</ReasonOfDecline>'
        . '<ErrorDecription>Wrong checksum</ErrorDecription></soap:Body></soap:Envelope>';

    public function testARecurringPaymentIsSentWithTheSha256HashFromTheSpecification(): void
    {
        Http::fake(['*' => Http::response(self::RECURRING_OK, 200, ['Content-Type' => 'text/xml'])]);

        $result = (new RecurringPayment())->sendPayment(
            '1000000003',
            'R,1D,12,1000,20240705',
            '04fc32b0f77b412345678906079310ef123422512',
            100,
            'TEST_PASS',
        );

        $this->assertSame(['success' => true, 'payment_reference' => '123987', 'rp_ref' => 'R,1D,12,1000,20240705'], $result);
        Http::assertSent(static fn (Request $request): bool => $request->url() === 'https://www.cpay.com.mk/service/RecurringPaymentsWS.asmx'
            && $request->hasHeader('SOAPAction', '"http://tempuri.org/IRecurringPaymentsWS/sendPayment"')
            && str_contains($request->body(), '<dais:Hash>85efdbfb7c1900e8d0db5c14866173291bc2deb00456bdcfe9f27aa396798f96</dais:Hash>')
            && str_contains($request->body(), '<dais:RPRefID>04fc32b0f77b412345678906079310ef123422512</dais:RPRefID>'));
    }

    public function testVersion2SendsTheRecurringHashAsMd5(): void
    {
        config(['casys.ApiVersion' => '2']);
        Http::fake(['*' => Http::response(self::RECURRING_OK)]);

        (new RecurringPayment())->sendPayment('1000000003', 'R,1D,12,1000,20240705', 'REFID', 100, 'TEST_PASS');

        $expected = strtoupper(md5('1000000003' . 'REFID' . 'R,1D,12,1000,20240705' . '100' . 'TEST_PASS'));
        Http::assertSent(static fn (Request $request): bool => str_contains($request->body(), '<dais:MD5>' . $expected . '</dais:MD5>')
            && !str_contains($request->body(), 'dais:Hash'));
    }

    public function testADeclinedRecurringPaymentReturnsTheErrorDescription(): void
    {
        Http::fake(['*' => Http::response(self::RECURRING_FAILED)]);

        $result = (new RecurringPayment())->sendPayment('1000000003', 'R,1D,12,1000,20240705', 'REFID', 100, 'wrong');

        $this->assertSame(['success' => false, 'error_description' => 'HASH DOES NOT MATCH'], $result);
    }

    public function testAResponseThatIsNotXmlIsReportedAsAFailure(): void
    {
        Http::fake(['*' => Http::response('Service Unavailable', 503)]);

        $result = (new RecurringPayment())->sendPayment('1000000003', 'R,1D,12,1000,20240705', 'REFID', 100, 'TEST_PASS');

        $this->assertFalse($result['success']);
        $this->assertStringContainsString('HTTP 503', $result['error_description'] ?? '');
    }

    public function testACompletionIsSentWithTheSha256HashFromTheSpecification(): void
    {
        Http::fake(['*' => Http::response(self::COMPLETION_FAILED)]);

        $result = (new PaymentCompletion())->complete(765432, 100, '1001234567', 'TEST_PASS');

        $this->assertSame(
            ['success' => false, 'reason_of_decline' => 2, 'error_description' => 'Wrong checksum'],
            $result,
        );
        Http::assertSent(static fn (Request $request): bool => $request->url() === 'https://www.cpay.com.mk/service/PaymentCompletionWS.asmx'
            && $request->hasHeader('SOAPAction', '"http://tempuri.org/completeAuthorization"')
            && str_contains($request->body(), '<cPayPaymentRef>765432</cPayPaymentRef>')
            && str_contains($request->body(), '<Hash>ad1f46823ec6d917f271433f33a22c8c750e6e598066003ed57076abdc4b9f47</Hash>'));
    }
}
