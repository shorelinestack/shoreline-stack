<?php

namespace Tests\Feature;

use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Notification;
use Illuminate\Support\Facades\URL;
use PragmaRX\Google2FA\Google2FA;
use Tests\TestCase;

class CustomerSecurityTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        $this->withoutVite();
        Notification::fake();
    }

    public function test_policy_is_optional_and_requires_admin_password(): void
    {
        $this->actingAs(User::factory()->unverified()->create())->get('/portal')->assertRedirect('/profile');
        $path = '/admin/settings/security';
        $payload = ['require_email'=>true,'require_totp'=>true,'current_password'=>'password'];
        $this->put($path, $payload)->assertForbidden();
        $this->actingAs(User::factory()->create(['is_admin'=>true]))
            ->put($path, ['current_password'=>'bad']+$payload)->assertSessionHasErrors('current_password');
        $this->assertDatabaseHas('customer_security', ['revision'=>1]);
        $this->put($path, $payload)->assertRedirect('/admin/settings');
        $this->get('/admin/settings')->assertOk();
        $this->assertDatabaseHas('customer_security', ['require_email'=>true,'require_totp'=>true,'revision'=>2]);
    }

    public function test_email_requirement_blocks_writes_and_allows_signed_verification(): void
    {
        $user = User::factory()->unverified()->create();
        DB::table('customer_security')->update(['require_email'=>true]);
        $this->actingAs($user)->get('/profile')->assertRedirect('/security');
        $this->get('/security')->assertSee('Verify your email');
        $this->postJson('/requests', [])->assertForbidden();
        $this->assertDatabaseCount('inquiries',0);
        $this->post('/email/verification-notification')->assertRedirect('/security');
        Notification::assertSentTo($user, \Illuminate\Auth\Notifications\VerifyEmail::class);
        $link = URL::temporarySignedRoute('verification.verify',now()->addMinutes(5),[$user->id,sha1($user->email)]);
        $this->get($link)->assertOk()->assertSee('Verifying your email');
        $this->post($link)->assertRedirect('/profile');
        $this->get('/work')->assertOk();
    }

    public function test_authenticator_and_recovery_codes_are_single_use_and_session_bound(): void
    {
        DB::table('customer_security')->update(['require_totp'=>true]);
        $user = User::factory()->create();
        $this->actingAs($user)->get('/portal')->assertRedirect('/security');
        $this->get('/work',['X-Inertia'=>'true'])->assertStatus(409)->assertHeader('X-Inertia-Location','/security');
        $page = $this->get('/security')->assertOk()->assertSee('data:image/svg+xml')->assertHeaderContains('Cache-Control','no-store');
        $secret = $page->viewData('key');
        $otp = new Google2FA();
        $this->from('/security')->post('/security/code',['code'=>'bad'])->assertSessionHasErrors('code');
        $this->assertDatabaseCount('customer_factors',0);
        $code = $otp->getCurrentOtp($secret);
        $this->post('/security/code',['code'=>$code])->assertRedirect('/security');
        $factor = DB::table('customer_factors')->first();
        $this->assertNotSame($secret, $factor->secret);
        $codes = $this->get('/security')->assertOk()->viewData('codes');
        $this->assertCount(8,$codes);
        $this->assertStringNotContainsString($codes[0],$factor->recovery_hashes);
        $this->get('/security')->assertRedirect('/profile');
        $this->get('/work')->assertOk();
        $login = ['email'=>$user->email,'password'=>'password'];
        $this->post('/logout');
        $this->post('/login',$login);
        $this->get('/work')->assertRedirect('/security');
        $this->get('/security')->assertDontSee($secret);
        $this->post('/security/code',['code'=>$code])->assertSessionHasErrors('code');
        $this->post('/security/code',['code'=>$codes[0]])->assertRedirect('/profile');
        $this->get('/portal')->assertRedirect('/profile');
        $this->post('/logout');
        $this->post('/login',$login);
        $this->post('/security/code',['code'=>$codes[0]])->assertSessionHasErrors('code');
        $this->get('/portal')->assertRedirect('/security');
    }

    public function test_expired_setup_and_brute_force_protection(): void
    {
        DB::table('customer_security')->update(['require_totp'=>true]);
        $this->actingAs(User::factory()->create())->get('/security')->assertOk();
        $this->withSession(['security.until'=>1])->from('/security')->post('/security/code',['code'=>'000000'])->assertSessionHasErrors('code');
        for ($n=0; $n<4; ++$n) $this->post('/security/code',['code'=>'invalid'])->assertSessionHasErrors('code');
        $this->post('/security/code',['code'=>'invalid'])->assertTooManyRequests();
        $this->assertDatabaseCount('customer_factors',0);
    }
}
