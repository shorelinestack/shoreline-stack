<?php

namespace Tests\Feature;

use App\Models\User;
use Illuminate\Auth\Notifications\ResetPassword;
use Illuminate\Auth\Notifications\VerifyEmail;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\Notification;
use Illuminate\Support\Facades\Password;
use Illuminate\Support\Facades\URL;
use Tests\TestCase;

class AccountsTest extends TestCase
{
    use RefreshDatabase;

    private const NEW_PASSWORD = 'Test-only-new-password';

    protected function setUp(): void
    {
        parent::setUp();
        Notification::fake();
        $this->withoutVite();
    }

    public function test_signup_can_create_a_company_or_save_just_a_website(): void
    {
        $payload = ['name'=>'Jordan','email'=>'jordan@example.test','password'=>self::NEW_PASSWORD,
            'password_confirmation'=>self::NEW_PASSWORD,'phone'=>'555-0101'];
        foreach (['javascript:alert(1)', 'https://user:password@example.com', 'not a website'] as $site) {
            $this->post('/signup', $payload + ['company_website'=>$site])->assertSessionHasErrors('company_website');
        }
        $this->assertDatabaseCount('users', 0);
        $this->post('/signup', $payload + ['company_website'=>'example.test'])->assertRedirect('/profile');
        $customer = User::sole();
        $this->assertNull($customer->organization);
        $this->assertSame('https://example.test', $customer->company_website);
        $this->patch('/profile', $payload + ['company'=>'Jordan Studio'])->assertSessionHasNoErrors();
        $this->assertSame('https://example.test', $customer->organization()->sole()->website);
        $this->patch('/profile', $payload + ['company'=>'','company_website'=>''])->assertSessionHasNoErrors();
        $this->assertSame('Jordan Studio', $customer->organization()->sole()->name);
        $this->post('/logout');
        $this->post('/signup', ['email'=>'second@example.test','company'=>'Jordan Studio',
            'company_website'=>'https://new.example.test'] + $payload)->assertRedirect('/profile');
        $this->assertDatabaseCount('organizations', 2);
        $this->assertSame('https://new.example.test', auth()->user()->organization()->sole()->website);
    }

    public function test_invitation_adds_missing_details_only_after_valid_token(): void
    {
        $customer = User::factory()->unverified()->create(['phone'=>'555-1234']);
        $token = Password::createToken($customer);
        $payload = ['setup'=>true,'email'=>$customer->email,'company'=>'Green Studio','company_website'=>'green.example',
            'phone'=>'555-0000','password'=>self::NEW_PASSWORD,'password_confirmation'=>self::NEW_PASSWORD];
        $this->post('/reset-password', ['token'=>'invalid'] + $payload)->assertSessionHasErrors('email');
        $this->assertDatabaseCount('organizations', 0);
        $this->post('/reset-password', ['token'=>$token] + $payload)->assertSessionHasNoErrors();
        $this->assertSame('555-1234', $customer->refresh()->phone);
        $this->assertSame('https://green.example', $customer->organization()->sole()->website);
        $this->assertGuest();
    }

    public function test_setup_can_supply_a_missing_website_for_an_existing_company(): void
    {
        $customer = User::factory()->unverified()->create(['company'=>'Green Studio']);
        $org = $customer->organization()->create(['name'=>'Green Studio']);
        $this->post('/reset-password', ['setup'=>true,'email'=>$customer->email,'company'=>'Duplicate',
            'company_website'=>'green.example','token'=>Password::createToken($customer),
            'password'=>self::NEW_PASSWORD,'password_confirmation'=>self::NEW_PASSWORD])->assertSessionHasNoErrors();
        $this->assertSame('https://green.example', $org->refresh()->website);
        $this->assertSame('Green Studio', $org->name);
        $this->assertDatabaseCount('organizations', 1);
    }

    public function test_admin_onboarding_shows_company_on_the_estimate(): void
    {
        $admin = User::factory()->create(['is_admin'=>true]);
        $this->actingAs($admin)->post('/admin/customers', ['name'=>'Robin','email'=>'robin@example.test',
            'company'=>'Landscaping LLC','company_website'=>'landscaping.example','return_to'=>'work'])
            ->assertSessionHasNoErrors();
        $user = User::whereEmail('robin@example.test')->sole();
        $this->assertSame('Landscaping LLC', $user->organization()->sole()->name);
        $this->get('/work/estimates/create?customer='.$user->id)->assertInertia(fn ($page) => $page
            ->where('customer.company','Landscaping LLC')->where('customer.company_website','https://landscaping.example'));
    }

