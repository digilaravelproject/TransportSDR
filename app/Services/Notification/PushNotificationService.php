<?php

namespace App\Services\Notification;

use App\Models\DeviceToken;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Http;
use RuntimeException;

class PushNotificationService
{
    public function send(DeviceToken $device, string $title, string $body, array $data = []): array
    {
        if (!config('services.firebase.project_id') || !config('services.firebase.client_email') || !config('services.firebase.private_key')) {
            return ['status' => 'skipped', 'reason' => 'Firebase credentials are not configured'];
        }

        $response = Http::withToken($this->accessToken())->acceptJson()->timeout(15)->post(
            'https://fcm.googleapis.com/v1/projects/' . config('services.firebase.project_id') . '/messages:send',
            ['message' => [
                'token' => $device->token,
                'notification' => ['title' => $title, 'body' => $body],
                'data' => collect($data)->mapWithKeys(fn ($value, $key) => [(string) $key => is_scalar($value) ? (string) $value : json_encode($value)])->all(),
                'android' => ['priority' => 'high', 'notification' => ['sound' => 'default']],
                'apns' => ['payload' => ['aps' => ['sound' => 'default', 'content-available' => 1]]],
            ]]
        );

        if (!$response->successful()) {
            if (in_array($response->status(), [400, 404])) $device->update(['is_active' => false]);
            throw new RuntimeException('FCM request failed: ' . $response->body());
        }
        $device->update(['last_used_at' => now()]);
        return ['status' => 'sent', 'message_id' => $response->json('name')];
    }

    private function accessToken(): string
    {
        return Cache::remember('firebase_access_token', 3300, function () {
            $now = time();
            $header = $this->base64Url(json_encode(['alg' => 'RS256', 'typ' => 'JWT']));
            $claims = $this->base64Url(json_encode([
                'iss' => config('services.firebase.client_email'),
                'scope' => 'https://www.googleapis.com/auth/firebase.messaging',
                'aud' => 'https://oauth2.googleapis.com/token', 'iat' => $now, 'exp' => $now + 3600,
            ]));
            $key = str_replace('\\n', "\n", config('services.firebase.private_key'));
            if (!openssl_sign("{$header}.{$claims}", $signature, $key, OPENSSL_ALGO_SHA256)) {
                throw new RuntimeException('Unable to sign Firebase service account JWT.');
            }
            $jwt = "{$header}.{$claims}." . $this->base64Url($signature);
            $response = Http::asForm()->timeout(15)->post('https://oauth2.googleapis.com/token', [
                'grant_type' => 'urn:ietf:params:oauth:grant-type:jwt-bearer', 'assertion' => $jwt,
            ])->throw();
            return $response->json('access_token');
        });
    }

    private function base64Url(string $value): string
    {
        return rtrim(strtr(base64_encode($value), '+/', '-_'), '=');
    }
}
