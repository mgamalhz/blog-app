<?php

namespace App\Http\Requests;

use Illuminate\Contracts\Validation\ValidationRule;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

class IndexPostRequest extends FormRequest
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
            'category_id' => [
                'nullable',
                'integer',
                'exists:categories,id',
            ],
            'author_id' => [
                'nullable',
                'integer',
                'exists:users,id',
            ],
            'search' => [
                'nullable',
                'string',
                'max:100',
            ],
            'sort' => [
                'nullable',
                Rule::in(['created_at', 'title']),
            ],
            'direction' => [
                'nullable',
                'in:asc,desc',
            ],
        ];
    }

    /**
     * Document query parameters for Scribe.
     *
     * @return array<string, array<string, mixed>>
     */
    public function queryParameters(): array
    {
        return [
            'search' => [
                'description' => 'Filter posts by keyword in title or body.',
                'example' => 'Laravel',
            ],
            'category_id' => [
                'description' => 'Filter posts by category ID.',
                'example' => 1,
            ],
            'author_id' => [
                'description' => 'Filter posts by author ID.',
                'example' => 1,
            ],
            'sort' => [
                'description' => 'Field to sort results by (`created_at` or `title`).',
                'example' => 'created_at',
            ],
            'direction' => [
                'description' => 'Sort order direction (`asc` or `desc`).',
                'example' => 'desc',
            ],
        ];
    }
}
