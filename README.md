# Casys Laravel Package

Laravel integration for cPay, the payment gateway of CaSys International (North Macedonia). The buyer is
redirected to the cPay card entry form and the package builds the signed request, verifies the signed
response and talks to the cPay web services.

Requires PHP 8.1+ and Laravel 10, 11, 12 or 13. Tested on PHP 8.1 to 8.5.

## What the package covers

It follows the official cPay documentation: Merchant Integration Specification v3.5 (SHA256) and
v2.9 (MD5), with their appendices.

| cPay feature | Document | Covered | How |
|---|---|---|---|
| One step payment (redirect) | Specification v3.5 / v2.9 | Yes | `validateAndPay` route, `CasysController::getCasys()` |
| CheckSum, HMAC-SHA256 | v3.5, Appendix A | Yes | `CASYS_API_VERSION=3` (default) |
| CheckSum, MD5 | v2.9, Appendix A | Yes | `CASYS_API_VERSION=2` |
| ReturnCheckSum verification | Specification | Yes | `PaymentSucceeded` / `PaymentFailed` events |
| PUSH notifications | Specification | Yes | same OK / FAIL routes, answered with HTTP 200 |
| Card entry form language | Specification | Yes | `CASYS_LANGUAGE`: `mk-MK`, `en-US`, `bg-BG`, `sq-AL` |
| Checksum test page | Testing Procedures | Yes | `CASYS_PAYMENT_URL=https://vpos.cpay.com.mk/mk-MK/TestChecksum` |
| Installments | Appendix B | Yes | option `Installment` |
| Recurring payments: registration | Appendix C | Yes | option `RPRef` |
| Recurring payments: subsequent payment, cancellation | Appendix C | Yes | `RecurringPaymentInterface::sendPayment()` |
| Two step payment: preauthorization | Appendix D | Yes | option `isPreauthorization` |
| Two step payment: completion | Appendix D | Yes | `PaymentCompletionInterface::complete()` |
| Card on file, card verification | Appendix E | Yes | options `CRef`, `TransactionType` |
| Refund as a redirect transaction | Specification | Yes | option `TransactionType` = `004` |
| Refund and adjust of a past payment | Appendix G | No | done in the cPay merchant module |
| Pay By Link | Appendix H | No | done in the cPay merchant module |
| Encrypted JSON API (InitiatePayment, VerifyPayment, ExecutePayment) | API Specification v1.6 | No | |
| Google Pay | Google Pay Integration v1.0 | No | handled by cPay on its hosted page |
| Custom CSS of the card entry form | CSS template | No | sent to the bank, not part of the integration |

Installments, recurring payments, two step payments, card on file and refunds each need an additional
agreement with the bank.

What ships in the package:

- `config/casys.php`
- views in `resources/views/vendor/casys`
- `CasysController` and `RecurringPaymentController` with their routes
- services: `Casys`, `Checksum`, `RecurringPayment`, `PaymentCompletion`
- events: `PaymentSucceeded`, `PaymentFailed`

---

## Installation

Require this package by running:

```bash
composer require kalimeromk/casys-laravel
```

After installation, publish the package files:

```bash
php artisan vendor:publish --provider="Kalimero\Casys\CasysServiceProvider"
```

This will publish the following files:
- `config/casys.php`
- `resources/views/vendor/casys`

---

## Laravel Setup

Register the route file in your `RouteServiceProvider` or add the following routes to your existing route file:

### Standard Payment Routes
```php
use Kalimero\Casys\Http\Controllers\CasysController;

Route::get('paymentLoader', [CasysController::class, 'index'])->name('loader');
Route::post('payment', [CasysController::class, 'pay'])->name('validateAndPay');
Route::post('paymentOKURL', [CasysController::class, 'success'])->name('paymentOKURL');
Route::post('paymentFailURL', [CasysController::class, 'fail'])->name('paymentFailURL');
```

### Posting a payment

The `validateAndPay` route validates the buyer details and renders a form that redirects the
whole page to cPay:

```
POST /payment
name=Ana&last_name=Petrova&country=807&email=ana@example.com&amount=100&payment_reference=ORD42&description=Two books
```

