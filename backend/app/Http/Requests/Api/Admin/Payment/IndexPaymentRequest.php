<?php

namespace App\Http\Requests\Api\Admin\Payment;

use Illuminate\Contracts\Validation\ValidationRule;
use Illuminate\Foundation\Http\FormRequest;

class IndexPaymentRequest extends FormRequest
{
    /**
     * Determine if the user is authorized to make this request.
     */
    public function authorize(): bool
    {
        return true;
    }

    /**
     * Get the validation rules that apply to the request.
     *
     * @return array<string, ValidationRule|array<mixed>|string>
     */
    public function rules(): array
    {
        return [
            'status' => 'sometimes|required|in:pending,succeeded,failed,refunded,cancelled',
            'payer_id' => 'sometimes|required|integer|exists:users,id',
            'plan_id' => 'sometimes|required|integer|exists:subscription_plans,id',
            'payment_provider' => 'sometimes|required|string|max:50',
            'date_from' => 'required_with:date_to|date_format:Y-m-d',
            'date_to' => 'sometimes|required|date_format:Y-m-d|after_or_equal:date_from',
            'search' => 'sometimes|required|string|max:255',
        ];
    }
}
