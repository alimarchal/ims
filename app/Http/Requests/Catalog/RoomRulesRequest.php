<?php

namespace App\Http\Requests\Catalog;

use App\Enums\CourseCategory;
use App\Enums\RoomKind;
use Illuminate\Validation\Rule;

class RoomRulesRequest extends CatalogRequest
{
    public function rules(): array
    {
        return [
            'rules' => ['present', 'array'],
            'rules.*' => ['array', 'max:'.count(RoomKind::cases())],
            'rules.*.*' => ['string', Rule::in(RoomKind::values())],
        ];
    }

    /** @return array<string, list<string>> */
    public function rulesByCategory(): array
    {
        $out = [];
        foreach ((array) $this->validated('rules') as $category => $kinds) {
            abort_unless(in_array($category, CourseCategory::values(), true), 422);
            if ($kinds !== []) {
                $out[$category] = array_values($kinds);
            }
        }

        return $out;
    }
}
