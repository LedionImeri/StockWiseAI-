<?php
declare(strict_types=1);

/**
 * xAI Grok API client using PHP cURL. The API key is read on the server and never sent to the browser.
 *
 * Uses the Responses API documented at docs.grok.com (POST {base}/responses with model, instructions, input,
 * max_output_tokens). If an endpoint returns 404 it falls back to the OpenAI-compatible /chat/completions.
 * If the configured model is not available for the key, the fallback models from config are tried in order.
 */
final class GrokClient
{
    private string $apiKey;
    private string $baseUrl;
    private string $model;

    public function __construct(?string $apiKey = null, ?string $model = null)
    {
        $this->apiKey = trim((string) ($apiKey ?? config('grok.api_key')));
        $this->baseUrl = rtrim((string) config('grok.base_url'), '/');
        $this->model = $model ?? (string) config('grok.model');
    }

    public static function isConfigured(): bool
    {
        $k = trim((string) config('grok.api_key'));
        return $k !== '' && !str_contains($k, 'REPLACE_WITH');
    }

    /** Masked key for display, e.g. xai-…9f3c */
    public static function maskedKey(): string
    {
        $k = trim((string) config('grok.api_key'));
        return $k === '' ? '' : substr($k, 0, 4) . '…' . substr($k, -4);
    }

    /**
     * @param string $instructions system prompt
     * @param array<int,array{role:string,content:string}> $messages conversation (user/assistant)
     * @return array{content:string, model:string, prompt_tokens:?int, completion_tokens:?int, duration_ms:int}
     */
    public function chat(string $instructions, array $messages, array $options = []): array
    {
        if ($this->apiKey === '' || str_contains($this->apiKey, 'REPLACE_WITH')) {
            throw new GrokException('The Grok API key is not configured. Add it to app/config/config.local.php (see README).', 0);
        }
        $models = array_values(array_unique(array_merge([$this->model], (array) config('grok.fallback_models', []))));
        $lastError = null;
        foreach ($models as $model) {
            try {
                return $this->callResponses($model, $instructions, $messages, $options);
            } catch (GrokException $e) {
                $lastError = $e;
                if ($e->status === 404 && $e->endpointMissing) {
                    return $this->callChatCompletions($model, $instructions, $messages, $options);
                }
                if (!$e->isModelError()) {
                    throw $e;
                }
                app_log('warning', 'Grok model unavailable, trying next', ['model' => $model, 'error' => $e->getMessage()]);
            }
        }
        throw $lastError ?? new GrokException('No Grok model is available for this API key.', 0);
    }

    /** Lists model ids available to the key (used by the settings page connection test). */
    public function listModels(): array
    {
        $res = $this->request('GET', '/models');
        return array_values(array_filter(array_map(static fn($m) => $m['id'] ?? null, $res['body']['data'] ?? [])));
    }

    // ------------------------------------------------------------------

    private function callResponses(string $model, string $instructions, array $messages, array $options): array
    {
        $payload = [
            'model'             => $model,
            'instructions'      => $instructions,
            'input'             => array_map(static fn($m) => ['role' => $m['role'], 'content' => $m['content']], $messages),
            'max_output_tokens' => (int) ($options['max_output_tokens'] ?? config('grok.max_output_tokens', 3000)),
            'temperature'       => (float) ($options['temperature'] ?? config('grok.temperature', 0.3)),
            'store'             => false,
        ];
        $res = $this->request('POST', '/responses', $payload);
        $body = $res['body'];
        $text = '';
        if (isset($body['output_text']) && is_string($body['output_text'])) {
            $text = $body['output_text'];
        } else {
            foreach ((array) ($body['output'] ?? []) as $item) {
                if (($item['type'] ?? '') !== 'message') {
                    continue;
                }
                foreach ((array) ($item['content'] ?? []) as $part) {
                    if (in_array($part['type'] ?? '', ['output_text', 'text'], true)) {
                        $text .= (string) ($part['text'] ?? '');
                    }
                }
            }
        }
        if (trim($text) === '') {
            throw new GrokException('Grok returned an empty answer. Please try again.', $res['status']);
        }
        return [
            'content'           => $text,
            'model'             => (string) ($body['model'] ?? $model),
            'prompt_tokens'     => isset($body['usage']['input_tokens']) ? (int) $body['usage']['input_tokens'] : null,
            'completion_tokens' => isset($body['usage']['output_tokens']) ? (int) $body['usage']['output_tokens'] : null,
            'duration_ms'       => $res['duration_ms'],
        ];
    }

