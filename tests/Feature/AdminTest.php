<?php

namespace Tests\Feature;

use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\Password;
use Inertia\Testing\AssertableInertia as Assert;
use Tests\TestCase;

class AdminTest extends TestCase
{
    use RefreshDatabase;

    private User $admin;
    private User $customer;
    private int $inquiry;

    public function test_console_requires_active_verified_admin_candidate_and_allows_revocation(): void
    {
        $user = User::factory()->unverified()->create();
        $command = "studio:inbox {$user->id}";
        $this->artisan($command)->assertFailed();
        $this->assertFalse((bool) $user->fresh()->is_admin);
        $user->markEmailAsVerified();
        $user->forceFill(['is_active' => false])->save();
        $this->artisan($command)->assertFailed();
        $user->forceFill(['is_active' => true])->save();
        $this->artisan($command)->expectsConfirmation("Grant full administrator access for account #$user->id ($user->email)?", 'yes')->assertSuccessful();
        $this->assertTrue((bool) $user->fresh()->is_admin);
        $user->forceFill(['is_active' => false])->save();
        $this->artisan("$command --revoke")->expectsConfirmation("Remove full administrator access for account #$user->id ($user->email)?", 'yes')->assertSuccessful();
        $this->assertFalse((bool) $user->fresh()->is_admin);
    }

    protected function setUp(): void
    {
        parent::setUp();
        $this->withoutVite();
        $this->admin = User::factory()->create(['is_admin' => true]);
        $this->customer = User::factory()->create(['company' => 'Fox Studio', 'admin_notes' => 'Private customer note']);
        $this->inquiry = DB::table('inquiries')->insertGetId([
            'name' => 'Potential customer', 'email' => 'guest@example.test',
            'type' => 'quote', 'message' => 'Build a dashboard', 'created_at' => now(), 'updated_at' => now(),
        ]);
    }

    public function test_guest_returns_to_requested_admin_view_after_admin_login(): void
    {
        $this->get('/admin?view=customers')->assertRedirect('/login');
        $this->post('/login', ['email' => $this->admin->email, 'password' => 'password'])
            ->assertRedirect('/admin?view=customers');
        $this->get('/admin?view=customers')->assertOk();
    }

    public function test_guests_and_customers_cannot_read_or_mutate_admin_data(): void
    {
        foreach ([null, $this->customer] as $actor) {
            if ($actor) {
                $this->actingAs($actor);
            }
            if ($actor) {
                $this->get('/admin')->assertForbidden();
                $this->get('/admin?view=customers')->assertForbidden();
            } else {
                $this->get('/admin')->assertRedirect('/login');
                $this->getJson('/admin')->assertForbidden();
            }
            $this->post('/admin/customers', [])->assertForbidden();
            $this->patch('/admin/customers/'.$this->customer->id, ['is_active' => false])->assertForbidden();
            $this->patch('/admin/inquiries/'.$this->inquiry, ['status' => 'closed'])->assertForbidden();
        }
        $this->assertDatabaseHas('users', ['id' => $this->customer->id, 'is_active' => true]);
        $this->assertDatabaseHas('inquiries', ['id' => $this->inquiry, 'status' => 'new']);
        $this->actingAs(User::factory()->create(['is_admin' => true, 'is_active' => false]))
            ->get('/admin')->assertRedirect('/login');
    }

    public function test_dashboard_counts_search_status_filters_and_sensitive_columns(): void
    {
        $this->actingAs($this->admin)->get('/admin?q=dashboard&status=new')
            ->assertOk()->assertHeaderContains('Cache-Control', 'no-store')
            ->assertInertia(fn (Assert $page) => $page->component('Admin', false)
                ->where('counts.inquiries', 1)->where('counts.estimates', 0)
                ->where('counts.projects', 0)->where('counts.payments', 0)
                ->has('records.data', 1)->has('accounts', 1)
                ->missing('accounts.0.password')->missing('accounts.0.admin_notes'));
        $this->get('/admin?status=closed')->assertInertia(fn (Assert $page) => $page->has('records.data', 0));
        $this->get('/admin?view=customers&q=Fox')->assertInertia(fn (Assert $page) => $page
            ->has('records.data', 1)->where('records.data.0.id', $this->customer->id)
            ->where('records.data.0.admin_notes', 'Private customer note')
            ->missing('records.data.0.password')->missing('records.data.0.remember_token'));
    }

    public function test_sidebar_destinations_are_admin_only(): void
    {
        foreach (['estimates', 'projects', 'invoices', 'payments', 'settings'] as $section) {
            $path = '/admin/'.$section;
            $this->actingAs($this->customer)->get($path)->assertForbidden();
            $this->actingAs($this->admin)->get($path)->assertOk()
                ->assertHeaderContains('Cache-Control', 'no-store')
                ->assertInertia(fn (Assert $page) => $page->component('Ledger', false)
                    ->where('section', $section)->where('studio.new', 1));
        }
    }

    public function test_admin_creates_a_customer_but_cannot_set_their_password_or_make_them_admin(): void
    {
        $this->actingAs($this->admin);
        $details = ['name' => 'River', 'email' => 'river@example.test', 'company' => 'River Studio'];
        $this->post('/admin/customers', $details + ['password' => 'unauthorized', 'is_admin' => true])
            ->assertSessionHasErrors(['password', 'is_admin']);
        $this->assertDatabaseMissing('users', ['email' => $details['email']]);
        $this->post('/admin/customers', $details)->assertSessionHas('admin_notice');
        $this->assertDatabaseHas('users', $details + ['is_active' => true, 'is_admin' => false, 'email_verified_at' => null]);
        $this->post('/admin/customers', $details)->assertSessionHasErrors('email');
        $this->patch('/admin/customers/'.$this->admin->id, $details)->assertNotFound();
    }

