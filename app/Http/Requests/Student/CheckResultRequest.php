<?php

namespace App\Http\Requests\Student;

use Illuminate\Foundation\Http\FormRequest;

class CheckResultRequest extends FormRequest
{
    public function authorize(): bool
    {
        return true;
    }

    /**
     * @return array<string, array<int, string>>
     */
    public function rules(): array
    {
        return [
            'exam_number' => ['required', 'string', 'max:100'],
            'pin' => ['required', 'string', 'max:20'],
            'exam_diet_id' => ['nullable', 'integer', 'exists:exam_diets,id'],
        ];
    }
}