    public function test_new_customer_can_set_a_password_once_without_auto_verification(): void
    {
        $admin = User::factory()->create(['is_admin'=>true]);
        $data = ['name'=>'Alex', 'email'=>'alex+new@example.test'];
        $this->actingAs($admin)->post('/admin/customers',$data)->assertSessionHasNoErrors();
        $customer = User::whereEmail($data['email'])->sole();
        $this->patch('/admin/customers/'.$customer->id,$data)->assertSessionHasNoErrors();
        $this->post('/admin/customers',['name'=>'Inactive','email'=>'inactive@example.test','is_active'=>false]);
        Notification::assertCount(1);
        $setup = Notification::sent($customer, \App\Notifications\CustomerSetup::class)->sole()->toMail($customer);
        $this->assertSame('Set Up Your Account',$setup->actionText);
        parse_str(parse_url($setup->actionUrl, PHP_URL_QUERY),$query);
        $this->assertSame($customer->email,$query['email']);
        auth()->logout();
        $this->get($setup->actionUrl)->assertOk();
        $payload = ['token'=>basename(parse_url($setup->actionUrl,PHP_URL_PATH)), 'email'=>$query['email'],
            'password'=>self::NEW_PASSWORD, 'password_confirmation'=>self::NEW_PASSWORD];
        $this->post('/reset-password',$payload)->assertSessionHasNoErrors();
        $this->assertTrue(Hash::check(self::NEW_PASSWORD,$customer->fresh()->password));
        $this->assertFalse($customer->fresh()->hasVerifiedEmail());
        $this->post('/reset-password',$payload)->assertSessionHasErrors('email');
    }

    private function verificationLink(User $user): string
    {
        return URL::temporarySignedRoute('verification.verify', now()->addHour(), [
            'id' => $user->id, 'hash' => sha1($user->email),
        ]);
    }

    public function test_signup_without_delivery_keeps_email_unverified_and_allows_portal(): void
    {
        config(['app.env' => 'production']);
        config(['mail.default' => 'array']);
        $this->post('/signup', [
            'name' => 'River', 'email' => 'river@example.test',
            'password' => self::NEW_PASSWORD, 'password_confirmation' => self::NEW_PASSWORD,
        ])->assertRedirect('/profile');
        $user = User::firstOrFail();
        $this->assertAuthenticatedAs($user);
        $this->get('/portal')->assertRedirect('/profile');
        $this->post('/email/verification-notification')->assertRedirect('/profile');
        Notification::assertNothingSent();
        $this->assertFalse($user->fresh()->hasVerifiedEmail());
    }

    public function test_signup_cannot_grant_admin_and_verification_rejects_tampered_links(): void
    {
        $this->post('/signup', [
            'name' => 'River', 'email' => 'river@example.test', 'is_admin' => true,
            'password' => self::NEW_PASSWORD, 'password_confirmation' => self::NEW_PASSWORD,
        ])->assertRedirect('/profile');
        $user = User::firstOrFail();
        $this->assertAuthenticatedAs($user);
        $this->assertFalse($user->is_admin);
        $this->assertNull($user->email_verified_at);
        Notification::assertSentTo($user, VerifyEmail::class);

        $link = $this->verificationLink($user);
        $this->get($link.'&changed=true')->assertForbidden();
        $this->get($this->verificationLink(User::factory()->unverified()->create()))->assertForbidden();
        $this->assertNull($user->fresh()->email_verified_at);
        $this->get($link)->assertOk()->assertSee('Verifying your email');
        $this->post($link.'&changed=true')->assertForbidden();
        $this->post($this->verificationLink(User::factory()->unverified()->create()))->assertForbidden();
        $this->assertNull($user->fresh()->email_verified_at);
        $this->post($link)->assertRedirect('/profile');
        $this->assertTrue($user->fresh()->hasVerifiedEmail());
        $this->post('/email/verification-notification')->assertRedirect('/profile');
        Notification::assertSentToTimes($user, VerifyEmail::class, 1);
    }

    public function test_guest_returns_to_original_verification_link_after_login(): void
    {
        $user = User::factory()->unverified()->create();
        $link = $this->verificationLink($user);
        $this->get($link)->assertRedirect('/login');
        $this->post('/login', ['email' => $user->email, 'password' => 'password'])->assertRedirect($link);
        $this->get($link)->assertOk()->assertSee('Verifying your email');
        $this->post($link)->assertRedirect('/profile');
        $this->assertTrue($user->fresh()->hasVerifiedEmail());
    }

    public function test_profile_is_private_and_users_cannot_edit_admin_fields(): void
    {
        $this->get('/profile')->assertRedirect('/login');
        $user = User::factory()->create(['admin_notes' => 'Confidential note']);
        $this->actingAs($user)->get('/profile')->assertOk()->assertDontSee('Confidential note');
        $this->patch('/profile', [
            'name' => 'Updated', 'email' => $user->email, 'phone' => '555-0101',
            'company' => 'Example Inc', 'is_admin' => true, 'admin_notes' => 'edited', 'is_active' => false,
        ])->assertRedirect('/profile');
        $this->assertDatabaseHas('users', [
            'id' => $user->id, 'name' => 'Updated', 'company' => 'Example Inc', 'phone' => '555-0101',
            'is_admin' => false, 'is_active' => true, 'admin_notes' => 'Confidential note',
        ]);
        $this->assertTrue($user->fresh()->hasVerifiedEmail());
        Notification::assertNothingSent();
    }

