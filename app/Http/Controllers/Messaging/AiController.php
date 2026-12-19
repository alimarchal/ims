<?php

namespace App\Http\Controllers\Messaging;

use App\Http\Controllers\Controller;
use App\Services\Messaging\Ai\AiAssistant;
use App\Services\Messaging\TemplateDefaults;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;

/** Optional AI helpers. Output is only ever a suggestion for a human to read, edit and approve. */
class AiController extends Controller
{
    public function __construct(private readonly AiAssistant $ai) {}

    public function status(): JsonResponse
    {
        return response()->json(['available' => $this->ai->available(), 'usage' => $this->ai->keyPresent() ? $this->ai->usage() : null]);
    }

    public function draft(Request $request): JsonResponse
    {
        $d = $request->validate(['kind' => ['required', Rule::in(['reminder', 'announcement'])], 'instruction' => ['required', 'string', 'min:5', 'max:600'], 'locale' => ['required', Rule::in(['en', 'ur'])]]);

        return response()->json(['text' => $this->clean($this->ai->draft($d['kind'], $d['instruction'], $d['locale']))]);
    }

    public function translate(Request $request): JsonResponse
    {
        $d = $request->validate(['text' => ['required', 'string', 'min:2', 'max:900'], 'to' => ['required', Rule::in(['en', 'ur'])]]);

        return response()->json(['text' => $this->clean($this->ai->translate($d['text'], $d['to']))]);
    }

    /** Aggregate numbers only (the dashboard module posts its KPI values). */
    public function insights(Request $request): JsonResponse
    {
        $d = $request->validate(['metrics' => ['required', 'array', 'min:1', 'max:40'], 'metrics.*' => ['nullable'], 'locale' => ['nullable', Rule::in(['en', 'ur'])]]);

        return response()->json(['text' => $this->ai->insights($d['metrics'], $d['locale'] ?? 'en')]);
    }

    /** Placeholders the model invented are removed so a draft can never render a broken message. */
    private function clean(string $text): string
    {
        $known = array_keys(TemplateDefaults::PLACEHOLDERS);

        return preg_replace_callback('/\{([a-z_]+)\}/', fn ($m) => in_array($m[1], $known, true) ? $m[0] : '', $text) ?? $text;
    }
}
