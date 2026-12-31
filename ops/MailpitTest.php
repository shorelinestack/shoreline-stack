<?php

use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Tests\TestCase;

class MailpitTest extends TestCase
{
    use RefreshDatabase;

    public function test_local_inquiry_and_reply(): void
    {
        $this->assertTrue(app()->environment('testing'));
        $this->assertSame(['transport'=>'smtp','host'=>'127.0.0.1','port'=>1025,'timeout'=>4], config('mail.mailers.mailpit'));
        config(['mail.default'=>'mailpit','mail.studio'=>'studio@example.test']);
        $this->post('/requests', [
            'type'=>'quote', 'email'=>'alex@example.test', 'name'=>'Alex',
            'message'=>'Can you automate our inventory reports?',
        ])->assertSessionHas('received');
        $id = DB::table('inquiries')->sole()->id;
        $this->actingAs(User::factory()->create(['is_admin'=>true]))
            ->post("/admin/inquiries/$id/reply", [
                'subject'=>'Inventory reports demo', 'body'=>'Yes. What format do you use?',
                'request_id'=>(string) Str::uuid(),
            ])->assertSessionHas('admin_notice','Reply captured in Mailpit. No external email sent.');
    }
}
