<?php

namespace App\Services;

use App\Models\Passkey;
use App\Models\User;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use RuntimeException;

/**
 * Fingerprint sign-in on the website (WebAuthn passkeys). The fingerprint stays on the device:
 * the device signs a one-time challenge and the server checks it with the stored public key.
 * RuntimeException messages are written for the person signing in.
 */
class PasskeyService
{
    private const SESSION_KEY = 'passkey_challenge';

    private const CHALLENGE_SECONDS = 300;

    private const USER_PRESENT = 0x01;

    private const USER_VERIFIED = 0x04;

    private const HAS_CREDENTIAL = 0x40;

    /** What the browser needs to set up this device. */
    public function registrationOptions(Request $request, User $user): array
    {
        return [
            'challenge' => $this->newChallenge($request, 'create', $user->id),
            'rp' => ['id' => $request->getHost(), 'name' => (string) config('app.name', 'ElevateHer360')],
            'user' => [
                'id' => self::encode(hash_hmac('sha256', 'passkey-user|'.$user->id, (string) config('app.key'), true)),
                'name' => $user->email,
                'displayName' => $user->name,
            ],
            'pubKeyCredParams' => [['type' => 'public-key', 'alg' => -7], ['type' => 'public-key', 'alg' => -257]],
            'authenticatorSelection' => [
                'authenticatorAttachment' => 'platform', 'residentKey' => 'required',
                'requireResidentKey' => true, 'userVerification' => 'required',
            ],
            'excludeCredentials' => Passkey::where('user_id', $user->id)->pluck('credential_id')
                ->map(fn ($id) => ['type' => 'public-key', 'id' => $id])->all(),
            'attestation' => 'none',
            'timeout' => 120000,
        ];
    }

    public function register(Request $request, User $user, array $data, string $name): Passkey
    {
        $this->checkClientData($request, $data['clientDataJSON'], 'create', $user->id);
        $auth = self::decode($data['authenticatorData']);
        $flags = $this->checkAuthenticatorData($request, $auth);

        // After the 37-byte header: 16 bytes of device model, the id's length, then the id itself.
        $id = self::decode($data['id']);
        $length = strlen($auth) >= 55 ? unpack('n', substr($auth, 53, 2))[1] : 0;
        if (! ($flags & self::HAS_CREDENTIAL) || $length === 0 || ! hash_equals(substr($auth, 55, $length), $id)) {
            throw new RuntimeException('This device sent an incomplete answer. Please try again.');
        }

        $pem = "-----BEGIN PUBLIC KEY-----\n".chunk_split(base64_encode(self::decode($data['publicKey'])), 64, "\n")."-----END PUBLIC KEY-----\n";
        $this->usableKey($pem);

        if (Passkey::where('credential_hash', hash('sha256', $id))->exists()) {
            throw new RuntimeException('This device is already set up.');
        }

        return Passkey::create([
            'user_id' => $user->id,
            'name' => $name,
            'credential_hash' => hash('sha256', $id),
            'credential_id' => self::encode($id),
            'public_key' => $pem,
            'sign_count' => unpack('N', substr($auth, 33, 4))[1],
        ]);
    }

    /** No account is named, so the answer tells nobody which accounts exist. */
    public function loginOptions(Request $request): array
    {
        return [
            'challenge' => $this->newChallenge($request, 'get', null),
            'rpId' => $request->getHost(),
            'userVerification' => 'required',
            'timeout' => 120000,
        ];
    }

