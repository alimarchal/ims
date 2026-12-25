<?php

namespace App\Http\Requests\Catalog;

use App\Enums\RoomKind;
use App\Models\Academic\Room;
use App\Support\Tenancy\CurrentTenant;
use Closure;
use Illuminate\Validation\Rule;

class RoomRequest extends CatalogRequest
{
    public function rules(): array
    {
        return [
            'name' => ['required', 'string', 'max:60', function (string $attribute, mixed $value, Closure $fail): void {
                /** @var Room|null $room */
                $room = $this->route('room');
                $taken = is_string($value) && Room::query()->where('branch_id', $room?->branch_id ?? app(CurrentTenant::class)->branchId())
                    ->whereRaw('lower(name) = lower(?)', [$value])->when($room, fn ($q) => $q->whereKeyNot($room->id))->exists();
                if ($taken) {
                    $fail(__('This branch already has a room with this name (it may be switched off).'));
                }
            }],
            'kind' => ['required', Rule::in(RoomKind::values())],
            'capacity' => ['required', 'integer', 'between:1,500'],
            'equipment_notes' => ['nullable', 'string', 'max:500'],
            'is_active' => ['sometimes', 'boolean'],
        ];
    }
}
