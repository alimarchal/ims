<?php

namespace App\Http\Controllers\Admin;

use Illuminate\Http\Request;
use Inertia\Inertia;
use Inertia\Response;

/** Fallback landing page (`dashboard`) until the dashboard module registers its own route. */
class HomeController extends AdminController
{
    public function __invoke(Request $request): Response
    {
        return Inertia::render('Admin/Home');
    }
}
