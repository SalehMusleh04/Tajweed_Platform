<?php

namespace App\Http\Requests\Api\Admin\Topic;

use Illuminate\Foundation\Http\FormRequest;

class StoreTopicRequest extends FormRequest
{
    public function authorize(): bool
    {
        return true;
    }

    public function rules(): array
    {
        return [
            'name' => 'required|string|max:100|unique:topics,name',
            'description' => 'nullable|string',
            'level' => 'required|in:تأسيسي,تكميلي,متقدم',
            'is_active' => 'sometimes|boolean',
        ];
    }
}
