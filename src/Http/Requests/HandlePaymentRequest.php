<?php

declare(strict_types=1);

namespace Kalimero\Casys\Http\Requests;

use Illuminate\Foundation\Http\FormRequest;

class HandlePaymentRequest extends FormRequest
{
    /**
     * @return array<string, string|list<string>>
     */
    public function rules(): array
    {
        return [
            'name' => 'required|string',
            'last_name' => 'required|string',
            'country' => 'required|string',
            'email' => 'required|email',
            'amount' => 'required|numeric|min:1',
            'payment_reference' => ['nullable', 'string', 'regex:/^[0-9a-zA-Z]{1,10}$/'],
            'description' => 'nullable|string|max:32',
            'address' => 'nullable|string|max:50',
            'city' => 'nullable|string|max:50',
            'zip' => 'nullable|string|max:16',
            'telephone' => ['nullable', 'string', 'regex:/^[0-9]{1,15}$/'],
        ];
    }

    public function authorize(): bool
    {
        return true;
    }
}
