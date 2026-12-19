<?php

namespace App\Http\Requests\Messaging;

use App\Services\Messaging\TemplateRenderer;
use Illuminate\Foundation\Http\FormRequest;

class TemplateRequest extends FormRequest
{
    public function authorize(): bool
    {
        return $this->user()?->can('messages.templates') ?? false;
    }

    public function rules(): array
    {
        return [
            'subject' => ['nullable', 'string', 'max:200'],
            'body' => ['required', 'string', 'min:1', 'max:1000'],
            'is_active' => ['required', 'boolean'],
        ];
    }

    public function after(): array
    {
        return [function ($v) {
            foreach (['subject', 'body'] as $f) {
                $unknown = TemplateRenderer::unknown((string) $this->input($f));

                if ($unknown !== []) {
                    $v->errors()->add($f, __('Unknown placeholder: {:p}', ['p' => implode('}, {', $unknown)]));
                }
            }
        }];
    }
}
