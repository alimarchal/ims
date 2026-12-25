<?php

namespace App\Http\Requests\Admin;

use App\Support\Lists\FormLists;
use Closure;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

/** One value of a form list: English label (unique in the list, case-insensitive), Urdu label, and the region / colour where the list has one. */
class FormListValueRequest extends FormRequest
{
    public function authorize(): bool
    {
        return true; // route middleware: settings.manage
    }

    protected function prepareForValidation(): void
    {
        $clean = fn (string $key) => is_string($this->input($key)) ? trim((string) preg_replace('/\s+/u', ' ', $this->input($key))) : $this->input($key);
        $this->merge(['label_en' => $clean('label_en'), 'label_ur' => $clean('label_ur') ?: null]);
    }

    public function rules(): array
    {
        $def = $this->definition();

        return [
            'label_en' => ['required', 'string', 'max:'.$def['max'], function (string $attribute, mixed $value, Closure $fail) use ($def): void {
                $taken = is_string($value) && FormLists::query((string) $this->route('list'))->reorder()
                    ->whereRaw("lower({$def['en']}) = lower(?)", [$value])
                    ->when($this->route('value'), fn ($q, $id) => $q->whereKeyNot($id))->exists();
                if ($taken) {
                    $fail(__('This value is already in the list.'));
                }
            }],
            'label_ur' => ['nullable', 'string', 'max:'.$def['max']],
            'extra' => match ($def['extra']) {
                'region' => ['required', Rule::in(FormLists::regions())],
                'color' => ['required', Rule::in(FormLists::COLORS)],
                'is_required' => ['required', 'boolean'],
                default => ['nullable'],
            },
        ];
    }

    /** Validated input as table columns. */
    public function columns(): array
    {
        $def = $this->definition();
        $data = $this->validated();

        return [$def['en'] => $data['label_en']]
            + ($def['ur'] ? [$def['ur'] => $data['label_ur'] ?? null] : [])
            + ($def['extra'] ? [$def['extra'] => $def['extra'] === 'is_required' ? (bool) $data['extra'] : $data['extra']] : []);
    }

    private function definition(): array
    {
        return FormLists::all()[(string) $this->route('list')] ?? abort(404);
    }
}
