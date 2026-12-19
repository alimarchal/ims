<?php

namespace App\Console\Commands;

use App\Services\Certificates\CertificatePreview;
use App\Services\Certificates\CertificateTemplates;
use Illuminate\Console\Command;

class CertificatePreviewCommand extends Command
{
    protected $signature = 'ims:certificate:preview {template? : template key (default: all)} {--locale=en : en|ur|bilingual} {--bw : render the black and white variant}';

    protected $description = 'Render sample certificate PDFs and PNG thumbnails to storage/app/previews';

    public function handle(CertificatePreview $preview): int
    {
        $key = $this->argument('template');

        if ($key !== null && ! CertificateTemplates::exists($key)) {
            $this->error("Unknown template [{$key}]. Available: ".implode(', ', CertificateTemplates::keys()));

            return self::FAILURE;
        }

        if (! CertificatePreview::hasPdftoppm()) {
            $this->warn('pdftoppm not found: PNG thumbnails skipped (install poppler-utils). PDFs are still written.');
        }

        foreach ($preview->generate($key, (string) $this->option('locale'), (bool) $this->option('bw')) as $k => $r) {
            $this->line(sprintf('%-24s %s%s', $k, $r['pdf'], $r['thumbnail'] ? '  +  '.basename($r['thumbnail']) : ''));
        }

        return self::SUCCESS;
    }
}
