<?php

namespace App\Http\Requests\Api\Admin;

use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

class SaveCurriculumLessonRequest extends FormRequest
{
    public function rules(): array
    {
        $lesson = $this->route('curriculumLesson');
        $topicId = $this->integer('topic_id', $this->route('topic')->id);
        $title = Rule::unique('curriculum_lessons')->where('topic_id', $topicId);

        return [
            'title' => [...($lesson ? ['sometimes'] : []), 'required', 'string', 'max:255', $lesson ? $title->ignore($lesson) : $title],
            'topic_id' => $lesson ? 'sometimes|required|integer|exists:topics,id' : 'missing',
            'is_active' => 'sometimes|required|boolean',
        ];
    }
}
