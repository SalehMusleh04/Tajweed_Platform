<?php

namespace App\Http\Requests\Api\Admin\SubscriptionPlan;

use Illuminate\Contracts\Validation\ValidationRule;
use Illuminate\Foundation\Http\FormRequest;

class UpdateSubscriptionPlanRequest extends FormRequest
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
             'name' => 'sometimes|required|string|max:100',
            'description' => 'sometimes|nullable|string',
            'price_jod' => 'sometimes|required|numeric|min:0.001|max:9999999.999|decimal:0,3',
            'credits' => 'sometimes|required|numeric|min:0.01|max:99999999.99|decimal:0,2',
            'duration_months' => 'sometimes|required|integer|in:1,3,6,12',
            'is_active' => 'sometimes|boolean',
        ];
    }
}
