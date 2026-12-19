<?php

namespace App\Services\Messaging\Ai;

use App\Exceptions\RuleViolation;
use App\Services\Messaging\MessagingSettings;
use Illuminate\Http\Client\ConnectionException;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Http;

/**
 * Optional DeepSeek assistant (OpenAI-compatible chat completions). Used ONLY to
 *  - draft / translate a reminder or announcement (a human reviews and approves the text; nothing is sent automatically), and
 *  - write a plain-language "insights" paragraph from AGGREGATE dashboard numbers.
 * Off unless DEEPSEEK_API_KEY is set AND the company switched it on (settings `messaging.ai_enabled`). Prompts are PII-scrubbed,
 * limited in size, and counted against a per-company daily call budget. Student names, contacts and CNICs are never sent.
 */
final class AiAssistant
{
    public function __construct(private readonly PiiScrubber $scrubber) {}

    public function keyPresent(): bool
    {
        return (string) config('messaging.ai.api_key') !== '';
    }

    /** Feature visible to this company: key in .env and consent switch on. */
    public function available(?string $companyId = null): bool
    {
        return $this->keyPresent() && (bool) MessagingSettings::get('ai_enabled', false, $companyId);
    }

    /** @param  'reminder'|'announcement'  $kind */
    public function draft(string $kind, string $instruction, string $locale, ?string $companyId = null): string
    {
        $lang = $locale === 'ur' ? 'Urdu (Nastaliq script, polite register)' : 'English';
        $system = "You write short, polite messages for a vocational training institute in Pakistan, to students or their parents. Write in {$lang}. "
            .'Keep it under 60 words, plain text, no emojis. You may use ONLY these placeholders exactly as written: {student_name} {amount} {due_date} {balance} {institute} {branch} {course} {start_date} {message}. '
            ."Never invent facts, amounts or dates. This is a {$kind}.";

        return $this->chat($system, $this->scrubber->scrub($instruction, [], 800), $companyId);
    }

    public function translate(string $text, string $to, ?string $companyId = null): string
    {
        $lang = $to === 'ur' ? 'Urdu (Nastaliq script)' : 'English';

        return $this->chat("Translate the message into {$lang}. Keep every {placeholder} in curly braces unchanged. Output only the translation.", $this->scrubber->scrub($text, [], 1500), $companyId);
    }

    /**
     * Plain-language paragraph about aggregate numbers (no personal data): e.g. ['collected_this_month' => 1200000, 'overdue_total' => 340000,
     * 'new_admissions' => 42, 'attendance_rate' => 91.5]. Only int/float/short-string values are forwarded.
     *
     * @param  array<string, scalar|null>  $metrics
     */
    public function insights(array $metrics, string $locale = 'en', ?string $companyId = null): string
    {
        $clean = [];
        foreach (array_slice($metrics, 0, 40, true) as $k => $v) {
            if (is_numeric($v) || (is_string($v) && mb_strlen($v) <= 40 && ! preg_match('/\d{7,}/', $v))) {
                $clean[preg_replace('/[^a-z0-9_ ]/i', '', (string) $k)] = is_numeric($v) ? $v + 0 : $this->scrubber->scrub($v, [], 40);
            }
        }

        $lang = $locale === 'ur' ? 'Urdu (Nastaliq script)' : 'English';
        $system = "You are an analyst for an institute owner who is not technical. In {$lang}, write ONE short paragraph (max 70 words) explaining what these numbers say and the one thing most worth acting on. "
            .'Use only the given numbers, never guess, no jargon, no bullet points.';

        return $this->chat($system, json_encode($clean, JSON_UNESCAPED_UNICODE) ?: '{}', $companyId);
    }

    private function chat(string $system, string $user, ?string $companyId): string
    {
        $companyId = MessagingSettings::company($companyId);

        if (! $this->available($companyId)) {
            throw RuleViolation::because('ai_unavailable', __('The AI assistant is not switched on.'));
        }

        if (trim($user) === '') {
            throw RuleViolation::because('ai_empty', __('Nothing to work on.'));
        }

        $cfg = (array) config('messaging.ai');
        $limit = min((int) $cfg['daily_calls'], (int) MessagingSettings::get('ai_daily_calls', $cfg['daily_calls'], $companyId));
        $this->spend($companyId, $limit, mb_strlen($system) + mb_strlen($user));

        try {
            $r = Http::withToken((string) $cfg['api_key'])->acceptJson()->asJson()->timeout((int) $cfg['timeout'])
                ->post(rtrim((string) $cfg['base_url'], '/').'/chat/completions', [
                    'model' => $cfg['model'], 'max_tokens' => (int) $cfg['max_tokens'], 'temperature' => 0.4,
                    'messages' => [['role' => 'system', 'content' => $system], ['role' => 'user', 'content' => mb_substr($user, 0, (int) $cfg['max_prompt_chars'])]],
                ]);
        } catch (ConnectionException) {
            throw RuleViolation::because('ai_offline', __('The AI service cannot be reached (offline?). Write the text yourself.'));
        }

        $text = trim((string) $r->json('choices.0.message.content', ''));

        if (! $r->successful() || $text === '') {
            throw RuleViolation::because('ai_failed', __('The AI service did not answer. Try again later.'));
        }

        DB::table('ai_usage')->where('company_id', $companyId)->where('day', now()->toDateString())->increment('chars_out', mb_strlen($text));

        return $text;
    }

    /** Atomically take one call from today's budget. */
    private function spend(string $companyId, int $limit, int $chars): void
    {
        $day = now()->toDateString();
        DB::statement('INSERT INTO ai_usage (company_id, day, calls, chars_in, updated_at) VALUES (?, ?, 0, 0, now()) ON CONFLICT (company_id, day) DO NOTHING', [$companyId, $day]);
        $ok = DB::table('ai_usage')->where('company_id', $companyId)->where('day', $day)->where('calls', '<', $limit)
            ->update(['calls' => DB::raw('calls + 1'), 'chars_in' => DB::raw('chars_in + '.(int) $chars), 'updated_at' => now()]);

        if ($ok === 0) {
            throw RuleViolation::because('ai_budget', __('Today\'s AI limit is used up. Try again tomorrow.'));
        }
    }

    /** @return array{calls: int, limit: int} */
    public function usage(?string $companyId = null): array
    {
        $companyId = MessagingSettings::company($companyId);
        $cfg = (array) config('messaging.ai');

        return ['calls' => (int) DB::table('ai_usage')->where('company_id', $companyId)->where('day', now()->toDateString())->value('calls'),
            'limit' => min((int) $cfg['daily_calls'], (int) MessagingSettings::get('ai_daily_calls', $cfg['daily_calls'], $companyId))];
    }
}
