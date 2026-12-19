<?php

namespace App\Services\Certificates;

use App\Models\Certificate\CertificateTemplate;

/** Keeps the company's certificate_templates rows in step with the twelve shipped designs (rows are what issues reference). */
final class TemplateRegistry
{
    /** Row for a template key (created on first use). */
    public function ensure(string $key): CertificateTemplate
    {
        $tpl = CertificateTemplates::get($key);

        $row = CertificateTemplate::query()->where('key', $key)->first();

        if ($row !== null) {
            return $row;
        }

        $row = new CertificateTemplate;
        $row->forceFill([
            'key' => $key,
            'name' => $tpl['name'],
            'orientation' => $tpl['orientation'],
            'layout_view' => $tpl['view'],
            'accent_primary' => strtoupper($tpl['palette']['primary'] ?? '#000000'),
            'accent_secondary' => strtoupper($tpl['palette']['secondary'] ?? '#000000'),
            'logo_placement' => 'center',
            'is_bw_friendly' => $key === 'monochrome_print' || $key === 'modern_minimal' || $key === 'simple_letterhead',
            'sort' => (int) array_search($key, CertificateTemplates::keys(), true),
            'is_active' => true,
        ])->save();

        return $row;
    }
}
