<?php

namespace App\Http\Requests\Api\Admin\Topic;

use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

class UpdateTopicRequest extends FormRequest
{
    public function authorize(): bool
    {
        return true;
    }

    public function rules(): array
    {
        return [
            'name' => [
                'sometimes',
                'required',
                'string',
                'max:100',
                Rule::unique('topics', 'name')
                    ->ignore($this->route('topic')),
            ],
            'description' => 'sometimes|nullable|string',
            'level' => 'sometimes|required|in:تأسيسي,تكميلي,متقدم',
            'is_active' => 'sometimes|boolean',
        ];
    }
}
