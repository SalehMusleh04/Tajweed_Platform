<?php

namespace App\Http\Requests\Api\Admin\Review;

use Illuminate\Contracts\Validation\ValidationRule;
use Illuminate\Foundation\Http\FormRequest;

class IndexReviewRequest extends FormRequest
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
            'teacher_id' => 'sometimes|required|integer|exists:users,id',
            'reviewer_id' => 'sometimes|required|integer|exists:users,id',
            'rating' => 'sometimes|required|integer|min:1|max:5',
            'search' => 'sometimes|required|string|max:255',
        ];
    }
}
