<?php

namespace Tests\Feature;

use App\Mail\SystemMail;
use App\Models\Passkey;
use App\Models\User;
use App\Services\AccountSessions;
use App\Services\PasskeyService;
use App\Services\TwoFactor;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\Mail;
use Tests\TestCase;

class PasskeySignInTest extends TestCase
{
    use RefreshDatabase;

    private const PASSWORD = 'Secret-pass1';

    private \OpenSSLAsymmetricKey $key;

    private string $id;

    protected function setUp(): void
    {
        parent::setUp();
        Mail::fake();
        // A stand-in for the phone: its own key pair and credential id.
        $config = tempnam(sys_get_temp_dir(), 'ssl');
        file_put_contents($config, "[req]\ndistinguished_name=dn\n[dn]\n");
        $this->key = openssl_pkey_new(['config' => $config, 'private_key_type' => OPENSSL_KEYTYPE_EC, 'curve_name' => 'prime256v1']);
        unlink($config);
        $this->id = random_bytes(32);
    }

    private function user(array $attributes = []): User
    {
        return User::factory()->create($attributes + [
            'user_type' => 'staff', 'status' => 'active', 'email_verified_at' => now(), 'password' => Hash::make(self::PASSWORD),
        ]);
    }

    private function client(string $type, string $challenge, string $origin = 'https://localhost'): string
    {
        return json_encode(['type' => 'webauthn.'.$type, 'challenge' => $challenge, 'origin' => $origin, 'crossOrigin' => false]);
    }

    private function authData(int $flags, int $count, string $extra = '', string $host = 'localhost'): string
    {
        return hash('sha256', $host, true).chr($flags).pack('N', $count).$extra;
    }

    private function add(User $user, string $name = 'My phone')
    {
        $challenge = $this->actingAs($user)->postJson(route('passkeys.register.options'), ['current_password' => self::PASSWORD])->assertOk()->json('challenge');
        $der = base64_decode(preg_replace('/-----[^-]+-----|\s/', '', openssl_pkey_get_details($this->key)['key']));

        return $this->postJson(route('passkeys.store'), [
            'id' => PasskeyService::encode($this->id),
            'clientDataJSON' => PasskeyService::encode($this->client('create', $challenge)),
            'authenticatorData' => PasskeyService::encode($this->authData(0x45, 0, str_repeat("\0", 16).pack('n', 32).$this->id.'key')),
            'publicKey' => PasskeyService::encode($der),
            'name' => $name,
        ]);
    }

    private function signOut(): void
    {
        $this->app['auth']->guard('web')->logout();
        $this->flushSession();
    }

    /** @param array<string, mixed> $change */
    private function answer(array $change = []): array
    {
        $challenge = $change['challenge'] ?? $this->postJson(route('passkeys.login.options'))->assertOk()->json('challenge');
        $client = $this->client($change['type'] ?? 'get', $challenge, $change['origin'] ?? 'https://localhost');
        $auth = $this->authData($change['flags'] ?? 0x05, $change['count'] ?? 0, '', $change['host'] ?? 'localhost');
        openssl_sign($auth.hash('sha256', $client, true), $signature, $this->key, OPENSSL_ALGO_SHA256);

        return [
            'id' => PasskeyService::encode($this->id),
            'clientDataJSON' => PasskeyService::encode($client),
            'authenticatorData' => PasskeyService::encode($auth),
            'signature' => PasskeyService::encode(isset($change['tamper']) ? substr_replace($signature, chr(ord($signature[12]) ^ 1), 12, 1) : $signature),
        ];
    }

    public function test_someone_adds_their_device_and_signs_in_without_a_password(): void
    {
        $user = $this->user();
        $this->add($user)->assertOk()->assertJson(['redirect' => route('passkeys.index')]);
        Mail::assertSent(SystemMail::class, fn ($mail) => $mail->hasTo($user->email) && $mail->heading === 'Fingerprint sign-in was added');
        $this->get(route('passkeys.index'))->assertOk()->assertSee('My phone')->assertSee('Not used yet');

        $this->signOut();
        $this->get(route('admin.login'))->assertOk()->assertSee('Sign in with fingerprint');
        $this->postJson(route('passkeys.login'), $this->answer())->assertOk()->assertJson(['redirect' => route('admin.dashboard')]);
        $this->assertAuthenticatedAs($user, 'web');
        $this->assertNotNull(Passkey::first()->last_used_at);
        $this->assertNotNull($user->fresh()->last_login_at);
    }

