<?php
namespace Tests\Feature;

use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class StudioTest extends TestCase
{
    use RefreshDatabase;

    public function test_guest_quote_and_private_inbox(): void
    {
        $this->post('/requests', ['type'=>'quote','name'=>'Guest','email'=>'guest@example.com','message'=>'Guest inquiry'])->assertRedirect('/contact');
        $this->assertDatabaseHas('inquiries',['user_id'=>null,'type'=>'quote']);
        $this->get('/inbox')->assertForbidden();
        $user=User::factory()->create();
        $this->actingAs($user)->get('/requests')->assertDontSee('Guest inquiry');
        $this->get('/inbox')->assertForbidden();
        $user->is_admin=true;
        $user->save();
        $this->get('/inbox')->assertOk()->assertSee('Guest inquiry');
    }

    public function test_customer_request_uses_authenticated_identity(): void
    {
        $this->get('/requests/create')->assertRedirect('/login');
        $user = User::factory()->create();
        $this->actingAs($user)->get('/contact?type=consultation')->assertRedirect('/requests/create?type=consultation');
        $this->get('/requests/create')->assertOk();
        $this->post('/requests', ['type'=>'support','message'=>'Please help','email'=>'other@example.com','name'=>'Other'])
            ->assertRedirect('/requests')->assertSessionHas('reference');
        $this->assertDatabaseHas('inquiries', ['user_id'=>$user->id,'email'=>$user->email,'name'=>$user->name]);
    }

    public function test_meeting_hours_and_isolation(): void
    {
        $customer=User::factory()->create();
        $this->actingAs($customer);
        $input=['type'=>'consultation','name'=>'Test','email'=>$customer->email,'message'=>'Private project','platform'=>'Zoom'];
        $this->post('/requests',$input+['preferred_at'=>'2035-06-21T22:00'])->assertSessionHasErrors('preferred_at');
        $this->post('/requests',$input+['preferred_at'=>'2035-06-21T21:30'])->assertRedirect('/requests');
        $this->assertDatabaseHas('inquiries',['preferred_at'=>'2035-06-22 01:30:00']);
        $this->get('/requests')->assertSee('Private project');
        $this->actingAs(User::factory()->create())->get('/requests')->assertDontSee('Private project');
    }
}
