<?php

namespace App\Http\Controllers\Catalog;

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
            'list' => $list->build($date, $this->tenant()->branchId()),
            'branch' => $this->tenant()->branchId() === null ? null : $request->attributes->get('branch_name'),
        ]);
    }
}
