<?php

namespace App\Http\Controllers\Catalog;

use App\Services\Catalog\SetupChecklist;
use Illuminate\Http\Request;
use Inertia\Inertia;
use Inertia\Response;

/** Home of the academics area: the "Setup checklist" a new institute works through. */
class AcademicsController extends CatalogController
{
    public function index(Request $request, SetupChecklist $checklist): Response
    {
        $permissions = $request->user();
        $steps = array_map(fn ($s) => $s + ['allowed' => $permissions->can($s['permission'])], $checklist->steps());
        $required = array_filter($steps, fn ($s) => ! $s['optional']);

        return Inertia::render('Catalog/Home', [
            'steps' => $steps,
            'progress' => ['done' => count(array_filter($required, fn ($s) => $s['done'])), 'total' => count($required)],
            'branch_id' => $this->tenant()->branchId(),
        ]);
    }
}
