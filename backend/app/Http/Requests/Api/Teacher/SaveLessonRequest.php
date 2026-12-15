<?php

namespace App\Http\Requests\Api\Teacher;

use Closure;
use Illuminate\Foundation\Http\FormRequest;

class SaveLessonRequest extends FormRequest
{
    public const PROTECTED_FIELDS = [
        'id' => 'prohibited', 'teacher_id' => 'prohibited',
        'status' => 'prohibited', 'rejection_reason' => 'prohibited',
    ];

    public function rules(): array
    {
        $required = $this->isMethod('POST') ? ['required'] : ['sometimes', 'required'];

        return [
            'curriculum_lesson_id' => [...$required, 'integer', 'min:1'],
            'topic_id' => 'sometimes|required|integer|min:1',
            'level' => 'sometimes|required|in:تأسيسي,تكميلي,متقدم',
            'title' => 'missing',
            'description' => ['bail', ...$required, 'string', function (string $attribute, string $value, Closure $fail) {
                if (strlen($value) > 65535) {
                    $fail('وصف الدرس أطول من الحد المسموح.');
                }
            }],
            'duration_minutes' => [...$required, 'integer', 'in:30,45,60'],
            'price_credits' => [...$required, 'numeric', 'decimal:0,2', 'min:0.01', 'max:99999999.99'],
            'is_active' => 'prohibited',
            ...self::PROTECTED_FIELDS,
        ];
    }
}