    public function test_deactivation_clears_sessions_and_reset_links_then_reactivation_allows_login(): void
    {
        config(['session.driver' => 'database']);
        $user = $this->customer;
        $token = Password::createToken($user);
        DB::table('sessions')->insert([
            'id' => 'old-session', 'user_id' => $user->id, 'payload' => '', 'last_activity' => time(),
        ]);
        $url = '/admin/customers/'.$user->id;
        $details = $user->only(['name', 'email']) + ['phone' => '555-0111', 'admin_notes' => 'Follow up'];
        $this->actingAs($this->admin)->patch($url, $details + ['is_active' => false])->assertSessionHas('admin_notice');
        $this->assertDatabaseMissing('sessions', ['id' => 'old-session']);
        $this->assertFalse(Password::tokenExists($user, $token));
        $this->assertDatabaseHas('users', $details + ['is_active' => false]);
        $this->patch($url, $details + ['is_active' => true])->assertSessionHas('admin_notice');
        $this->post('/logout');
        $this->post('/login', ['email' => $user->email, 'password' => 'password'])->assertRedirect('/profile');
        $this->assertAuthenticatedAs($user);
    }

    public function test_workspace_creates_an_active_customer_and_selects_only_that_customer(): void
    {
        $data = ['name' => 'Taylor Demo', 'email' => 'new-work@example.test', 'return_to' => 'work'];
        $this->actingAs($this->customer)->post('/admin/customers', $data)->assertForbidden();
        $response = $this->actingAs($this->admin)->post('/admin/customers', $data);
        $customer = User::where('email', $data['email'])->sole();
        $response->assertRedirect('/work?customer='.$customer->id)->assertSessionHas('work_notice');
        $this->assertTrue($customer->is_active);
        $this->assertFalse($customer->is_admin);
        $this->post('/admin/customers', $data)->assertSessionHasErrors('email');
    }

    public function test_onboarding_validates_project_before_creating_either_record(): void
    {
        $data = ['return_to' => 'work', 'name' => 'Demo', 'email' => 'demo-project@example.test', 'start_date' => '2030-01-02'];
        $this->actingAs($this->admin)->post('/admin/customers', $data)->assertSessionHasErrors('title');
        $data['title'] = 'First project';
        $this->post('/admin/customers', $data + ['preview_url' => 'https://secret@example.test'])->assertSessionHasErrors('preview_url');
        $this->assertDatabaseMissing('users', ['email' => $data['email']]);
        $response = $this->post('/admin/customers', $data + ['preview_url' => 'https://preview.example.test']);
        $user = User::where('email', $data['email'])->sole();
        $project = $user->projects()->sole();
        $this->assertSame('2030-01-02', $project->start_date);
        $this->assertSame('First project', $project->title);
        $response->assertRedirect('/work?customer='.$user->id.'&project='.$project->id);
    }

    public function test_admin_email_change_revokes_credentials_and_verification(): void
    {
        $user = $this->customer;
        $this->actingAs($this->admin)->patch('/admin/customers/'.$user->id, [
            'name' => $user->name, 'email' => 'new@example.test',
        ])->assertSessionHas('admin_notice');
        $user->refresh();
        $this->assertFalse(Hash::check('password', $user->password));
        $this->assertNull($user->email_verified_at);
        $this->assertNull($user->remember_token);
    }

    public function test_assigning_an_inquiry_exposes_only_its_public_fields_to_the_owner(): void
    {
        $fields = ['status' => 'contacted', 'user_id' => $this->customer->id, 'admin_notes' => 'Private inquiry note'];
        $this->actingAs($this->admin)->patch('/admin/inquiries/'.$this->inquiry, $fields)
            ->assertSessionHas('admin_notice');
        $this->assertDatabaseHas('inquiries', ['id' => $this->inquiry] + $fields);
        $this->actingAs($this->customer)->get('/requests')->assertOk()->assertSee('Build a dashboard')
            ->assertDontSee('Private inquiry note')->assertDontSee('Private customer note');
        $this->actingAs(User::factory()->create())->get('/requests')->assertDontSee('Build a dashboard');
    }

    public function test_cannot_link_invalid_accounts_or_move_inquiry_with_open_estimate(): void
    {
        $this->actingAs($this->admin);
        $url = '/admin/inquiries/'.$this->inquiry;
        $this->patch($url, ['status' => 'invalid', 'user_id' => $this->admin->id])
            ->assertSessionHasErrors(['status', 'user_id']);
        $this->patch($url, ['status' => 'new', 'user_id' => User::factory()->create(['is_active' => false])->id])
            ->assertSessionHasErrors('user_id');
        $this->patch($url, ['status' => 'estimating', 'user_id' => $this->customer->id])
            ->assertSessionHas('admin_notice');
        DB::table('estimates')->insert([
            'project_id' => DB::table('projects')->insertGetId(['user_id' => $this->customer->id, 'title' => 'Estimate']),
            'user_id' => $this->customer->id, 'inquiry_id' => $this->inquiry, 'title' => 'Estimate',
            'amount_cents' => 12500, 'due_date' => now()->addMonth(), 'scope' => 'Website', 'terms' => 'Upon completion',
        ]);
        $this->patch($url, ['status' => 'closed', 'user_id' => null])->assertSessionHasErrors('user_id');
        $this->assertDatabaseHas('inquiries', ['id' => $this->inquiry, 'status' => 'estimating', 'user_id' => $this->customer->id]);
    }
}
