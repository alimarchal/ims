<?php

namespace App\Services\Promotions;

use App\Models\Crm\Lead;
use App\Models\Crm\MarketingContact;
use App\Models\Student\ContactPoint;
use App\Models\Student\Student;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;

/**
 * Finds people an offer can be sent to (students, inquiries, marketing contacts) through the tenant-scoped models, so the
 * signed-in user's branch limits apply, and says which channels each person has agreed to.
 */
final class Recipients
{
    public const TYPES = ['student', 'lead', 'contact'];

    /**
     * @param  list<array{type: string, id: string}>  $refs
     * @return list<array{type: string, id: string, name: string, branch_id: ?string, channels: array<string, bool>, models: Model}>
     */
    public static function load(array $refs): array
    {
        $out = [];
        $byType = [];
        foreach ($refs as $r) {
            if (in_array($r['type'] ?? null, self::TYPES, true) && Str::isUuid((string) ($r['id'] ?? ''))) {
                $byType[$r['type']][] = $r['id'];
            }
        }

        if (isset($byType['student'])) {
            $students = Student::query()->whereIn('id', $byType['student'])->get(['id', 'company_id', 'branch_id', 'first_name', 'last_name']);
            $consent = self::studentConsent($students->pluck('id')->all());
            foreach ($students as $s) {
                $out[] = ['type' => 'student', 'id' => $s->id, 'name' => trim($s->first_name.' '.$s->last_name), 'branch_id' => $s->branch_id, 'channels' => $consent[$s->id] ?? self::none(), 'model' => $s];
            }
        }
        if (isset($byType['lead'])) {
            foreach (Lead::query()->whereIn('id', $byType['lead'])->get() as $l) {
                $ok = $l->opted_out_at === null;
                $out[] = ['type' => 'lead', 'id' => $l->id, 'name' => $l->name, 'branch_id' => $l->branch_id, 'model' => $l, 'channels' => [
                    'whatsapp' => $ok && $l->consent_whatsapp && $l->phone !== null, 'sms' => $ok && $l->consent_sms && $l->phone !== null, 'email' => $ok && $l->consent_email && $l->email !== null]];
            }
        }
        if (isset($byType['contact'])) {
            foreach (MarketingContact::query()->whereIn('id', $byType['contact'])->get() as $c) {
                $ok = $c->opted_out_at === null;
                $out[] = ['type' => 'contact', 'id' => $c->id, 'name' => $c->name, 'branch_id' => $c->branch_id, 'model' => $c, 'channels' => [
                    'whatsapp' => $ok && $c->whatsapp_consent && $c->phone !== null, 'sms' => $ok && $c->sms_consent && $c->phone !== null, 'email' => $ok && $c->email_consent && $c->email !== null]];
            }
        }

        return $out;
    }

    /** @return array<string, bool> */
    public static function none(): array
    {
        return ['whatsapp' => false, 'sms' => false, 'email' => false];
    }

    /**
     * A student is reachable on a channel when they, or a guardian, have an active contact point with that opt-in (the rule Messenger applies).
     *
     * @param  list<string>  $ids
     * @return array<string, array<string, bool>>
     */
    private static function studentConsent(array $ids): array
    {
        if ($ids === []) {
            return [];
        }
        $own = ContactPoint::query()->whereIn('student_id', $ids)->where('is_active', true)->get(['student_id', 'kind', 'sms_opt_in', 'whatsapp_opt_in', 'email_opt_in']);
        $guardians = DB::table('student_guardians')->forCompany()->whereIn('student_id', $ids)->get(['student_id', 'guardian_id']);
        $gContacts = $guardians->isEmpty() ? collect() : ContactPoint::query()->whereIn('guardian_id', $guardians->pluck('guardian_id'))->where('is_active', true)->get(['guardian_id', 'kind', 'sms_opt_in', 'whatsapp_opt_in', 'email_opt_in']);
        $gByStudent = $guardians->groupBy('student_id');

        $result = [];
        foreach ($ids as $id) {
            $points = $own->where('student_id', $id)->all();
            foreach ($gByStudent->get($id, collect()) as $g) {
                $points = array_merge($points, $gContacts->where('guardian_id', $g->guardian_id)->all());
            }
            $flag = fn (string $kind, string $col) => collect($points)->contains(fn ($p) => $p->kind->value === $kind && $p->{$col});
            $result[$id] = ['whatsapp' => $flag('mobile', 'whatsapp_opt_in'), 'sms' => $flag('mobile', 'sms_opt_in'), 'email' => $flag('email', 'email_opt_in')];
        }

        return $result;
    }
}
