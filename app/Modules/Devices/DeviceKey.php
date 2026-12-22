<?php

namespace App\Modules\Devices;

use App\Support\ApiException;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Cache;

/**
 * The P-256 key an app installation made in the system's secure storage. The app sends the public half as
 * base64url of the 64 bytes X and Y, the same form the License Panel uses, and signs its token calls with the other half.
 */
final readonly class DeviceKey
{
    private const WINDOW = 60;

    private const ALPHABET = '0123456789ABCDEFGHJKMNPQRSTVWXYZ';

    private function __construct(public string $public, private string $raw) {}

    public static function from(string $public): self
    {
        $raw = self::decode($public);
        if ($raw === null || strlen($raw) !== 64 || openssl_pkey_get_public(self::pem($raw)) === false) {
            throw new ApiException('BAD_SIGNATURE');
        }

        return new self($public, $raw);
    }

    /** The name the License Panel gives this key, in its own letters (no I, L, O or U). */
    public function id(): string
    {
        $bits = '';
        foreach (str_split(hash('sha256', $this->raw, true)) as $byte) {
            $bits .= str_pad(decbin(ord($byte)), 8, '0', STR_PAD_LEFT);
        }

        return substr(implode('', array_map(fn (string $five): string => self::ALPHABET[bindec(str_pad($five, 5, '0'))], str_split($bits, 5))), 0, 26);
    }

    /** What an app signs: the path inside the API, the time, a random word and the body. */
    public static function message(string $path, string $time, string $nonce, string $body): string
    {
        return implode("\n", ['GXSL-APP-V1', $path, $time, $nonce, hash('sha256', $body)]);
    }

    /** Refuses a call that was not signed by this key, is old, or was seen before. */
    public function assertSigned(Request $request, string $path): void
    {
        $time = (string) $request->header('X-App-Time');
        $nonce = (string) $request->header('X-App-Nonce');
        $signature = self::decode((string) $request->header('X-App-Signature'));
        $fresh = ctype_digit($time) && abs(time() - (int) $time) <= self::WINDOW && preg_match('/^[\w-]{16,64}$/', $nonce);
        if (! $fresh || $signature === null || strlen($signature) !== 64
            || openssl_verify(self::message($path, $time, $nonce, $request->getContent()), self::der($signature), self::pem($this->raw), OPENSSL_ALGO_SHA256) !== 1
            || ! Cache::add('app-nonce:'.hash('sha256', $this->public.$nonce), true, self::WINDOW * 2 + 10)) {
            throw new ApiException('BAD_SIGNATURE');
        }
    }

    private static function decode(string $text): ?string
    {
        $bytes = base64_decode(strtr($text, '-_', '+/'), true);

        return $bytes === false ? null : $bytes;
    }

    private static function pem(string $raw): string
    {
        // The fixed beginning says: an EC public key on prime256v1, as an uncompressed point.
        return "-----BEGIN PUBLIC KEY-----\n".chunk_split(base64_encode(hex2bin('3059301306072a8648ce3d020106082a8648ce3d03010703420004').$raw), 64, "\n")."-----END PUBLIC KEY-----\n";
    }

    /** openssl wants the two numbers of a signature in DER. */
    private static function der(string $signature): string
    {
        $number = function (string $bytes): string {
            $bytes = ltrim($bytes, "\0");
            if ($bytes === '' || ord($bytes[0]) > 127) {
                $bytes = "\0".$bytes;
            }

            return "\x02".chr(strlen($bytes)).$bytes;
        };
        $body = $number(substr($signature, 0, 32)).$number(substr($signature, 32));

        return "\x30".chr(strlen($body)).$body;
    }
}
