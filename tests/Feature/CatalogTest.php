<?php

namespace Tests\Feature;

use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Inertia\Testing\AssertableInertia as Assert;
use Tests\TestCase;

class CatalogTest extends TestCase
{
    use RefreshDatabase;

    private const ENTRY = [
        'name' => 'Import review', 'code' => 'csv-review', 'rate' => '32.05',
        'unit' => 'hour', 'tax_note' => 'Check with the accountant.',
    ];

    protected function setUp(): void
    {
        parent::setUp();
        $this->withoutVite();
    }

    public function test_only_active_administrators_can_read_and_modify_the_catalog(): void
    {
        $this->get('/admin/catalog')->assertRedirect('/login');
        $id = DB::table('service_catalog')->first()->id;
        foreach ([null, User::factory()->create()] as $actor) {
            if ($actor) {
                $this->actingAs($actor)->get('/admin/catalog')->assertForbidden();
            }
            $this->post('/admin/catalog', self::ENTRY)->assertForbidden();
            $this->patch("/admin/catalog/$id", self::ENTRY)->assertForbidden();
            $this->patch("/admin/catalog/$id/availability", ['active' => false])->assertForbidden();
        }
        $this->assertDatabaseMissing('service_catalog', ['code' => 'CSV-REVIEW']);
        $this->assertDatabaseHas('service_catalog', ['id' => $id, 'active' => true]);
    }

    public function test_starter_prices_and_private_guidance_are_available_to_admins(): void
    {
        $this->actingAs(User::factory()->create(['is_admin' => true]))
            ->get('/admin/catalog')->assertOk()->assertInertia(fn (Assert $page) => $page
                ->component('Catalog', false)->has('services', 9)
                ->has('services.0.tax_note')->missing('services.0.created_at'));
        $this->assertDatabaseHas('service_catalog', ['code' => 'DEV-HOUR', 'unit' => 'hour', 'rate_cents' => 5000]);
        $this->assertDatabaseHas('service_catalog', ['code' => 'FIX-SMALL', 'unit' => 'fixed', 'rate_cents' => 2500]);
        $this->assertDatabaseHas('service_catalog', ['code' => 'HOST', 'unit' => 'month', 'rate_cents' => null]);
    }

    public function test_save_change_to_quote_archive_and_restore(): void
    {
        $this->actingAs(User::factory()->create(['is_admin' => true]));
        $this->post('/admin/catalog', self::ENTRY)->assertRedirect('/admin/catalog')->assertSessionHas('admin_notice');
        $id = DB::table('service_catalog')->where('code', 'CSV-REVIEW')->sole()->id;
        $this->assertDatabaseHas('service_catalog', ['id' => $id, 'rate_cents' => 3205]);
        $this->patch("/admin/catalog/$id", ['rate' => '', 'unit' => 'month', 'tax_note' => null] + self::ENTRY)
            ->assertSessionHasNoErrors();
        $this->assertDatabaseHas('service_catalog', ['id' => $id, 'unit' => 'month', 'rate_cents' => null, 'tax_note' => null]);
        foreach ([false, false, true] as $active) {
            $this->patch("/admin/catalog/$id/availability", compact('active'))->assertRedirect('/admin/catalog');
            $this->assertDatabaseHas('service_catalog', ['id' => $id, 'active' => $active]);
        }
        $this->patch('/admin/catalog/99999', self::ENTRY)->assertNotFound();
    }

    public function test_invalid_data_and_duplicate_codes_are_rejected(): void
    {
        $this->actingAs(User::factory()->create(['is_admin' => true]));
        $this->post('/admin/catalog', [
            'name' => '', 'code' => 'dev-hour', 'rate' => '1.234', 'rate_cents' => 250,
            'active' => false, 'unit' => 'year', 'tax_note' => str_repeat('x', 501),
        ])->assertSessionHasErrors(['name', 'code', 'rate_cents', 'active', 'unit', 'tax_note']);
        foreach (['0', '1.234', '-1', '1e9', '100000000'] as $rate) {
            $this->post('/admin/catalog', compact('rate') + self::ENTRY)->assertSessionHasErrors('rate');
        }
        $this->assertDatabaseCount('service_catalog', 9);
    }
}
