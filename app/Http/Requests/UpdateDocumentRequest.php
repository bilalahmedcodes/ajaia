<?php

namespace App\Http\Requests;

use Illuminate\Foundation\Http\FormRequest;

class UpdateDocumentRequest extends FormRequest
{
    public function authorize(): bool
    {
        return $this->user()->can('update', $this->route('document'));
    }

    public function rules(): array
    {
        return [
            'version' => ['required', 'integer', 'min:1'],
            'title' => ['sometimes', 'required', 'string', 'max:255', 'not_regex:/^\s*$/'],
            // ~1 MB of HTML is far beyond a normal doc; guards against abuse.
            'content' => ['sometimes', 'nullable', 'string', 'max:1000000'],
        ];
    }

    public function messages(): array
    {
        return [
            'title.required' => 'Title cannot be empty.',
            'title.not_regex' => 'Title cannot be empty.',
            'content.max' => 'This document is too large to save (limit is about 1 MB).',
        ];
    }
}
