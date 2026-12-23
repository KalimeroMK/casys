<?php

declare(strict_types=1);

return [
    /*
    |--------------------------------------------------------------------------
    | Specification version
    |--------------------------------------------------------------------------
    |
    | "3" - cPay Merchant Integration Specification v3.5: HMAC-SHA256 checksum, https://vpos.cpay.com.mk
    | "2" - cPay Merchant Integration Specification v2.9: MD5 checksum, https://www.cpay.com.mk/client
    |
    | Which one applies is set for the merchant at cPay; ask the bank if you are not sure.
    |
    */
    'ApiVersion' => env('CASYS_API_VERSION', '3'),

    // Language of the card entry form: mk-MK, en-US and, on version 3, bg-BG or sq-AL.
    'Language' => env('CASYS_LANGUAGE', 'mk-MK'),

    // Leave empty to use the card entry form of the version and language above. While integrating,
    // https://vpos.cpay.com.mk/mk-MK/TestChecksum only checks the checksum of the request.
    'PaymentUrl' => env('CASYS_PAYMENT_URL'),

    'PayToMerchant' => env('PAY_TO_MERCHANT'),
    'MerchantName' => env('MERCHANT_NAME'),
    'AmountCurrency' => env('AMOUNT_CURRENCY', 'MKD'),
    'PaymentOKURL' => env('PAYMENT_OK_URL', 'paymentOKURL'),
    'PaymentFailURL' => env('PAYMENT_FAIL_URL', 'paymentFailURL'),

    // Checksum authentication key. TEST_PASS during the test period (payments up to 10 denars).
    'Password' => env('CASYS_TOKEN', 'TEST_PASS'),

    // Web services for subsequent recurring payments (Appendix C) and completion of a preauthorization (Appendix D).
    'RecurringPaymentUrl' => env('CASYS_RECURRING_URL', 'https://www.cpay.com.mk/service/RecurringPaymentsWS.asmx'),
    'PaymentCompletionUrl' => env('CASYS_COMPLETION_URL', 'https://www.cpay.com.mk/service/PaymentCompletionWS.asmx'),
];