    private function callChatCompletions(string $model, string $instructions, array $messages, array $options): array
    {
        $payload = [
            'model'       => $model,
            'messages'    => array_merge([['role' => 'system', 'content' => $instructions]], $messages),
            'max_tokens'  => (int) ($options['max_output_tokens'] ?? config('grok.max_output_tokens', 3000)),
            'temperature' => (float) ($options['temperature'] ?? config('grok.temperature', 0.3)),
            'stream'      => false,
        ];
        $res = $this->request('POST', '/chat/completions', $payload);
        $text = (string) ($res['body']['choices'][0]['message']['content'] ?? '');
        if (trim($text) === '') {
            throw new GrokException('Grok returned an empty answer. Please try again.', $res['status']);
        }
        return [
            'content'           => $text,
            'model'             => (string) ($res['body']['model'] ?? $model),
            'prompt_tokens'     => $res['body']['usage']['prompt_tokens'] ?? null,
            'completion_tokens' => $res['body']['usage']['completion_tokens'] ?? null,
            'duration_ms'       => $res['duration_ms'],
        ];
    }

    /** @return array{status:int, body:array, duration_ms:int} */
    private function request(string $method, string $path, ?array $payload = null): array
    {
        $ch = curl_init($this->baseUrl . $path);
        $verify = (bool) config('grok.verify_ssl', true);
        curl_setopt_array($ch, [
            CURLOPT_RETURNTRANSFER => true,
            CURLOPT_CUSTOMREQUEST  => $method,
            CURLOPT_HTTPHEADER     => [
                'Authorization: Bearer ' . $this->apiKey,
                'Content-Type: application/json',
                'Accept: application/json',
            ],
            CURLOPT_CONNECTTIMEOUT => 15,
            CURLOPT_TIMEOUT        => (int) config('grok.timeout', 120),
            CURLOPT_SSL_VERIFYPEER => $verify,
            CURLOPT_SSL_VERIFYHOST => $verify ? 2 : 0,
        ]);
        if ($payload !== null) {
            curl_setopt($ch, CURLOPT_POSTFIELDS, json_encode($payload, JSON_UNESCAPED_UNICODE | JSON_INVALID_UTF8_SUBSTITUTE));
        }
        $start = microtime(true);
        $raw = curl_exec($ch);
        $ms = (int) round((microtime(true) - $start) * 1000);
        $status = (int) curl_getinfo($ch, CURLINFO_RESPONSE_CODE);
        $err = curl_error($ch);
        $errno = curl_errno($ch);
        curl_close($ch);

        if ($raw === false) {
            app_log('error', 'Grok cURL error', ['errno' => $errno, 'error' => $err]);
            $msg = $errno === CURLE_OPERATION_TIMEDOUT
                ? 'Grok did not answer in time. Please try again with a shorter question.'
                : 'Could not connect to the Grok API (' . $err . '). Check the internet connection.';
            throw new GrokException($msg, 0);
        }
        $body = json_decode((string) $raw, true);
        if (!is_array($body)) {
            $body = [];
        }
        if ($status >= 400) {
            $apiMsg = (string) ($body['error']['message'] ?? $body['error'] ?? $body['message'] ?? $body['code'] ?? '');
            if (is_array($body['error'] ?? null)) {
                $apiMsg = (string) ($body['error']['message'] ?? json_encode($body['error']));
            }
            app_log('error', 'Grok API error', ['status' => $status, 'path' => $path, 'message' => mb_substr($apiMsg, 0, 500)]);
            $userMsg = match (true) {
                $status === 401, $status === 403 => 'The Grok API key was rejected (HTTP ' . $status . '). Check the key in config.local.php and your xAI account credits/permissions.',
                $status === 429 => 'The Grok API rate limit or credit limit was reached. Please wait a moment and try again.',
                $status >= 500 => 'The Grok API is temporarily unavailable (HTTP ' . $status . '). Please try again.',
                default => 'Grok API error (HTTP ' . $status . '): ' . ($apiMsg !== '' ? mb_substr($apiMsg, 0, 300) : 'unknown error'),
            };
            $e = new GrokException($userMsg, $status, $apiMsg);
            $e->endpointMissing = $status === 404 && !str_contains(strtolower($apiMsg), 'model');
            throw $e;
        }
        return ['status' => $status, 'body' => $body, 'duration_ms' => $ms];
    }
}
