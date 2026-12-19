<?php

namespace App\Http\Controllers\Notifications;

use App\Http\Controllers\Controller;
use App\Http\Requests\Notifications\UpdatePreferencesRequest;
use App\Models\Notifications\UserNotificationPreference;
use App\Models\User;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

class PreferenceController extends Controller
{
    public function show(Request $request): JsonResponse
    {
        return response()->json(UserNotificationPreference::forUser($this->user($request)));
    }

    public function update(UpdatePreferencesRequest $request): JsonResponse
    {
        $user = $this->user($request);
        $data = $request->validated();
        if (isset($data['muted_levels'])) {
            $data['muted_levels'] = array_values($data['muted_levels']);
        }

        $row = UserNotificationPreference::query()->find($user->id) ?? (new UserNotificationPreference)->forceFill(['user_id' => $user->id] + UserNotificationPreference::DEFAULTS);
        $row->fill($data)->save();

        return response()->json(UserNotificationPreference::forUser($user));
    }

    private function user(Request $request): User
    {
        $user = $request->user();
        abort_unless($user instanceof User, 401);

        return $user;
    }
}
