<?php

namespace App\Http\Controllers;

use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\BinaryFileResponse;

/**
 * The help inside the app: files built from the user guide (scripts/guide/build_help.py), for signed-in users only.
 */
class HelpController extends Controller
{
    private const MANUALS = ['en' => 'IMS-User-Manual-English.pdf', 'ur' => 'IMS-User-Manual-Urdu.pdf'];

    public function topics(Request $request): BinaryFileResponse
    {
        return $this->file(resource_path("help/{$this->lang($request)}.json"), 'no-cache', ['Content-Type' => 'application/json']);
    }

    public function picture(Request $request): BinaryFileResponse
    {
        $id = $request->validate(['id' => ['required', 'string', 'regex:/^[a-z0-9-]+\z/']])['id'];

        // the address carries a hash of the picture (v=...), so the browser may keep it
        return $this->file(resource_path("help/pictures/{$id}.webp"), 'max-age=31536000, immutable', ['Content-Type' => 'image/webp']);
    }

    public function manual(Request $request): BinaryFileResponse
    {
        $name = self::MANUALS[$this->lang($request)];

        return $this->file(base_path("docs/guides/client/{$name}"), 'no-cache', ['Content-Disposition' => "inline; filename=\"{$name}\""]);
    }

    private function lang(Request $request): string
    {
        return $request->query('lang') === 'ur' ? 'ur' : 'en';
    }

    /** @param array<string, string> $headers */
    private function file(string $path, string $cache, array $headers): BinaryFileResponse
    {
        abort_unless(is_file($path), 404);
        $response = response()->file($path, $headers + ['Cache-Control' => "private, {$cache}"]);
        $response->setAutoEtag();
        $response->isNotModified(request());

        return $response;
    }
}
