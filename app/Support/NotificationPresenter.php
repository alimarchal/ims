<?php

namespace App\Support;

use Carbon\CarbonImmutable;

/** Shapes a `notifications` row for the UI (bell, page, stream). */
final class NotificationPresenter
{
    /** @return array{id: string, level: string, title: array<string, string>, body: array<string, string>, url: ?string, icon: ?string, branch_id: ?string, read_at: ?string, created_at: string} */
    public static function row(object $row): array
    {
        $data = json_decode((string) $row->data, true) ?: [];

        return [
            'id' => $row->id,
            'level' => $row->level,
            'title' => $data['title'] ?? ['en' => ''],
            'body' => $data['body'] ?? ['en' => ''],
            'url' => $data['url'] ?? null,
            'icon' => $data['icon'] ?? null,
            'branch_id' => $row->branch_id,
            'read_at' => $row->read_at ? CarbonImmutable::parse($row->read_at)->toIso8601String() : null,
            'created_at' => CarbonImmutable::parse($row->created_at)->toIso8601String(),
        ];
    }
}