- `payment_reference` is sent as `Details2`. cPay requires it to be unique for each payment, at most
  10 characters of `0-9 a-z A-Z`. A random one is generated when it is omitted, but then you cannot
  match the cPay response to an order, so pass your own.
- `description` is sent as `Details1` (max 32 characters).
- `country` must be the ISO 3166-1 numeric code (`807` for Macedonia). Any other value is not sent.

To build the payload from your own controller instead, call
`CasysController::getCasys(stdClass $client, float $amount, ?string $paymentReference, ?string $description, array $options)`.
`$client` may also carry `address`, `city`, `zip` and `telephone` (digits only, with the country code);
cPay recommends them for 3-D Secure.

`$options` takes the optional cPay parameters. All of them are signed, and those marked with * need an
additional agreement with the bank:

| Option | Meaning |
|---|---|
| `Fee` | fee shown to the buyer, e.g. `10%` |
| `Installment` * | number of installments, two digits `02`-`99` (Appendix B) |
| `RPRef` * | registers a recurring payment, e.g. `R,1M,12,300000,00000000` (Appendix C) |
| `isPreauthorization` * | `true` for the first step of a two step payment (Appendix D) |
| `CRef` * | `-1` or `-2` registers the card, a `CRefID` pays with a registered card (Appendix E) |
| `TransactionType` * | `004` refund, `006` card verification on a zero amount |

cPay returns `RPRef` together with the `RPRefID`, and the card token in `CRef`, to `PaymentOKURL`;
read them from the payload of the `PaymentSucceeded` event and store them.

If you published the views before v5.0, re-publish `index.blade.php`: the old copy posts into an
iframe and uses a fixed URL.

### Handling the cPay response

cPay calls `PaymentOKURL` / `PaymentFailURL` more than once: once through the buyer's browser and once
directly from its server (PUSH notification). Both must be reachable without a session or CSRF
token, and the PUSH call must get HTTP 200.

The controller verifies `ReturnCheckSum` and fires an event you listen to in order to mark the order:

```php
use Kalimero\Casys\Events\PaymentSucceeded;
use Kalimero\Casys\Events\PaymentFailed;

Event::listen(PaymentSucceeded::class, function (PaymentSucceeded $event) {
    // $event->payload['Details2'], ['AmountToPay'], ['cPayPaymentRef']
});
```

`PaymentSucceeded` is fired only when the checksum is valid and cPay signed `Details2`,
`AmountToPay` and `cPayPaymentRef`. An unsigned request to `PaymentOKURL` gets HTTP 400 and fires
`PaymentFailed` with `verified = false`. The same notification can arrive more than once, so make
the listener idempotent, and compare `AmountToPay` with the amount of your order.

### Recurring Payment Routes
```php
use Kalimero\Casys\Http\Controllers\RecurringPaymentController;

Route::post('/recurring-payment', [RecurringPaymentController::class, 'handleRecurringPayment'])->name('recurring.payment');
```

For Laravel <=7, use the controller string syntax:
```php
Route::get('paymentLoader', 'CasysController@index')->name('loader');
Route::post('payment', 'CasysController@pay')->name('validateAndPay');
Route::post('paymentOKURL', 'CasysController@success')->name('paymentOKURL');
Route::post('paymentFailURL', 'CasysController@fail')->name('paymentFailURL');
```

---

## How to Use

### Configuration
Add your credentials to the `.env` file:
```env
PAY_TO_MERCHANT=your_merchant_id
MERCHANT_NAME=your_merchant_name
AMOUNT_CURRENCY=MKD
PAYMENT_OK_URL=your_success_url
PAYMENT_FAIL_URL=your_fail_url
CASYS_TOKEN=your_checksum_authentication_key
CASYS_API_VERSION=3
CASYS_LANGUAGE=mk-MK
```

`CASYS_API_VERSION` selects the cPay specification the merchant is set up for:

