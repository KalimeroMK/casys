<?php

declare(strict_types=1);

namespace Kalimero\Casys\Http\Controllers;

use Illuminate\Contracts\Foundation\Application;
use Illuminate\Contracts\View\Factory;
use Illuminate\Contracts\View\View;
use Illuminate\Http\Request;
use Illuminate\Http\Response;
use Illuminate\Routing\Controller;
use Kalimero\Casys\Events\PaymentFailed;
use Kalimero\Casys\Events\PaymentSucceeded;
use Kalimero\Casys\Http\Requests\HandlePaymentRequest;
use Kalimero\Casys\Service\Casys;
use stdClass;

class CasysController extends Controller
{
    protected Casys $casys;

    public function __construct(Casys $casys)
    {
        $this->casys = $casys;
    }

    /**
     * Display the payment loader view.
     */
    public function index(): View|Factory|Application
    {
        /** @var view-string $viewName */
        $viewName = 'casys::loader';

        return view($viewName);
    }

    /**
     * Route entry point: validate the posted buyer details and render the payment form.
     */
    public function pay(HandlePaymentRequest $request): View|Factory|Application
    {
        /** @var array{name: string, last_name: string, country: string, email: string, amount: numeric-string|int|float, payment_reference?: string|null, description?: string|null, address?: string|null, city?: string|null, zip?: string|null, telephone?: string|null} $validated */
        $validated = $request->validated();

        $client = new stdClass();
        $client->name = (string) $validated['name'];
        $client->last_name = (string) $validated['last_name'];
        $client->country = (string) $validated['country'];
        $client->email = (string) $validated['email'];
        foreach (['address', 'city', 'zip', 'telephone'] as $field) {
            $client->{$field} = (string) ($validated[$field] ?? '');
        }

        return $this->getCasys(
            $client,
            (float) $validated['amount'],
            $validated['payment_reference'] ?? null,
            $validated['description'] ?? null,
        );
    }

    /**
     * Build the Casys payload and render the payment form.
     *
     * Kept callable from application code; the route uses {@see CasysController::pay()}.
     *
     * @param stdClass $client An object containing client data (name, last_name, country, email).
     * @param float $amount The amount to be paid.
     * @param string|null $paymentReference Unique payment reference at the e-shop (Details2).
     * @param string|null $description Description of the payment (Details1).
     * @param array<string, scalar|null> $options Optional cPay parameters: Fee, CRef, TransactionType,
     *                                            Installment, RPRef, isPreauthorization.
     */
    public function getCasys(
        stdClass $client,
        float $amount,
        ?string $paymentReference = null,
        ?string $description = null,
        array $options = [],
    ): View|Factory|Application {
        $casysData = $this->casys->getCasysData($client, $amount, $paymentReference, $description, $options);
        /** @var view-string $viewName */
        $viewName = 'casys::index';

        return view($viewName, ['casys' => $casysData]);
    }

    /**
     * PaymentOKURL: reached by the buyer's browser and by cPay's PUSH notification.
     *
     * The payment counts as successful only when cPay signed it; an unsigned request gets HTTP 400.
     */
    public function success(Request $request): Response
    {
        $payload = $request->all();

        if (!$this->casys->isPaid($payload)) {
            event(new PaymentFailed($payload, false));

            return response()->view('casys::failurl', ['error' => 'Your transaction could not be verified'], 400);
        }

        event(new PaymentSucceeded($payload, true));

        return response()->view('casys::okurl', ['success' => 'Your transaction was successful']);
    }

    /**
     * PaymentFailURL: reached by the buyer's browser and by cPay's PUSH notification.
     */
    public function fail(Request $request): Response
    {
        $payload = $request->all();

        event(new PaymentFailed($payload, $this->casys->verifyReturn($payload)));

        return response()->view('casys::failurl', ['error' => 'Your transaction failed']);
    }
}
