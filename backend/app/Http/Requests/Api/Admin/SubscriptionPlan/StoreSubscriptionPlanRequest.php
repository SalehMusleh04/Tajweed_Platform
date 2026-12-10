<?php

namespace App\Http\Requests\Api\Admin\SubscriptionPlan;

use Illuminate\Contracts\Validation\ValidationRule;
use Illuminate\Foundation\Http\FormRequest;

class StoreSubscriptionPlanRequest extends FormRequest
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
        'name' => 'required|string|max:100',
        'description' => 'nullable|string',
        'price_jod' => 'required|numeric|min:1|max:1000|decimal:0,3',
        'credits' => 'required|numeric|min:1|max:10000|decimal:0,2',
        'duration_months' => 'required|integer|in:1,3,6,12',
        'is_active' => 'sometimes|boolean',
        ];
    }
}
