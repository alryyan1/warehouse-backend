<?php

namespace App\Services;

use Illuminate\Http\Client\HttpClientException;
use Illuminate\Http\Client\PendingRequest;
use Illuminate\Http\Client\RequestException;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Log;
use RuntimeException;

class WhatsAppService
{
    private string $apiVersion;

    private ?string $phoneNumberId;

    private ?string $accessToken;

    private ?string $wabaId;

    public function __construct()
    {
        $this->apiVersion = config('services.whatsapp.api_version', 'v21.0');
        $this->phoneNumberId = config('services.whatsapp.phone_number_id');
        $this->accessToken = config('services.whatsapp.access_token');
        $this->wabaId = config('services.whatsapp.waba_id');
    }

    public function isConfigured(): bool
    {
        return filled($this->phoneNumberId) && filled($this->accessToken);
    }

    /**
     * Fetch the business profile attached to the configured phone number.
     *
     * @return array<string, mixed>
     */
    public function getPhoneNumberInfo(): array
    {
        if (! $this->isConfigured()) {
            throw new RuntimeException('WhatsApp Cloud API is not configured. Set WHATSAPP_PHONE_NUMBER_ID and WHATSAPP_ACCESS_TOKEN.');
        }

        $response = $this->client()
            ->get("/{$this->phoneNumberId}", [
                'fields' => 'verified_name,display_phone_number,quality_rating',
            ])
            ->throw();

        return $response->json();
    }

    /**
     * List the message templates registered on the configured WhatsApp Business Account.
     *
     * @return array<int, array<string, mixed>>
     */
    public function getMessageTemplates(): array
    {
        if (! filled($this->wabaId) || ! filled($this->accessToken)) {
            throw new RuntimeException('WhatsApp Business Account ID or access token is not configured.');
        }

        $response = $this->client()
            ->get("/{$this->wabaId}/message_templates", [
                'fields' => 'name,status,category,language,id',
                'limit' => 100,
            ])
            ->throw();

        return $response->json('data', []);
    }

    /**
     * Send a free-form text message. Only deliverable within the 24-hour
     * customer service window opened by an inbound message from the recipient.
     */
    public function sendTextMessage(string $to, string $message, bool $previewUrl = false): array
    {
        return $this->send([
            'messaging_product' => 'whatsapp',
            'recipient_type' => 'individual',
            'to' => $this->normalizeNumber($to),
            'type' => 'text',
            'text' => [
                'preview_url' => $previewUrl,
                'body' => $message,
            ],
        ]);
    }

    /**
     * Send a pre-approved template message. Required to start a conversation
     * outside the 24-hour window.
     *
     * @param  array<int, array<string, mixed>>  $components
     */
    public function sendTemplateMessage(string $to, string $template, string $languageCode = 'en_US', array $components = []): array
    {
        $payload = [
            'messaging_product' => 'whatsapp',
            'recipient_type' => 'individual',
            'to' => $this->normalizeNumber($to),
            'type' => 'template',
            'template' => [
                'name' => $template,
                'language' => ['code' => $languageCode],
            ],
        ];

        if ($components !== []) {
            $payload['template']['components'] = $components;
        }

        return $this->send($payload);
    }

    /**
     * @param  array<string, mixed>  $payload
     * @return array<string, mixed>
     */
    private function send(array $payload): array
    {
        if (! $this->isConfigured()) {
            throw new RuntimeException('WhatsApp Cloud API is not configured. Set WHATSAPP_PHONE_NUMBER_ID and WHATSAPP_ACCESS_TOKEN.');
        }

        try {
            $response = $this->client()
                ->post("/{$this->phoneNumberId}/messages", $payload)
                ->throw();
        } catch (HttpClientException $exception) {
            Log::error('WhatsApp Cloud API request failed', [
                'payload' => $payload,
                'response' => $exception instanceof RequestException ? $exception->response->json() : $exception->getMessage(),
            ]);

            throw $exception;
        }

        return $response->json();
    }

    /**
     * Short timeouts: these calls happen while a user waits for a response, so a slow or
     * unreachable Graph API must fail fast instead of hanging the request for 30 seconds.
     */
    private function client(): PendingRequest
    {
        return Http::withToken($this->accessToken)
            ->baseUrl("https://graph.facebook.com/{$this->apiVersion}")
            ->acceptJson()
            ->connectTimeout(5)
            ->timeout(10);
    }

    /**
     * Strip everything but digits, since the Cloud API expects the number
     * in E.164 format without a leading "+".
     */
    private function normalizeNumber(string $to): string
    {
        return preg_replace('/\D/', '', $to) ?? $to;
    }
}
