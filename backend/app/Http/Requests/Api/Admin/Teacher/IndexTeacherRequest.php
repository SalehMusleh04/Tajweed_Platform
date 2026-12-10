<?php

namespace App\Http\Requests\Api\Admin\Teacher;

use Illuminate\Contracts\Validation\ValidationRule;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

class IndexTeacherRequest extends FormRequest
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
            'search' => ['sometimes', 'string', 'max:100'],

            'approval_status' => [
                'sometimes',
                Rule::in(['draft', 'pending', 'approved', 'rejected']),
            ],

            'status' => [
                'sometimes',
                Rule::in(['active', 'inactive', 'pending', 'suspended', 'disabled']),
            ],

            'experience_years' => [
                'sometimes',
                'integer',
                'min:0',
            ],

            'per_page' => [
                'sometimes',
                'integer',
                'min:1',
                'max:100',
            ],

            'page' => [
                'sometimes',
                'integer',
                'min:1',
            ],
        ];
    }
}