    /** The account this device belongs to, once its signature is proven. */
    public function login(Request $request, array $data): User
    {
        $clientData = $this->checkClientData($request, $data['clientDataJSON'], 'get', null);
        $auth = self::decode($data['authenticatorData']);
        $this->checkAuthenticatorData($request, $auth);

        return DB::transaction(function () use ($data, $auth, $clientData) {
            $passkey = Passkey::where('credential_hash', hash('sha256', self::decode($data['id'])))->lockForUpdate()->first();
            if (! $passkey || ! $passkey->user) {
                throw new RuntimeException('This fingerprint is no longer linked to an account. Sign in with your password and set it up again in your profile.');
            }

            $signed = openssl_verify($auth.hash('sha256', $clientData, true), self::decode($data['signature']), $this->usableKey($passkey->public_key), OPENSSL_ALGO_SHA256);
            if ($signed !== 1) {
                throw new RuntimeException('We could not confirm this fingerprint. Please try again.');
            }

            // A counter that does not move forward means the key was copied. Many devices always send 0.
            $count = unpack('N', substr($auth, 33, 4))[1];
            if (($count > 0 || $passkey->sign_count > 0) && $count <= $passkey->sign_count) {
                throw new RuntimeException('For your safety this fingerprint was refused. Sign in with your password and set it up again.');
            }
            $passkey->update(['sign_count' => $count, 'last_used_at' => now()]);

            return $passkey->user;
        });
    }

    private function newChallenge(Request $request, string $type, ?int $userId): string
    {
        $challenge = self::encode(random_bytes(32));
        $request->session()->put(self::SESSION_KEY, ['value' => $challenge, 'type' => $type, 'user' => $userId, 'expires' => now()->addSeconds(self::CHALLENGE_SECONDS)->getTimestamp()]);

        return $challenge;
    }

    /** Checks that the answer is for our latest question, asked on this website. Each question works once. */
    private function checkClientData(Request $request, string $encoded, string $type, ?int $userId): string
    {
        $expected = $request->session()->pull(self::SESSION_KEY);
        $raw = self::decode($encoded);
        $client = json_decode($raw, true);

        if (! is_array($expected) || $expected['type'] !== $type || $expected['user'] !== $userId || $expected['expires'] < now()->getTimestamp()) {
            throw new RuntimeException('That took too long. Please try again.');
        }

        $origin = parse_url(is_string($client['origin'] ?? null) ? $client['origin'] : '') ?: [];
        $host = $origin['host'] ?? '';
        $secure = ($origin['scheme'] ?? '') === 'https' || $host === 'localhost';

        if (($client['type'] ?? null) !== 'webauthn.'.$type
            || ! is_string($client['challenge'] ?? null) || ! hash_equals($expected['value'], $client['challenge'])
            || ! $secure || $host !== $request->getHost() || ($client['crossOrigin'] ?? false) === true) {
            throw new RuntimeException('We could not confirm this fingerprint. Please try again.');
        }

        return $raw;
    }

    private function checkAuthenticatorData(Request $request, string $auth): int
    {
        if (strlen($auth) < 37 || ! hash_equals(hash('sha256', $request->getHost(), true), substr($auth, 0, 32))) {
            throw new RuntimeException('We could not confirm this fingerprint. Please try again.');
        }
        $flags = ord($auth[32]);
        if (! ($flags & self::USER_PRESENT) || ! ($flags & self::USER_VERIFIED)) {
            throw new RuntimeException('Your device did not check your fingerprint, face or screen lock. Please try again.');
        }

        return $flags;
    }

    /** Only the two kinds of key we asked for: P-256, or RSA of 2048 bits or more. */
    private function usableKey(string $pem): \OpenSSLAsymmetricKey
    {
        $key = openssl_pkey_get_public($pem);
        $details = $key ? openssl_pkey_get_details($key) : false;
        $usable = $details && (
            ($details['type'] === OPENSSL_KEYTYPE_EC && ($details['ec']['curve_name'] ?? '') === 'prime256v1')
            || ($details['type'] === OPENSSL_KEYTYPE_RSA && $details['bits'] >= 2048)
        );
        if (! $usable) {
            throw new RuntimeException('This device uses a kind of key we cannot accept. Use your password instead.');
        }

        return $key;
    }

    public static function encode(string $bytes): string
    {
        return rtrim(strtr(base64_encode($bytes), '+/', '-_'), '=');
    }

    public static function decode(string $text): string
    {
        return (string) base64_decode(strtr($text, '-_', '+/'));
    }
}
