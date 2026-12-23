<?php

declare(strict_types=1);

namespace Kalimero\Casys\Http\Controllers;

use Illuminate\Http\JsonResponse;
use Illuminate\Routing\Controller;
use Kalimero\Casys\Http\Requests\HandleRecurringPaymentRequest;
use Kalimero\Casys\Interfaces\RecurringPaymentInterface;
use Kalimero\Casys\Support\Config;

class RecurringPaymentController extends Controller
{
    protected RecurringPaymentInterface $recurringPayment;

    public function __construct(RecurringPaymentInterface $recurringPayment)
    {
        $this->recurringPayment = $recurringPayment;
    }

    /**
     * Handle the recurring payment request.
     */
    public function handleRecurringPayment(HandleRecurringPaymentRequest $request): JsonResponse
    {
        $validated = $request->validated();

        $merchantId = is_string($validated['merchant_id'] ?? null) ? $validated['merchant_id'] : Config::string('PayToMerchant');
        $rpRef = is_string($validated['rp_ref']) ? $validated['rp_ref'] : '';
        $rpRefId = is_string($validated['rp_ref_id']) ? $validated['rp_ref_id'] : '';
        $rawAmount = $validated['amount'];
        $amount = is_numeric($rawAmount) ? (int) round((float) $rawAmount) : 0;
        $password = is_string($validated['password'] ?? null) ? $validated['password'] : Config::string('Password');

        $response = $this->recurringPayment->sendPayment(
            $merchantId,
            $rpRef,
            $rpRefId,
            $amount,
            $password
        );

        return response()->json($response);
    }
}
