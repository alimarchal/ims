<?php

namespace App\Http\Controllers\Catalog;

use App\Enums\CourseCategory;
use App\Enums\ProgramKind;
use App\Services\Catalog\PriceList;
use Illuminate\Http\Request;
use Inertia\Inertia;
use Inertia\Response;

/** Read-only, printable fee list (A4, black and white friendly). */
class PriceListController extends CatalogController
{
    public function index(Request $request, PriceList $list): Response
    {
        $date = $request->validate(['date' => ['nullable', 'date_format:Y-m-d']])['date'] ?? today()->toDateString();

        return Inertia::render('Catalog/Fees/PriceList', [
            'categories' => array_map(fn ($c) => ['value' => $c->value, 'label' => $c->label()], CourseCategory::cases()),
            'program_kinds' => ProgramKind::values(),
            'list' => $list->build($date, $this->tenant()->branchId()),
        ]);
    }
}
