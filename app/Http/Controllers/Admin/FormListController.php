<?php

namespace App\Http\Controllers\Admin;

use App\Exceptions\RuleViolation;
use App\Http\Requests\Admin\FormListValueRequest;
use App\Services\Audit\AuditLogger;
use App\Support\Lists\FormLists;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Inertia\Inertia;
use Inertia\Response;

/**
 * Settings > Form lists: add, rename (English + Urdu), reorder and switch the values of the admission / enrolment drop-downs on or
 * off. Values are never deleted: a switched-off value leaves the forms, records that use it keep showing it.
 */
class FormListController extends AdminController
{
    public function __construct(private readonly AuditLogger $audit) {}

    public function index(Request $request): Response
    {
        $lists = FormLists::all();
        $current = $request->query('list');
        $current = is_string($current) && isset($lists[$current]) ? $current : 'districts';

        return Inertia::render('Admin/Lists/Index', [
            'lists' => collect($lists)->map(function (array $def, string $key) {
                $counts = FormLists::query($key)->reorder()->toBase()->selectRaw('count(*) AS total, count(CASE WHEN is_active THEN 1 END) AS active')->first();

                return ['key' => $key, 'total' => (int) $counts->total, 'active' => (int) $counts->active, 'urdu' => $def['ur'] !== null]
                    + array_intersect_key($def, array_flip(['add', 'edit', 'toggle', 'extra', 'max']));
            })->values(),
            'current' => $current,
            'rows' => FormLists::query($current)->get()->map(fn (Model $m) => $this->row($current, $m)),
            'options' => ['regions' => FormLists::regions(), 'colors' => FormLists::COLORS],
        ]);
    }

    public function store(FormListValueRequest $request, string $list): RedirectResponse
    {
        $def = FormLists::all()[$list];
        if (! $def['add']) {
            throw new RuleViolation('list_fixed', __('New values cannot be added to this list.'));
        }

        $data = $request->columns();

        DB::transaction(function () use ($def, $list, $data) {
            /** @var Model $model */
            $model = new $def['model'];
            $values = $data + ['sort' => min(32767, 1 + (int) FormLists::query($list)->reorder()->max('sort')), 'is_active' => true];

            if ($def['type'] !== null) {
                $values['type'] = $def['type']->value;
            }
            if (in_array('code', $model->getFillable(), true)) {
                $values['code'] = $this->code($list, (string) $data[$def['en']], $def['type'] === null ? 20 : 30);
            }

            $model->fill($values)->save();
            $this->audit->log('form_list.value_added', $model, ['list' => $list, 'name' => $data[$def['en']], 'new' => $data]);
        });

        return back(303)->with('success', __('Value added.'));
    }

    public function update(FormListValueRequest $request, string $list, string $value): RedirectResponse
    {
        $def = FormLists::all()[$list];
        if (! $def['edit']) {
            throw new RuleViolation('list_fixed', __('The values of this list are fixed.'));
        }

        $model = $this->find($list, $value);
        $data = $request->columns();
        $old = $model->only(array_keys($data));
        $model->fill($data)->save();

        if ($model->wasChanged(array_keys($data))) {
            $this->audit->log('form_list.value_updated', $model, ['list' => $list, 'name' => $data[$def['en']], 'old' => $old, 'new' => $data]);
        }

        return back(303)->with('success', __('Value saved.'));
    }

    public function status(Request $request, string $list, string $value): RedirectResponse
    {
        $def = FormLists::all()[$list] ?? abort(404);
        if (! $def['toggle']) {
            throw new RuleViolation('list_fixed', __('The system needs every value of this list: it cannot be switched off.'));
        }

        $active = (bool) $request->validate(['is_active' => ['required', 'boolean']])['is_active'];
        $model = $this->find($list, $value);
        if (! $active && $model->getAttribute('is_system')) {
            throw new RuleViolation('list_fixed', __('The program uses this value itself: it can be renamed, not switched off.'));
        }

        if ((bool) $model->getAttribute('is_active') !== $active) {
            $model->fill(['is_active' => $active])->save();
            $this->audit->log($active ? 'form_list.value_activated' : 'form_list.value_deactivated', $model, ['list' => $list, 'name' => $model->getAttribute($def['en'])]);
        }

        return back(303)->with('success', $active ? __('Value is offered in the forms again.') : __('Value is no longer offered in the forms. Existing records keep it.'));
    }

    /** The complete new order of one list. */
    public function order(Request $request, string $list): RedirectResponse
    {
        abort_unless(isset(FormLists::all()[$list]), 404);
        $ids = $request->validate(['ids' => ['required', 'array', 'max:2000'], 'ids.*' => ['uuid', 'distinct']])['ids'];

        DB::transaction(function () use ($list, $ids) {
            $rows = FormLists::query($list)->lockForUpdate()->get()->keyBy('id');

            if (count($ids) !== $rows->count() || $rows->keys()->diff($ids)->isNotEmpty()) {
                throw new RuleViolation('list_changed', __('The list was changed in the meantime. Reload the page and try again.'));
            }

            foreach ($ids as $i => $id) {
                if ($rows[$id]->getAttribute('sort') !== $i + 1) {
                    $rows[$id]->fill(['sort' => $i + 1])->save();
                }
            }

            $this->audit->log('form_list.reordered', null, ['list' => $list]);
        });

        return back(303)->with('success', __('Order saved.'));
    }

    private function find(string $list, string $id): Model
    {
        return FormLists::query($list)->whereKey($id)->firstOrFail();
    }

    private function row(string $list, Model $m): array
    {
        $def = FormLists::all()[$list];

        return [
            'id' => $m->getKey(),
            'label_en' => $m->getAttribute($def['en']),
            'label_ur' => $def['ur'] ? $m->getAttribute($def['ur']) : null,
            'extra' => $def['extra'] ? (string) ($m->getRawOriginal($def['extra']) ?? '') : null,
            'is_active' => (bool) $m->getAttribute('is_active'),
            'locked' => ! $def['toggle'] || (bool) $m->getAttribute('is_system'),
        ];
    }

    /** Stable code from the English label, unique in the list ("Walk-in" -> walk_in, walk_in_2 ...). */
    private function code(string $list, string $label, int $max): string
    {
        $base = Str::slug($label, '_');
        if ($base === '' || ! ctype_alpha($base[0])) {
            $base = 'v_'.$base;
        }
        $base = rtrim(substr($base, 0, $max - 4), '_');
        $taken = FormLists::query($list)->reorder()->pluck('code')->flip();

        for ($code = $base, $n = 2; $taken->has($code); $n++) {
            $code = $base.'_'.$n;
        }

        return $code;
    }
}
