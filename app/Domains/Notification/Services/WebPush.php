<?php

namespace App\Domains\Notification\Services;

use Illuminate\Support\Facades\File;
use Illuminate\Support\Facades\Http;
use RuntimeException;

/**
 * Browser push without a third-party package: payload encryption (RFC 8291, aes128gcm)
 * and the server's signed identity (VAPID, RFC 8292), both with PHP's openssl.
 */
class WebPush
{
    /** Only the browser makers' push services are ever contacted: the address comes from the visitor. */
    private const HOSTS = ['fcm.googleapis.com', 'updates.push.services.mozilla.com', '.push.apple.com', '.notify.windows.com'];

    public static function allowedEndpoint(string $endpoint): bool
    {
        $parts = parse_url($endpoint);
        if (!is_array($parts) || ($parts['scheme'] ?? '') !== 'https' || isset($parts['user']) || (($parts['port'] ?? 443) !== 443)) {
            return false;
        }
        $host = strtolower($parts['host'] ?? '');
        foreach (self::HOSTS as $allowed) {
            if ($host === $allowed || (str_starts_with($allowed, '.') && str_ends_with($host, $allowed))) {
                return true;
            }
        }

        return false;
    }

    /** @return array{public: string, private: string} made once on this server and kept out of git */
    public function keys(): array
    {
        $path = storage_path('app/webpush_vapid.json');
        if (File::exists($path) && ($keys = json_decode(File::get($path), true)) && !empty($keys['private'])) {
            return $keys;
        }

        [$key, $point] = $this->newKeyPair();
        if (!openssl_pkey_export($key, $pem)) {
            throw new RuntimeException('This server cannot export an encryption key.');
        }
        $keys = ['public' => self::encode($point), 'private' => $pem];
        // "x" refuses to overwrite, so two requests arriving together cannot each keep their own key.
        if ($handle = @fopen($path, 'x')) {
            fwrite($handle, json_encode($keys));
            fclose($handle);
            @chmod($path, 0600);
        }

        return json_decode(File::get($path), true);
    }

    /** @return int HTTP status from the push service, 0 when it could not be reached */
    public function send(string $endpoint, string $p256dh, string $auth, string $payload, int $ttl = 86400): int
    {
        if (!self::allowedEndpoint($endpoint)) {
            return 410;
        }
        $body = $this->encrypt($payload, self::decode($p256dh), self::decode($auth));

        try {
            return Http::timeout(10)->withOptions(['allow_redirects' => false])
                ->withHeaders(['TTL' => (string) $ttl, 'Urgency' => 'normal', 'Content-Encoding' => 'aes128gcm', 'Authorization' => $this->authorization($endpoint)])
                ->withBody($body, 'application/octet-stream')->post($endpoint)->status();
        } catch (\Illuminate\Http\Client\ConnectionException) {
            return 0;
        }
    }

    public function encrypt(string $payload, string $userPublic, string $authSecret): string
    {
        if (strlen($userPublic) !== 65 || strlen($authSecret) !== 16 || strlen($payload) > 3000) {
            throw new RuntimeException('Invalid push subscription or message.');
        }

        [$key, $serverPublic] = $this->newKeyPair();
        $shared = openssl_pkey_derive(self::publicPem($userPublic), $key, 32);
        if ($shared === false) {
            throw new RuntimeException('The subscription key was not accepted.');
        }

        $ikm = hash_hmac('sha256', "WebPush: info\0" . $userPublic . $serverPublic . "\x01", hash_hmac('sha256', $shared, $authSecret, true), true);
        $salt = random_bytes(16);
        $prk = hash_hmac('sha256', $ikm, $salt, true);
        $contentKey = substr(hash_hmac('sha256', "Content-Encoding: aes128gcm\0\x01", $prk, true), 0, 16);
        $nonce = substr(hash_hmac('sha256', "Content-Encoding: nonce\0\x01", $prk, true), 0, 12);
        $cipher = openssl_encrypt($payload . "\x02", 'aes-128-gcm', $contentKey, OPENSSL_RAW_DATA, $nonce, $tag);

        return $salt . pack('N', 4096) . chr(65) . $serverPublic . $cipher . $tag;
    }

    public function authorization(string $endpoint): string
    {
        $keys = $this->keys();
        $parts = parse_url($endpoint);
        $unsigned = self::encode(json_encode(['typ' => 'JWT', 'alg' => 'ES256'])) . '.' . self::encode(json_encode([
            'aud' => $parts['scheme'] . '://' . $parts['host'],
            'exp' => time() + 12 * 3600,
            'sub' => preg_replace('#^http:#', 'https:', (string) config('app.url')), // Apple insists on https or mailto
        ], JSON_UNESCAPED_SLASHES));
        if (!openssl_sign($unsigned, $der, $keys['private'], OPENSSL_ALGO_SHA256)) {
            throw new RuntimeException('Could not sign the push request.');
        }

        return 'vapid t=' . $unsigned . '.' . self::encode(self::rawSignature($der)) . ', k=' . $keys['public'];
    }

    public static function encode(string $bytes): string
    {
        return rtrim(strtr(base64_encode($bytes), '+/', '-_'), '=');
    }

    public static function decode(string $text): string
    {
        return (string) base64_decode(strtr($text, '-_', '+/'));
    }

    /** @return array{0: \OpenSSLAsymmetricKey, 1: string} the key and its 65-byte public point */
    private function newKeyPair(): array
    {
        $key = openssl_pkey_new(['curve_name' => 'prime256v1', 'private_key_type' => OPENSSL_KEYTYPE_EC]);
        if (!$key) {
            throw new RuntimeException('This server cannot create encryption keys.');
        }
        $ec = openssl_pkey_get_details($key)['ec'];

        return [$key, "\x04" . str_pad($ec['x'], 32, "\0", STR_PAD_LEFT) . str_pad($ec['y'], 32, "\0", STR_PAD_LEFT)];
    }

    private static function publicPem(string $point): string
    {
        $der = hex2bin('3059301306072a8648ce3d020106082a8648ce3d030107034200') . $point;

        return "-----BEGIN PUBLIC KEY-----\n" . chunk_split(base64_encode($der), 64, "\n") . "-----END PUBLIC KEY-----\n";
    }

    /** openssl returns a DER pair; the token needs the two 32-byte numbers side by side. */
    private static function rawSignature(string $der): string
    {
        $offset = 2 + (ord($der[1]) > 0x80 ? ord($der[1]) - 0x80 : 0);
        $raw = '';
        for ($i = 0; $i < 2; $i++) {
            $length = ord($der[$offset + 1]);
            $number = ltrim(substr($der, $offset + 2, $length), "\0");
            $raw .= str_pad($number, 32, "\0", STR_PAD_LEFT);
            $offset += 2 + $length;
        }

        return $raw;
    }
}
