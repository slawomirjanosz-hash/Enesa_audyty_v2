<?php

namespace App\Modules\Orders\Services;

use App\Modules\Orders\Models\OrderAiSetting;
use Illuminate\Support\Facades\Http;

class OrderAiClient
{
    public function complete(string $system, string $content, int $maxTokens = 4096, ?array $schema = null): array
    {
        $settings = OrderAiSetting::configured();
        if (! $settings->enabled || ! $settings->ready()) {
            throw new \RuntimeException('AI_NOT_CONFIGURED');
        }
        if ($settings->provider === 'anthropic') {
            $response = Http::withHeaders(['x-api-key' => $settings->api_key, 'anthropic-version' => '2023-06-01'])->timeout($maxTokens > 4096 ? 90 : 65)
                ->post('https://api.anthropic.com/v1/messages', ['model' => $settings->model, 'max_tokens' => $maxTokens, 'system' => $system, 'messages' => [['role' => 'user', 'content' => $content]]] + ($schema ? ['output_config' => ['format' => ['type' => 'json_schema', 'schema' => $schema]]] : []));
            if (! $response->successful()) {
                throw new \RuntimeException('AI_REQUEST_FAILED');
            }
            $json = $response->json();
            if (($json['stop_reason'] ?? '') !== 'end_turn') {
                throw new \RuntimeException('AI_INCOMPLETE');
            }
            $text = collect($json['content'] ?? [])->where('type', 'text')->pluck('text')->implode('');
        } else {
            $response = Http::withToken($settings->api_key)->timeout($maxTokens > 4096 ? 90 : 65)->post('https://api.openai.com/v1/chat/completions',
                ['model' => $settings->model, 'max_tokens' => $maxTokens, 'store' => false, 'messages' => [['role' => 'system', 'content' => $system], ['role' => 'user', 'content' => $content]], 'response_format' => ['type' => 'json_object']]);
            if (! $response->successful()) {
                throw new \RuntimeException('AI_REQUEST_FAILED');
            }
            $json = $response->json();
            if (($json['choices'][0]['finish_reason'] ?? '') !== 'stop') {
                throw new \RuntimeException('AI_INCOMPLETE');
            }
            $text = $json['choices'][0]['message']['content'] ?? '';
        }
        $text = preg_replace('/^\x60{3}(?:json)?\s*|\s*\x60{3}$/', '', trim($text));
        $data = json_decode($text, true, 512, JSON_THROW_ON_ERROR);
        if (! is_array($data)) {
            throw new \RuntimeException('AI_INVALID_RESPONSE');
        }

        return $data;
    }
}
