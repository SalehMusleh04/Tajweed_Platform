<?php

namespace App\Http\Requests\Api\Admin\Booking;

use Illuminate\Contracts\Validation\ValidationRule;
use Illuminate\Foundation\Http\FormRequest;

class IndexBookingRequest extends FormRequest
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
            'status' => 'sometimes|required|in:reserved,confirmed,awaiting_approval,completed,cancelled,disputed,no_show',

            'student_id' => 'sometimes|required|integer|exists:users,id',

            'teacher_id' => 'sometimes|required|integer|exists:users,id',

            'date' => 'sometimes|required|date_format:Y-m-d',

            'search' => 'sometimes|required|string|max:255',
        ];
    }
}
