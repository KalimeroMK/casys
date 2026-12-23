<?php

declare(strict_types=1);

/*
    |--------------------------------------------------------------------------
    | Authentication Defaults
    |--------------------------------------------------------------------------
    |
    | This option controls the default authentication 
    | for Cpay  integration in  your application. You may change these defaults as required.
    |
    */
return [
    // Card entry form. Use /en-US/ for English. While integrating, the checksum can be checked against
    // https://vpos.cpay.com.mk/mk-MK/TestChecksum (its checksum authentication key is TEST_PASS).
    'PaymentUrl' => env('CASYS_PAYMENT_URL', 'https://www.cpay.com.mk/client/Page/default.aspx?xml_id=/mk-MK/.loginToPay/.simple/'),
    'PayToMerchant' => env('PAY_TO_MERCHANT'),
    'MerchantName' => env('MERCHANT_NAME'),
    'AmountCurrency' => env('AMOUNT_CURRENCY', 'MKD'),
    'PaymentOKURL' => env('PAYMENT_OK_URL', 'paymentOKURL'),
    'PaymentFailURL' => env('PAYMENT_FAIL_URL', 'paymentFailURL'),
    'Password' => env('CASYS_TOKEN', 'TEST_PASS'),
    'RecurrentPaymentWsdl' => env('RECURRING_PAYMENT_WSDL', 'https://www.cpay.com.mk/Recurring/RecurringPaymentsWS.wsdl'),

];
