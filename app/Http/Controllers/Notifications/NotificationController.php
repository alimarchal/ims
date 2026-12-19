<?php

namespace App\Http\Controllers\Notifications;

use App\Http\Controllers\Controller;
use App\Models\Notifications\UserNotificationPreference;
use App\Models\User;
use App\Notifications\ImsNotification;
use App\Services\Notifications\Notifier;
use App\Support\NotificationPresenter;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Inertia\Inertia;
use Inertia\Response;

/** The signed-in user's own notifications. No permission: every row is filtered by notifiable user AND company. */
class NotificationController extends Controller
{
    public function __construct(private readonly Notifier $notifier) {}

    /** Inertia page for browsers, JSON ({data, meta, unread, preferences}) for fetch() with `Accept: application/json`. */
    public function index(Request $request): Response|JsonResponse
    {
        $user = $this->user($request);
        $payload = $this->page($request, $user);

        if ($request->expectsJson() && ! $request->header('X-Inertia')) {
            return response()->json($payload + ['preferences' => UserNotificationPreference::forUser($user)]);
        }

        return Inertia::render('Notifications/Index', $payload + ['filters' => ['level' => $request->query('level'), 'unread' => $request->boolean('unread')]]);
    }

    public function settings(Request $request): Response
    {
        return Inertia::render('Notifications/Settings', ['preferences' => UserNotificationPreference::forUser($this->user($request))]);
    }

    public function read(Request $request, string $notification): JsonResponse
    {
        $user = $this->user($request);
        $updated = $this->notifier->inbox($user)->where('id', $notification)->whereNull('read_at')->update(['read_at' => now(), 'updated_at' => now()]);

        abort_if($updated === 0 && ! $this->notifier->inbox($user)->where('id', $notification)->exists(), 404);

        return response()->json(['unread' => $this->unread($user)]);
    }

    public function readAll(Request $request): JsonResponse
    {
        $user = $this->user($request);
        $this->notifier->inbox($user)->whereNull('read_at')->update(['read_at' => now(), 'updated_at' => now()]);

        return response()->json(['unread' => 0]);
    }

    public function destroy(Request $request, string $notification): JsonResponse
    {
        $user = $this->user($request);
        abort_if($this->notifier->inbox($user)->where('id', $notification)->delete() === 0, 404);

        return response()->json(['unread' => $this->unread($user)]);
    }

    private function user(Request $request): User
    {
        $user = $request->user();
        abort_unless($user instanceof User, 401);

        return $user;
    }

    private function unread(User $user): int
    {
        return $this->notifier->inbox($user)->whereNull('read_at')->count();
    }

    /** @return array{data: list<array<string, mixed>>, meta: array<string, int|null>, unread: int} */
    private function page(Request $request, User $user): array
    {
        $level = $request->query('level');
        $perPage = min(max($request->integer('per_page', 15), 1), 50);
        $query = $this->notifier->inbox($user)->when(is_string($level) && in_array($level, ImsNotification::LEVELS, true), fn ($q) => $q->where('level', $level))
            ->when($request->boolean('unread'), fn ($q) => $q->whereNull('read_at'))
            ->orderByDesc('created_at')->orderByDesc('id');

        $p = $query->paginate($perPage)->withQueryString();

        return [
            'data' => collect($p->items())->map(fn ($r) => NotificationPresenter::row($r))->all(),
            'meta' => ['current_page' => $p->currentPage(), 'last_page' => $p->lastPage(), 'per_page' => $p->perPage(), 'total' => $p->total(), 'from' => $p->firstItem(), 'to' => $p->lastItem()],
            'unread' => $this->unread($user),
        ];
    }
}
