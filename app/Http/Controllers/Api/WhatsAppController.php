<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Services\WhatsAppService;
use App\Support\ArabicValidation;
use Illuminate\Http\Client\HttpClientException;
use Illuminate\Http\Client\RequestException;
use Illuminate\Http\Request;

class WhatsAppController extends Controller
{
    private const ATTRIBUTES = [
        'to' => 'رقم الهاتف',
        'message' => 'نص الرسالة',
        'template' => 'اسم القالب',
        'language_code' => 'رمز اللغة',
    ];

    public function __construct(private readonly WhatsAppService $whatsApp) {}

    public function sendMessage(Request $request)
    {
        $data = $request->validate([
            'to' => ['required', 'string', 'max:20'],
            'message' => ['required', 'string', 'max:4096'],
            'preview_url' => ['boolean'],
        ], ArabicValidation::messages(), self::ATTRIBUTES);

        return $this->dispatch(fn () => $this->whatsApp->sendTextMessage(
            $data['to'],
            $data['message'],
            $data['preview_url'] ?? false,
        ));
    }

    public function sendTemplate(Request $request)
    {
        $data = $request->validate([
            'to' => ['required', 'string', 'max:20'],
            'template' => ['required', 'string', 'max:255'],
            'language_code' => ['nullable', 'string', 'max:10'],
            'components' => ['array'],
        ], ArabicValidation::messages(), self::ATTRIBUTES);

        return $this->dispatch(fn () => $this->whatsApp->sendTemplateMessage(
            $data['to'],
            $data['template'],
            $data['language_code'] ?? 'en_US',
            $data['components'] ?? [],
        ));
    }

    private function dispatch(\Closure $send)
    {
        if (! $this->whatsApp->isConfigured()) {
            return response()->json(['message' => 'لم يتم إعداد واتساب على الخادم بعد'], 503);
        }

        try {
            $result = $send();
        } catch (HttpClientException $exception) {
            return response()->json([
                'message' => 'فشل إرسال رسالة واتساب',
                'error' => $exception instanceof RequestException ? $exception->response->json() : $exception->getMessage(),
            ], 422);
        }

        return response()->json($result);
    }
}
