<?php

namespace App\Http\Requests\Catalog;

class ProgramCoursesRequest extends CatalogRequest
{
    public function rules(): array
    {
        return [
            'course_ids' => ['present', 'array', 'max:60'],
            'course_ids.*' => ['uuid', 'distinct', $this->existsInCompany('courses')],
        ];
    }
}
