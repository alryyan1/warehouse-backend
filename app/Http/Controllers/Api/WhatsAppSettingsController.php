<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Services\WhatsAppService;
use App\Support\ArabicValidation;
use Illuminate\Http\Client\RequestException;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\File;

class WhatsAppSettingsController extends Controller
{
    private const ATTRIBUTES = [
        'api_version' => 'إصدار الواجهة',
        'phone_number_id' => 'معرف رقم الهاتف',
        'access_token' => 'رمز الوصول',
        'waba_id' => 'معرف حساب واتساب للأعمال',
        'app_id' => 'معرف التطبيق',
        'verify_token' => 'رمز التحقق',
    ];

    public function __construct(private readonly WhatsAppService $whatsApp) {}

    /**
     * Lightweight, non-admin status used e.g. to show the connected number in the app bar.
     */
    public function status()
    {
        if (! $this->whatsApp->isConfigured()) {
            return response()->json(['configured' => false]);
        }

        try {
            $info = $this->whatsApp->getPhoneNumberInfo();
        } catch (RequestException) {
            return response()->json(['configured' => true, 'reachable' => false]);
        }

        return response()->json([
            'configured' => true,
            'reachable' => true,
            'display_phone_number' => $info['display_phone_number'] ?? null,
            'verified_name' => $info['verified_name'] ?? null,
            'quality_rating' => $info['quality_rating'] ?? null,
        ]);
    }

    public function show()
    {
        $accessToken = config('services.whatsapp.access_token');

        return response()->json([
            'api_version' => config('services.whatsapp.api_version'),
            'phone_number_id' => config('services.whatsapp.phone_number_id'),
            'waba_id' => config('services.whatsapp.waba_id'),
            'app_id' => config('services.whatsapp.app_id'),
            'verify_token' => config('services.whatsapp.verify_token'),
            'access_token_set' => filled($accessToken),
            'access_token_preview' => filled($accessToken) ? '••••••'.substr($accessToken, -4) : null,
            'configured' => $this->whatsApp->isConfigured(),
        ]);
    }

    public function templates()
    {
        try {
            return response()->json(['data' => $this->whatsApp->getMessageTemplates()]);
        } catch (RequestException $exception) {
            return response()->json([
                'message' => 'تعذر جلب قوالب واتساب',
                'error' => $exception->response?->json() ?? $exception->getMessage(),
            ], 422);
        }
    }

    public function update(Request $request)
    {
        $data = $request->validate([
            'api_version' => ['nullable', 'string', 'max:10'],
            'phone_number_id' => ['nullable', 'string', 'max:50'],
            'access_token' => ['nullable', 'string', 'max:1000'],
            'waba_id' => ['nullable', 'string', 'max:50'],
            'app_id' => ['nullable', 'string', 'max:50'],
            'verify_token' => ['nullable', 'string', 'max:255'],
        ], ArabicValidation::messages(), self::ATTRIBUTES);

        $values = [
            'WHATSAPP_API_VERSION' => $data['api_version'] ?? config('services.whatsapp.api_version'),
            'WHATSAPP_PHONE_NUMBER_ID' => $data['phone_number_id'] ?? '',
            'WHATSAPP_WABA_ID' => $data['waba_id'] ?? '',
            'WHATSAPP_APP_ID' => $data['app_id'] ?? '',
            'WHATSAPP_VERIFY_TOKEN' => $data['verify_token'] ?? '',
        ];

        // Blank access_token means "keep the current one" since it is never sent back to the client.
        if (filled($data['access_token'] ?? null)) {
            $values['WHATSAPP_ACCESS_TOKEN'] = $data['access_token'];
        }

        $this->writeEnvValues($values);

        return response()->json(['message' => 'تم حفظ إعدادات واتساب']);
    }

    /**
     * @param  array<string, string>  $values
     */
    private function writeEnvValues(array $values): void
    {
        $path = base_path('.env');
        $content = File::get($path);

        foreach ($values as $key => $value) {
            $needsQuotes = $value === '' || str_contains($value, ' ') || str_contains($value, '#');
            $formatted = $needsQuotes ? '"'.$value.'"' : $value;
            $pattern = '/^'.preg_quote($key, '/').'=.*$/m';

            $content = preg_match($pattern, $content)
                ? preg_replace($pattern, $key.'='.$formatted, $content)
                : rtrim($content).PHP_EOL.$key.'='.$formatted.PHP_EOL;
        }

        File::put($path, $content);
    }
}