    public function test_it_needs_the_password_to_add_a_device(): void
    {
        $this->actingAs($this->user())->postJson(route('passkeys.register.options'), ['current_password' => 'wrong'])
            ->assertStatus(422)->assertJsonValidationErrors('current_password');
        $this->assertSame(0, Passkey::count());
    }

    public function test_a_fingerprint_counts_as_the_second_step(): void
    {
        $user = $this->user(['user_type' => 'mentor']);
        $this->add($user)->assertOk();
        app(TwoFactor::class)->enable($user, 'email', null);
        $this->signOut();

        $this->postJson(route('passkeys.login'), $this->answer())->assertOk()->assertJson(['redirect' => route('mentorship.dashboard')]);
        $this->get(route('two-factor.settings'))->assertOk();
    }

    public function test_answers_that_do_not_prove_the_device_are_refused(): void
    {
        $this->add($this->user())->assertOk();
        $this->signOut();

        foreach ([
            'changed signature' => ['tamper' => true],
            'another website' => ['origin' => 'https://evil.example'],
            'not secure' => ['origin' => 'http://127.0.0.1'],
            'made for another site' => ['host' => 'evil.example'],
            'fingerprint not checked' => ['flags' => 0x01],
            'wrong kind' => ['type' => 'create'],
            'made-up question' => ['challenge' => PasskeyService::encode(random_bytes(32))],
        ] as $case => $change) {
            $this->postJson(route('passkeys.login'), $this->answer($change))->assertStatus(422);
            $this->assertGuest('web', $case);
        }

        // A good answer works once, and only for five minutes.
        $late = $this->answer();
        $this->travel(6)->minutes();
        $this->postJson(route('passkeys.login'), $late)->assertStatus(422);
        $good = $this->answer(['count' => 5]);
        $this->postJson(route('passkeys.login'), $good)->assertOk();
        $this->signOut();
        $this->postJson(route('passkeys.login'), $good)->assertStatus(422);
        // A counter going backwards means a copied key.
        $this->postJson(route('passkeys.login'), $this->answer(['count' => 5]))->assertStatus(422);
        $this->assertGuest('web');
    }

    public function test_suspended_people_and_removed_devices_cannot_sign_in(): void
    {
        $user = $this->user();
        $this->add($user)->assertOk();
        $this->signOut();
        $user->forceFill(['status' => 'suspended'])->save();
        $this->postJson(route('passkeys.login'), $this->answer())->assertStatus(422);

        $user->forceFill(['status' => 'active'])->save();
        $passkey = Passkey::first();
        $this->actingAs($this->user())->delete(route('passkeys.destroy', $passkey->id))->assertNotFound();
        $this->actingAs($user)->delete(route('passkeys.destroy', $passkey->id))->assertRedirect(route('passkeys.index'));
        $this->signOut();
        $this->postJson(route('passkeys.login'), $this->answer())->assertStatus(422);
        $this->assertGuest('web');
    }

    public function test_changing_the_password_removes_fingerprints_but_two_step_sign_in_keeps_them(): void
    {
        $user = $this->user();
        $this->add($user)->assertOk();
        app(AccountSessions::class)->endOthers($user, keepPasskeys: true);
        $this->assertSame(1, Passkey::count());

        $this->put(route('admin.profile.password'), ['current_password' => self::PASSWORD, 'password' => 'Another-pass2', 'password_confirmation' => 'Another-pass2'])->assertSessionHasNoErrors();
        $this->assertSame(0, Passkey::count());
    }

    /** Recorded from our own pages in Chrome, using its virtual fingerprint reader. */
    public function test_answers_from_a_real_browser_are_accepted(): void
    {
        $chrome = json_decode(file_get_contents(base_path('tests/Fixtures/passkey-chrome.json')), true);
        $session = fn (string $value, string $type, ?int $user) => ['passkey_challenge' => ['value' => $value, 'type' => $type, 'user' => $user, 'expires' => now()->addMinute()->getTimestamp()]];
        $user = $this->user();

        $this->actingAs($user)->withSession($session($chrome['registerChallenge'], 'create', $user->id))
            ->postJson(route('passkeys.store'), $chrome['register'])->assertOk();
        $this->signOut();
        $this->withSession($session($chrome['loginChallenge'], 'get', null))
            ->postJson(route('passkeys.login'), $chrome['login'])->assertOk();
        $this->assertAuthenticatedAs($user, 'web');
    }
}