    public function test_email_change_requires_password_and_revokes_old_verification_and_reset_link(): void
    {
        config(['session.driver' => 'database']);
        $user = User::factory()->create();
        DB::table('sessions')->insert([
            'id' => 'other-device', 'user_id' => $user->id, 'payload' => '', 'last_activity' => time(),
        ]);
        $link = $this->verificationLink($user);
        $token = Password::createToken($user);
        $payload = ['name' => 'River', 'email' => 'new@example.test'];
        $this->actingAs($user)->patch('/profile', $payload)->assertSessionHasErrors('current_password');
        $this->patch('/profile', $payload + ['current_password' => 'wrong'])->assertSessionHasErrors('current_password');
        $this->assertTrue(Password::tokenExists($user, $token));
        $oldEmail = $user->email;
        $this->patch('/profile', $payload + ['current_password' => 'password'])->assertRedirect('/profile');
        $this->assertDatabaseMissing('password_reset_tokens', ['email' => $oldEmail]);
        $this->assertDatabaseMissing('sessions', ['id' => 'other-device']);
        $this->assertAuthenticatedAs($user);
        $this->assertSame($payload['email'], $user->fresh()->email);
        $this->assertNull($user->fresh()->email_verified_at);
        Notification::assertSentTo($user, VerifyEmail::class);
        $this->get($link)->assertForbidden();
    }

    public function test_reset_request_has_same_response_for_inactive_unknown_and_active_users(): void
    {
        $inactive = User::factory()->create(['is_active' => false]);
        $active = User::factory()->create();
        $this->get('/forgot-password')->assertOk();
        foreach ([$inactive->email, 'unknown@example.test', $active->email] as $address) {
            $this->post('/forgot-password', ['email' => $address])
                ->assertRedirect('/forgot-password')
                ->assertSessionHas('account_status', 'If this address belongs to an active account, check your inbox for a reset link.');
        }
        Notification::assertSentTo($active, ResetPassword::class);
        Notification::assertCount(1);
    }

    public function test_reset_is_single_use_and_removes_only_affected_sessions(): void
    {
        config(['session.driver' => 'database']);
        $user = User::factory()->create();
        $other = User::factory()->create();
        foreach ([$user, $other] as $person) {
            DB::table('sessions')->insert([
                'id' => 'old-'.$person->id, 'user_id' => $person->id,
                'payload' => '', 'last_activity' => time(),
            ]);
        }
        $this->post('/forgot-password', ['email' => $user->email]);
        $token = Notification::sent($user, ResetPassword::class)->first()->token;
        $this->get("/reset-password/$token?email=".urlencode($user->email))->assertOk();
        $payload = [
            'email' => $user->email, 'token' => $token,
            'password' => self::NEW_PASSWORD, 'password_confirmation' => self::NEW_PASSWORD,
        ];
        $this->post('/reset-password', ['token' => 'bad'] + $payload)->assertSessionHasErrors('email');
        $this->post('/reset-password', $payload)->assertRedirect('/forgot-password')->assertSessionHas('password_changed', true);
        $this->assertTrue(Hash::check(self::NEW_PASSWORD, $user->fresh()->password));
        $this->assertDatabaseMissing('sessions', ['id' => 'old-'.$user->id]);
        $this->assertDatabaseHas('sessions', ['id' => 'old-'.$other->id]);
        $this->post('/reset-password', $payload)->assertSessionHasErrors('email');
    }

    public function test_password_change_requires_current_password_and_revokes_reset_token(): void
    {
        $user = User::factory()->create();
        $token = Password::createToken($user);
        $data = ['password' => self::NEW_PASSWORD, 'password_confirmation' => self::NEW_PASSWORD];
        $this->actingAs($user)->put('/profile/password', $data)->assertSessionHasErrors('current_password');
        $this->put('/profile/password', $data + ['current_password' => 'password'])->assertRedirect('/profile');
        $this->assertAuthenticatedAs($user);
        $this->assertTrue(Hash::check(self::NEW_PASSWORD, $user->fresh()->password));
        $this->assertFalse(Password::tokenExists($user, $token));
    }

    public function test_inactive_accounts_cannot_login_reuse_sessions_or_reset_passwords(): void
    {
        $user = User::factory()->create(['is_active' => false]);
        $this->post('/login', ['email' => $user->email, 'password' => 'password'])->assertSessionHasErrors('email');
        $this->assertGuest();
        $this->post('/reset-password', [
            'email' => $user->email, 'token' => Password::createToken($user),
            'password' => self::NEW_PASSWORD, 'password_confirmation' => self::NEW_PASSWORD,
        ])->assertSessionHasErrors('email');
        $this->actingAs($user)->get('/portal')->assertRedirect('/login');
        $this->assertGuest();
    }
}
