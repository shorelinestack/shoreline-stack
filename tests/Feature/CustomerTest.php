<?php

namespace Tests\Feature;

use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Inertia\Testing\AssertableInertia as Assert;
use Tests\TestCase;

class CustomerTest extends TestCase
{
    use RefreshDatabase;

    private User $admin;
    private User $customer;
    private string $path;

    protected function setUp(): void
    {
        parent::setUp();
        $this->withoutVite();
        $this->admin = User::factory()->create(['is_admin' => true]);
        $this->customer = User::factory()->create(['admin_notes' => 'Private memo']);
        $this->path = '/admin/customers/'.$this->customer->id;
    }

    public function test_customer_records_require_active_admin_access_and_exclude_admin_targets(): void
    {
        $this->get($this->path)->assertRedirect('/login');
        $this->actingAs($this->customer)->get($this->path.'?tab=notes')->assertForbidden();
        $this->patch($this->path.'/notes', ['admin_notes' => 'overwrite'])->assertForbidden();
        $this->actingAs(User::factory()->create(['is_admin' => true, 'is_active' => false]))->get($this->path)->assertRedirect('/login');
        $this->actingAs($this->admin)->get('/admin/customers/'.$this->admin->id)->assertNotFound();
        $this->patch('/admin/customers/'.$this->admin->id.'/notes', ['admin_notes' => 'wrong'])->assertNotFound();
        $this->get($this->path.'?tab=other')->assertNotFound();
        $this->assertSame('Private memo', $this->customer->refresh()->admin_notes);
    }

    public function test_private_notes_are_saved_and_cleared_without_altering_contact_or_access(): void
    {
        $url = $this->path.'?tab=notes';
        $this->actingAs($this->admin)->get($url)->assertInertia(fn (Assert $page) => $page
            ->where('customer.admin_notes', 'Private memo')->missing('customer.password'));
        $this->patch($this->path.'/notes', ['admin_notes' => str_repeat('a', 4001)])->assertSessionHasErrors('admin_notes');
        $this->patch($this->path.'/notes', ['admin_notes' => 'Updated', 'is_active' => false, 'name' => 'Other'])->assertRedirect($url);
        $this->assertDatabaseHas('users', ['id' => $this->customer->id, 'name' => $this->customer->name, 'admin_notes' => 'Updated', 'is_active' => true]);
        $this->patch($this->path.'/notes', ['admin_notes' => null])->assertRedirect($url);
        $this->assertNull($this->customer->refresh()->admin_notes);
    }

    public function test_overview_and_history_are_scoped_to_one_customer(): void
    {
        $this->customer->organization()->create(['name' => 'Example studio']);
        foreach ([$this->customer, User::factory()->create()] as $user) {
            $title = $user->id === $this->customer->id ? 'Selected project' : 'Unrelated project';
            $owner = ['user_id' => $user->id, 'created_at' => now()];
            DB::table('inquiries')->insert($owner + ['type' => 'quote', 'message' => $title, 'name' => $user->name, 'email' => $user->email]);
            $project = DB::table('projects')->insertGetId($owner + ['title' => $title]);
            $offer = $owner + ['project_id' => $project, 'title' => $title, 'scope' => 'Build', 'terms' => 'Fixed', 'due_date' => today(), 'amount_cents' => 20000];
            DB::table('estimates')->insert($offer);
            $estimate = DB::table('estimates')->insertGetId($offer + ['status' => 'converted', 'decided_at' => now()]);
            foreach ([5000, 15000] as $amount) {
                DB::table('payments')->insert([
                    'label' => $title, 'project_id' => $project, 'amount_cents' => $amount, 'created_at' => now(),
                    'invoice_key' => hash('sha256', "$project-$amount"), 'invoice_url' => 'https://example.test/private-token',
                    'paid_at' => $amount === 5000 ? now() : null,
                ]);
            }
        }
        $this->actingAs($this->admin)->get($this->path)->assertOk()->assertInertia(fn (Assert $page) => $page
            ->component('Customer', false)->where('customer.organization.name', 'Example studio')
            ->missing('customer.admin_notes')->where('summary.inquiries', 1)->where('summary.pending', 1)
            ->where('summary.active', 1)->where('summary.paid', 5000)->where('summary.due', 15000)
            ->has('records.data', 5));
        foreach (['inquiries' => 1, 'estimates' => 2, 'projects' => 1, 'billing' => 2, 'activity' => 8] as $tab => $count) {
            $this->get($this->path.'?tab='.$tab)->assertOk()->assertSee('Selected project')
                ->assertDontSee('Unrelated project')->assertDontSee('private-token')
                ->assertInertia(fn (Assert $page) => $page->where('tab', $tab)->has('records.data', $count));
        }
    }

    public function test_contact_and_organization_edits_return_to_customer_and_keep_private_notes(): void
    {
        $this->actingAs($this->admin)->from($this->path)->patch($this->path, [
            'name' => 'New owner name', 'email' => $this->customer->email, 'is_active' => false,
        ])->assertRedirect($this->path);
        $this->assertDatabaseHas('users', [
            'id' => $this->customer->id, 'name' => 'New owner name', 'is_active' => false, 'admin_notes' => 'Private memo',
        ]);
        $this->from($this->path)->put($this->path.'/organization', ['name' => 'One studio'])->assertRedirect($this->path);
        $organization = $this->customer->organization()->sole();
        $this->get($this->path)->assertInertia(fn (Assert $page) => $page->where('customer.organization.name', 'One studio'));
        $this->from($this->path)->delete($this->path.'/organization/'.$organization->id, ['confirm' => true])->assertRedirect($this->path);
        $this->get($this->path)->assertInertia(fn (Assert $page) => $page->where('customer.organization', null));
    }

    public function test_activity_pagination_preserves_the_customer_and_tab(): void
    {
        for ($i = 1; $i <= 16; $i++) {
            DB::table('inquiries')->insert([
                'user_id' => $this->customer->id, 'type' => 'quote', 'message' => 'Example',
                'name' => $this->customer->name, 'email' => $this->customer->email, 'created_at' => today(),
            ]);
        }
        $this->actingAs($this->admin)->get($this->path.'?tab=activity')
            ->assertInertia(fn (Assert $page) => $page->has('records.data', 15)
                ->where('records.next_page_url', url($this->path).'?tab=activity&page=2'));
        $this->get($this->path.'?tab=activity&page=2')
            ->assertInertia(fn (Assert $page) => $page->has('records.data', 1)->where('records.next_page_url', null));
    }
}
