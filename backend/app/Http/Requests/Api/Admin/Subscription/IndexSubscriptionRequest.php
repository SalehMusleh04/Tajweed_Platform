<?php

namespace App\Http\Requests\Api\Admin\Subscription;

use Illuminate\Contracts\Validation\ValidationRule;
use Illuminate\Foundation\Http\FormRequest;

class IndexSubscriptionRequest extends FormRequest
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
            'status' => 'sometimes|required|in:active,expired,cancelled',
            'plan_id' => 'sometimes|required|integer|exists:subscription_plans,id',
            'owner_id' => 'sometimes|required|integer|exists:users,id',
            'search' => 'sometimes|required|string|max:255',
        ];
    }
}