| Value | Specification | CheckSum | Card entry form |
|---|---|---|---|
| `3` (default) | v3.5 | HMAC-SHA256, 64 hex characters | `https://vpos.cpay.com.mk/{language}` |
| `2` | v2.9 | MD5, 32 hex characters | `https://www.cpay.com.mk/client/Page/default.aspx?xml_id=/{language}/.loginToPay/.simple/` |

The version is a setting of the merchant at cPay, so ask the bank which one applies. `CASYS_LANGUAGE`
is `mk-MK` or `en-US`, and on version 3 also `bg-BG` or `sq-AL`.

During the test period the checksum authentication key is `TEST_PASS` and a payment may be at most
10 denars. Set `CASYS_PAYMENT_URL=https://vpos.cpay.com.mk/mk-MK/TestChecksum` to have cPay only check
the checksum of your request; remove it again to use the card entry form.

### Standard Payments
For standard payments, simply pass the amount and client data to the appropriate method in the `CasysController`. The views provided by the package will handle the UI. If you wish to customize the views, edit the published views in `resources/views/vendor/casys`.

---

### Recurring Payments

The package includes support for recurring payments through the `RecurringPayment` class and `RecurringPaymentController`. Here’s how you can integrate it:

#### **Recurring Payment Parameters**
The recurring payment requires the following parameters:
- **RPRef**: A string containing details about the recurring payment, formatted as:
  ```plaintext
  RPRef = RequestType,BillingCycle,MaxBCycles,BillingAmount,BillingCycleStart
  ```
- **RPRefID**: Unique ID returned during the initial registration of the recurring transaction.

#### **Example Workflow**
1. **Initial Registration**
   The cardholder performs the initial transaction with the `RPRef` parameter set. The system returns an `RPRefID`, which you should store for future recurring payments.

2. **Subsequent Payments**
   Use the stored `RPRefID` to initiate subsequent payments without user involvement.

#### **Example Request**
Call the `/recurring-payment` endpoint with the following payload:
```json
{
    "merchant_id": "YourMerchantID",
    "rp_ref": "R,1M,12,500000,20240101",
    "rp_ref_id": "UniqueRPRefID",
    "amount": 500000,
    "password": "YourMerchantPassword"
}
```

#### **Example Recurring Payment Integration**
You can use the `RecurringPayment` service class in your application:

```php
use Kalimero\Casys\Interfaces\RecurringPaymentInterface;

$response = app(RecurringPaymentInterface::class)->sendPayment(
    $merchantId,
    $rpRef,      // as returned by cPay for the registration
    $rpRefId,
    $amount,     // multiplied by 100
    $password,   // the checksum authentication key
);

if ($response['success']) {
    echo "Recurring payment successful! Reference: " . $response['payment_reference'];
} else {
    echo "Recurring payment failed: " . $response['error_description'];
}
```

To cancel a registration, send its `RPRef` with the request type `C` instead of `R`.

The `/recurring-payment` route has no authentication. It charges a card without the buyer being
present, so protect it with your own middleware or do not expose it and call the service instead.
`merchant_id` and `password` may be left out of the request; they default to the configuration.

### Two step payments

Send `isPreauthorization => true` in `$options` to reserve the amount, store `cPayPaymentRef` from the
`PaymentSucceeded` event, and complete the payment later:

```php
use Kalimero\Casys\Interfaces\PaymentCompletionInterface;

$result = app(PaymentCompletionInterface::class)->complete($cPayPaymentRef, $amount * 100);

// ['success' => true] or ['success' => false, 'reason_of_decline' => 2, 'error_description' => '...']
```

The completion amount may be lower than the preauthorized amount, but not zero.

### Provided Controllers

#### **CasysController**
Handles the standard payment flow, including:
- Loading the payment page (`paymentLoader` route).
- Validating and processing payments (`payment` route).
- Handling success (`paymentOKURL` route) and failure (`paymentFailURL` route) callbacks.

#### **RecurringPaymentController**
Handles recurring payment requests via the `/recurring-payment` route.

---

## Info

Verified against the checksum and hash examples of the cPay documentation and against the cPay checksum
test page. The SHA256 flow has not been run against a production merchant yet, so test it during your own
test period. **Suggestions are welcome!**
