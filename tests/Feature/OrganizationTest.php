<?php

namespace Tests\Feature;

use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class OrganizationTest extends TestCase
{
    use RefreshDatabase;

    public function test_customer_can_convert_and_edit_but_only_an_admin_can_reverse(): void
    {
        $this->withoutVite();
        $owner = User::factory()->create(['company'=>'Old company']);
        $other = User::factory()->create();
        $admin = User::factory()->create(['is_admin'=>true]);
        $base = "/admin/customers/$owner->id/organization";
        $profile = '/profile/organization';
        $fields = ['name'=>'Sample Inc', 'address'=>'Private address', 'website'=>'https://example.test'];
        $this->actingAs($owner)->get('/profile')->assertInertia(fn ($p) => $p->where('organization', null));
        $this->put($profile, ['name'=>''])->assertSessionHasErrors('name');
        $this->put($profile, $fields + ['owner_id'=>$other->id])->assertSessionHasErrors('owner_id');
        $this->put($profile, $fields)->assertSessionHasNoErrors();
        $org = $owner->organization()->sole();
        $this->put($profile, $fields)->assertSessionHasErrors('name');
        $this->put($profile, ['organization_id'=>$org->id, 'name'=>'Fox Industries'])->assertSessionHasNoErrors();
        $this->delete("$base/$org->id", ['confirm'=>true])->assertForbidden();
        $this->actingAs($other)->put($base, $fields)->assertForbidden();
        $this->get('/profile')->assertDontSee('Private address');
        $this->put($profile, $fields + ['organization_id'=>$org->id])->assertSessionHasErrors('name');
        $this->actingAs($admin)->get('/admin?view=customers&type=organization&q=Fox')->assertInertia(
            fn ($p) => $p->has('records.data', 1)->where('records.data.0.organization.name', 'Fox Industries'));
        $this->delete("$base/$org->id")->assertSessionHasErrors('confirm');
        $this->delete("$base/$org->id", ['confirm'=>true])->assertSessionHasNoErrors();
        $this->assertDatabaseHas('organizations', ['id'=>$org->id,'archived_by'=>$admin->id,'active'=>null,'address'=>'Private address']);
        $this->assertNull($owner->organization()->first());
        $this->put($base, ['name'=>'Second Studio'])->assertSessionHasNoErrors();
        $second = $owner->organization()->sole();
        $this->put($base, ['organization_id'=>$second->id,'name'=>'New Studio'])->assertSessionHasNoErrors();
        $this->delete("$base/$org->id", ['confirm'=>true])->assertNotFound();
        $this->get('/admin?view=customers&type=individual')->assertInertia(
            fn ($p) => $p->has('records.data',1)->where('records.data.0.id', $other->id));
        $this->actingAs($owner)->get('/profile')->assertSee('New Studio')->assertDontSee('Private address');
    }
}
