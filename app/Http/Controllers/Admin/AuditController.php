<?php

namespace App\Http\Controllers\Admin;

use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Inertia\Inertia;
use Inertia\Response;

/** Audit log of the current institute (branch-locked users see their branches' entries and company-level ones). */
class AuditController extends AdminController
{
    public function index(Request $request): Response
    {
        $user = $request->user();
        $event = trim((string) $request->query('event', ''));

        $entries = DB::table('activity_log as a')->forCompany()
            ->leftJoin('users as u', fn ($j) => $j->on(DB::raw('u.id::text'), '=', 'a.causer_id')->where('a.causer_type', $user->getMorphClass()))
            ->when(! $user->can('branches.view_all'), fn ($q) => $q->where(fn ($w) => $w->whereNull('a.branch_id')->orWhereIn('a.branch_id', $this->tenant()->accessibleBranchIds($user))))
            ->when($event !== '', fn ($q) => $q->where('a.event', 'like', str_replace(['%', '_'], ['\%', '\_'], $event).'%'))
            ->orderByDesc('a.id')
            ->select(['a.id', 'a.event', 'a.description', 'a.subject_type', 'a.subject_id', 'a.properties', 'a.ip_address', 'a.created_at', 'u.name as causer_name'])
            ->simplePaginate($this->perPage($request))
            ->withQueryString();

        $rows = collect($entries->items())->map(fn ($r) => [
            'id' => $r->id,
            'event' => $r->event,
            'description' => $r->description,
            'subject_type' => $r->subject_type ? class_basename($r->subject_type) : null,
            'subject_id' => $r->subject_id,
            'properties' => json_decode((string) $r->properties, true),
            'ip_address' => $r->ip_address,
            'causer_name' => $r->causer_name,
            'created_at' => $r->created_at,
        ])->all();

        return Inertia::render('Admin/Audit/Index', [
            'entries' => ['data' => $rows, 'page' => $entries->currentPage(), 'has_more' => $entries->hasMorePages()],
            'filters' => ['event' => $event],
        ]);
    }
}
