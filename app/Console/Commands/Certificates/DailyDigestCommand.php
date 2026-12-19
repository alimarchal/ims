<?php

namespace App\Console\Commands\Certificates;

use App\Mail\Certificates\DailyDigestMail;
use App\Models\Certificate\CertificateIssue;
use App\Models\Company;
use App\Models\Platform\Setting;
use App\Services\Certificates\CertificateSettings;
use App\Support\Tenancy\CurrentTenant;
use Carbon\CarbonImmutable;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\Mail;

/** Mails every institute the list of certificates issued today. Recipients come from settings only (none hard-coded). */
class DailyDigestCommand extends Command
{
    protected $signature = 'ims:certificates:daily-digest {--date= : Y-m-d, default today in the institute time zone} {--company= : only this company uuid} {--dry-run : list what would be sent} {--even-if-empty : also send when nothing was issued}';

    protected $description = 'E-mail the certificates issued today to the configured recipients';

    public function handle(CurrentTenant $tenant): int
    {
        $companies = $tenant->withoutTenancy(fn () => Company::query()->where('is_active', true)
            ->when($this->option('company'), fn ($q, $id) => $q->whereKey($id))->get());
        $sent = 0;

        foreach ($companies as $company) {
            $sent += (int) $tenant->runAs($company->id, null, fn () => $this->digestFor($company));
        }

        $this->info($sent.' digest(s) '.($this->option('dry-run') ? 'would be sent.' : 'sent.'));

        return self::SUCCESS;
    }

    private function digestFor(Company $company): bool
    {
        $recipients = (new CertificateSettings($company->id))->digestRecipients();

        if ($recipients === []) {
            return false;
        }

        $tz = (string) Setting::lookup('locale.timezone', $company->timezone ?: config('app.timezone'), $company->id);
        $date = $this->option('date') ?: CarbonImmutable::now($tz)->toDateString();

        $rows = CertificateIssue::query()->whereDate('issued_on', $date)->with(['issuer:id,name', 'branch:id,name'])->orderBy('serial')->get()
            ->map(fn (CertificateIssue $i) => [
                'serial' => $i->serial,
                'holder' => $i->snapshot['holder_name'] ?? '',
                'program' => $i->snapshot['program_name'] ?? '',
                'branch' => $i->branch?->name,
                'grade' => $i->grade,
                'issued_by' => $i->issuer?->name,
                'revoked' => $i->revoked_at !== null,
            ])->all();

        if ($rows === [] && ! $this->option('even-if-empty')) {
            return false;
        }

        if ($this->option('dry-run')) {
            $this->line($company->name.': '.count($rows).' certificate(s) to '.implode(', ', $recipients));

            return true;
        }

        Mail::to($recipients)->send(new DailyDigestMail($company->name, $date, $rows));

        return true;
    }
}
