<?php

namespace Tests\Feature;

use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class InquiryOnlyTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        $this->withoutVite();
        config(['app.inquiry_only'=>true]);
    }

    public function test_customer_access_pauses_and_staff_can_still_sign_in(): void
    {
        foreach (['login','signup','forgot-password','reset-password/token'] as $path) {
            $this->get('/'.$path)->assertRedirect('/portal');
        }
        $this->get('/portal')->assertOk()->assertInertia(fn ($page) => $page->where('inquiryOnly', true)->where('section', 'portal'));
        $customer = User::factory()->create();
        $credentials = ['email'=>$customer->email,'password'=>'password'];
        $this->post('/signup')->assertForbidden();
        $this->post('/login', $credentials)->assertForbidden();
        $this->post('/admin/login', $credentials)->assertSessionHasErrors('email');
        $this->assertGuest();
        $this->actingAs($customer)->get('/profile')->assertRedirect('/portal');
        $this->assertGuest();
        $admin = User::factory()->create(['is_admin'=>true]);
        $this->get('/admin/login')->assertOk();
        $this->post('/admin/login', ['email'=>$admin->email,'password'=>'password'])->assertRedirect('/admin');
        $this->assertAuthenticatedAs($admin);
        $this->get('/admin')->assertOk();
    }

    public function test_guest_can_submit_an_inquiry(): void
    {
        $this->get('/contact')->assertOk();
        $this->post('/requests', ['name'=>'Guest','email'=>'guest@example.test','message'=>'Website quote','type'=>'quote'])
            ->assertRedirect('/contact')->assertSessionHas('reference');
        $this->assertDatabaseHas('inquiries', ['email'=>'guest@example.test','user_id'=>null]);
    }
}
