<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Services\WhatsAppService;
use App\Support\ArabicValidation;
use Illuminate\Http\Client\HttpClientException;
use Illuminate\Http\Client\RequestException;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Artisan;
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
        } catch (HttpClientException) {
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
        } catch (HttpClientException $exception) {
            return response()->json([
                'message' => 'تعذر جلب قوالب واتساب',
                'error' => $exception instanceof RequestException ? $exception->response->json() : $exception->getMessage(),
            ], 422);
        }
    }

    public function update(Request $request)
    {
        $data = $request->validate([
            // Line breaks would let a value spill onto a new .env line, so they are rejected.
            'api_version' => ['nullable', 'string', 'max:10', 'not_regex:/[\r\n]/'],
            'phone_number_id' => ['nullable', 'string', 'max:50', 'not_regex:/[\r\n]/'],
            'access_token' => ['nullable', 'string', 'max:1000', 'not_regex:/[\r\n]/'],
            'waba_id' => ['nullable', 'string', 'max:50', 'not_regex:/[\r\n]/'],
            'app_id' => ['nullable', 'string', 'max:50', 'not_regex:/[\r\n]/'],
            'verify_token' => ['nullable', 'string', 'max:255', 'not_regex:/[\r\n]/'],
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
            $line = $key.'='.$this->formatEnvValue($value);
            // [^\r\n]* (not .*) so a CRLF .env keeps its \r line endings.
            $pattern = '/^'.preg_quote($key, '/').'=[^\r\n]*/m';

            // A callback (not a replacement string) so "$1" or "\1" inside a value is never
            // treated as a regex back-reference.
            $content = preg_match($pattern, $content)
                ? preg_replace_callback($pattern, fn () => $line, $content, 1)
                : rtrim($content).PHP_EOL.$line.PHP_EOL;
        }

        File::put($path, $content, true);

        // With a cached config, .env is never read again, so the new values would silently
        // have no effect. Clearing the cache makes the next request pick them up.
        if (app()->configurationIsCached()) {
            Artisan::call('config:clear');
        }
    }

    /**
     * Quote a value so .env parsing gives back exactly the same string. Single quotes are fully
     * literal (no ${VAR} expansion, no escapes); a value that itself contains a single quote is
     * double-quoted with \, " and $ escaped. Newlines are rejected by validation.
     */
    private function formatEnvValue(string $value): string
    {
        if (! str_contains($value, "'")) {
            return "'".$value."'";
        }

        return '"'.str_replace(['\\', '"', '$'], ['\\\\', '\\"', '\\$'], $value).'"';
    }
}
