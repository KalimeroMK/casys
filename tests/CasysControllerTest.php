<?php

declare(strict_types=1);

namespace Kalimero\Casys\Tests;

use Illuminate\Support\Facades\Event;
use Kalimero\Casys\Events\PaymentFailed;
use Kalimero\Casys\Events\PaymentSucceeded;
use Kalimero\Casys\Service\Checksum;

final class CasysControllerTest extends TestCase
{
    public function testItRendersTheLoaderView(): void
    {
        $response = $this->get(route('loader'));

        $response->assertOk();
        $response->assertViewIs('casys::loader');
    }

    public function testThePaymentRouteRendersTheFormWithTheCasysPayload(): void
    {
        $response = $this->post(route('validateAndPay'), [
            'name' => 'Ana',
            'last_name' => 'Petrova',
            'country' => 'MK',
            'email' => 'ana@example.com',
            'amount' => '100',
        ]);

        $response->assertOk();
        $response->assertViewIs('casys::index');
        $response->assertViewHas('casys');
        $response->assertSee('name="CheckSum"', false);
        $response->assertSee('name="PayToMerchant"', false);
        $response->assertSee('MERCHANT-1', false);
    }

    public function testThePaymentRouteValidatesItsInput(): void
    {
        $response = $this->post(route('validateAndPay'), [
            'name' => 'Ana',
            'email' => 'not-an-email',
            'amount' => 'abc',
        ]);

        $response->assertSessionHasErrors(['last_name', 'country', 'email', 'amount']);
    }

    public function testThePaymentFormIsNotLoadedInAnIframe(): void
    {
        $response = $this->post(route('validateAndPay'), [
            'name' => 'Ana',
            'last_name' => 'Petrova',
            'country' => '807',
            'email' => 'ana@example.com',
            'amount' => '100',
            'payment_reference' => 'ORD42',
        ]);

        $response->assertOk();
        $response->assertDontSee('<iframe', false);
        $response->assertDontSee('target="cPayFrame"', false);
        $response->assertSee('action="https://vpos.cpay.com.mk/mk-MK"', false);
        $response->assertSee('name="isSimple" value="true"', false);
        $response->assertSee('name="Details2" value="ORD42"', false);
    }

    public function testASignedCallbackRendersTheSuccessViewAndFiresTheEvent(): void
    {
        Event::fake();

        $response = $this->post(route('paymentOKURL'), $this->signedCallback());

        $response->assertOk();
        $response->assertViewIs('casys::okurl');
        $response->assertViewHas('success', 'Your transaction was successful');
        Event::assertDispatched(
            PaymentSucceeded::class,
            static fn (PaymentSucceeded $event): bool => $event->payload['Details2'] === 'ORD42' && $event->verified,
        );
    }

    public function testAnUnsignedRequestToTheSuccessUrlIsNotASuccessfulPayment(): void
    {
        Event::fake();

        $response = $this->post(route('paymentOKURL'), ['Details2' => 'ORD42', 'AmountToPay' => '10000']);

        $response->assertStatus(400);
        $response->assertViewIs('casys::failurl');
        Event::assertNotDispatched(PaymentSucceeded::class);
        Event::assertDispatched(PaymentFailed::class, static fn (PaymentFailed $event): bool => !$event->verified);
    }

    public function testATamperedAmountIsRejected(): void
    {
        Event::fake();

        $response = $this->post(route('paymentOKURL'), ['AmountToPay' => '100'] + $this->signedCallback());

        $response->assertStatus(400);
        Event::assertNotDispatched(PaymentSucceeded::class);
    }

    public function testACallbackWithoutACpayPaymentReferenceIsNotPaid(): void
    {
        Event::fake();

        $response = $this->post(route('paymentOKURL'), $this->signedCallback(withReference: false));

        $response->assertStatus(400);
        Event::assertNotDispatched(PaymentSucceeded::class);
    }

    public function testItRendersTheFailureView(): void
    {
        Event::fake();

        $response = $this->post(route('paymentFailURL'), $this->signedCallback(withReference: false));

        $response->assertOk();
        $response->assertViewIs('casys::failurl');
        $response->assertViewHas('error', 'Your transaction failed');
        Event::assertDispatched(PaymentFailed::class, static fn (PaymentFailed $event): bool => $event->verified);
    }

    /**
     * @return array<string, string>
     */
    private function signedCallback(bool $withReference = true): array
    {
        $params = [
            'PaymentFailURL' => 'https://shop.test/fail',
            'PaymentOKURL' => 'https://shop.test/ok',
            'AmountToPay' => '10000',
            'AmountCurrency' => 'MKD',
            'PayToMerchant' => 'MERCHANT-1',
            'Details1' => 'Two books',
            'Details2' => 'ORD42',
            'MerchantName' => 'Test Shop',
        ];

        if ($withReference) {
            $params['cPayPaymentRef'] = '123456';
        }

        $signed = Checksum::make($params, 'super-secret-merchant-password');

        return $params + ['ReturnCheckSumHeader' => $signed['header'], 'ReturnCheckSum' => $signed['checksum']];
    }
}
