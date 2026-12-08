<?php

namespace App\Actions\Vault;

use App\Models\DeviceAuthorization;
use Illuminate\Support\Str;

class StartDeviceAuthorization
{
    /** Letters that cannot be mistaken for each other or for digits, and that make no words. */
    private const USER_CODE_ALPHABET = 'BCDFGHJKLMNPQRSTVWXZ';

    /**
     * Start a login for a machine. The machine gets a long device code that only it knows, and a short code that a
     * developer types or confirms in the browser. Nothing is checked about the project here, so the answer is the
     * same for a project that does not exist, and the developer's rights are checked when they approve.
     *
     * @return array{authorization: DeviceAuthorization, device_code: string}
     */
    public function handle(string $projectSlug, string $clientName, string $ip): array
    {
        DeviceAuthorization::query()->where('expires_at', '<', now()->subDay())->delete();

        $deviceCode = Str::random(40);

        $authorization = DeviceAuthorization::query()->create([
            'device_code_hash' => DeviceAuthorization::hashDeviceCode($deviceCode),
            'user_code' => $this->newUserCode(),
            'project_slug' => $projectSlug,
            'client_name' => $clientName,
            'requested_ip' => $ip,
            'expires_at' => now()->addSeconds((int) config('vault.device_login.ttl_seconds')),
        ]);

        return ['authorization' => $authorization, 'device_code' => $deviceCode];
    }

    /**
     * Show a code as two groups of four letters.
     */
    public static function format(string $userCode): string
    {
        return substr($userCode, 0, 4).'-'.substr($userCode, 4);
    }

    private function newUserCode(): string
    {
        do {
            $code = '';

            for ($i = 0; $i < 8; $i++) {
                $code .= self::USER_CODE_ALPHABET[random_int(0, strlen(self::USER_CODE_ALPHABET) - 1)];
            }
        } while (DeviceAuthorization::query()->where('user_code', $code)->exists());

        return $code;
    }
}
