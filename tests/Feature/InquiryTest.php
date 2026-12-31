<?php

namespace Tests\Feature;

use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Mail;
use Illuminate\Support\Facades\Notification;
use Illuminate\Support\Str;
use Inertia\Testing\AssertableInertia as Assert;
use Tests\TestCase;

class InquiryTest extends TestCase
{
    use RefreshDatabase;

    private User $admin;
    private int $id;
    private string $url;

    protected function setUp(): void
    {
        parent::setUp();
        $this->withoutVite();
        $this->admin = User::factory()->create(['is_admin' => true]);
        $this->id = DB::table('inquiries')->insertGetId([
            'name' => 'Alex Lee', 'email' => 'alex@example.test', 'type' => 'quote',
            'message' => 'Need a website', 'admin_notes' => 'Original private note',
            'created_at' => now(), 'updated_at' => now(),
        ]);
        $this->url = '/admin/inquiries/'.$this->id;
    }

    public function test_guest_estimate_creates_customer_and_project_once_and_requires_explicit_link_for_matches(): void
    {
        $this->actingAs($this->admin);
        $url = "/work/inquiries/$this->id/estimate";
        $data = ['create_customer'=>true];
        $existing = User::factory()->create(['email'=>'alex@example.test']);
        $this->post($url, $data)->assertSessionHasErrors('user_id');
        $this->assertDatabaseMissing('projects', ['user_id'=>$existing->id]);
        DB::table('inquiries')->where('id',$this->id)->update(['email'=>'new@example.test','status'=>'archived']);
        $this->post($url, $data)->assertSessionHasErrors('inquiry');
        $this->assertDatabaseMissing('users', ['email'=>'new@example.test']);
        DB::table('inquiries')->where('id',$this->id)->update(['status'=>'new']);
        $this->post($url, $data)->assertSessionHasNoErrors()->assertRedirect();
        $customer = User::where('email','new@example.test')->sole();
        $this->assertSame('Alex Lee', $customer->name);
        $this->assertFalse((bool) $customer->is_admin);
        $this->assertNull($customer->email_verified_at);
        $this->post($url, $data)->assertSessionHasErrors('user_id');
        $this->assertDatabaseHas('inquiries', ['id'=>$this->id,'user_id'=>$customer->id,'project_id'=>$customer->projects()->sole()->id]);
        $this->assertDatabaseCount('estimates', 0);
    }

    public function test_begin_estimate_links_one_project_without_sending_and_reuses_it_on_retry(): void
    {
        $owner = User::factory()->create(['name'=>'Robin Sample']);
        DB::table('inquiries')->where('id',$this->id)->update(['user_id'=>$owner->id]);
        $url = "/work/inquiries/$this->id/estimate";
        $data = ['user_id'=>$owner->id];
        $this->actingAs($owner)->post($url, $data)->assertForbidden();
        $this->actingAs($this->admin)->post($url, ['user_id'=>User::factory()->create()->id])->assertNotFound();
        $this->post($url, $data)->assertRedirect();
        $project = $owner->projects()->sole();
        $this->assertSame('Robin Sample - INQ-03388', $project->title);
        $this->post($url, $data)->assertRedirect(route('estimates.create', [
            'customer'=>$owner->id, 'project'=>$project->id, 'inquiry'=>$this->id,
        ]));
        $this->assertDatabaseHas('inquiries', ['id'=>$this->id,'project_id'=>$project->id,'status'=>'estimating']);
        $this->assertDatabaseCount('projects', 1);
        $this->assertDatabaseCount('estimates', 0);
        $this->assertDatabaseCount('inquiry_history', 2);
    }

    public function test_only_admins_can_remove_notes_from_the_correct_inquiry(): void
    {
        $payload = ['request_id'=>(string) Str::uuid(), 'body'=>'Delete this private text'];
        $this->actingAs($this->admin)->post("$this->url/notes", $payload)->assertRedirect();
        $id = DB::table('inquiry_history')->sole()->id;
        $path = "$this->url/notes/$id";
        $this->actingAs(User::factory()->create())->delete($path)->assertForbidden();
        $this->actingAs($this->admin);
        $other = DB::table('inquiries')->insertGetId(['name'=>'Test','email'=>'other@example.test','type'=>'quote','message'=>'Other','created_at'=>now(),'updated_at'=>now()]);
        $this->delete("/admin/inquiries/$other/notes/$id")->assertNotFound();
        $this->delete($path)->assertRedirect($this->url);
        $this->assertDatabaseMissing('inquiry_history', ['body'=>$payload['body']]);
        $audit = DB::table('inquiry_history')->sole();
        $this->assertSame($this->admin->id, $audit->author_id);
        $this->assertSame('activity', $audit->type);
        $this->get($this->url)->assertInertia(fn (Assert $page) => $page->has('history', 0));
        $this->delete("$this->url/notes/$audit->id")->assertNotFound();
        $this->post("$this->url/notes", $payload)->assertSessionHasErrors('body');
        $this->assertDatabaseMissing('inquiry_history', ['body'=>$payload['body']]);
        $this->delete("$this->url/notes/original")->assertRedirect($this->url);
        $this->assertDatabaseHas('inquiries', ['id'=>$this->id, 'admin_notes'=>null]);
    }

    public function test_employee_assignment_is_separate_from_customer_and_restricted_to_active_admins(): void
    {
        $customer = User::factory()->create();
        $inactive = User::factory()->create(['is_admin'=>true, 'is_active'=>false]);
        $this->actingAs($this->admin);
        foreach ([$customer, $inactive] as $invalid) {
            $this->patch($this->url, ['employee_id'=>$invalid->id, 'status'=>'new'])->assertSessionHasErrors('employee_id');
        }
        $this->patch($this->url, ['employee_id'=>$this->admin->id, 'status'=>'contacted'])->assertRedirect();
        $this->assertDatabaseHas('inquiries', ['id'=>$this->id,'user_id'=>null,'employee_id'=>$this->admin->id,'status'=>'contacted']);
        $this->assertStringContainsString('Employee changed from unassigned to '.$this->admin->name, DB::table('inquiry_history')->where('inquiry_id',$this->id)->value('body'));
    }

    public function test_multiple_inquiries_share_one_project_without_creating_estimates(): void
    {
        $owner = User::factory()->create();
        DB::table('inquiries')->where('id', $this->id)->update(['user_id'=>$owner->id]);
        $second = DB::table('inquiries')->insertGetId([
            'user_id'=>$owner->id, 'name'=>$owner->name, 'email'=>$owner->email,
            'type'=>'quote', 'message'=>'Add a gallery', 'created_at'=>now(), 'updated_at'=>now(),
        ]);
        $this->actingAs($this->admin)->post('/work/projects', [
            'user_id'=>$owner->id, 'inquiry'=>$this->id, 'title'=>'Website', 'request_id'=>(string) Str::uuid(),
        ])->assertSessionHasNoErrors()->assertRedirect();
        $project = $owner->projects()->sole();
        $link = ['user_id'=>$owner->id, 'project_id'=>$project->id, 'inquiry'=>$second];
        $this->post('/work/projects/link', $link)->assertSessionHasNoErrors()->assertRedirect();
        $this->post('/work/projects/link', $link)->assertSessionHasErrors('project_id');
        $this->assertSame(2, DB::table('inquiries')->where('project_id', $project->id)->count());
        $this->assertDatabaseCount('projects', 1);
        $this->assertDatabaseCount('estimates', 0);
        $this->get('/work?customer='.$owner->id)->assertInertia(fn (Assert $page) =>
            $page->has('projectInquiries.'.$project->id, 2));
        $other = User::factory()->create();
        DB::table('inquiries')->where('id', $second)->update(['user_id'=>$other->id, 'project_id'=>null]);
        $this->post('/work/projects/link', ['user_id'=>$other->id] + $link)->assertSessionHasErrors('project_id');
        $this->actingAs($owner)->post('/work/projects/link', $link)->assertForbidden();
    }

    public function test_contact_and_email_use_the_same_reference_without_padding_the_record_count(): void
    {
        Notification::fake();
        $this->assertSame(3388, $this->id);
        $this->post('/requests', [
            'name' => 'Taylor', 'email' => 'taylor@example.test', 'type' => 'quote',
            'message' => 'Website redesign',
        ])->assertSessionHas('reference', 'INQ-03389');
        $this->assertDatabaseCount('inquiries', 2);
        Notification::assertSentOnDemand(\App\Notifications\StudioNotice::class,
            fn ($notice) => str_contains($notice->message, 'INQ-03389'));
    }

    public function test_only_admins_can_view_or_act_on_an_inquiry(): void
    {
        $this->get($this->url)->assertRedirect('/login');
        $this->actingAs(User::factory()->create())->get($this->url)->assertForbidden();
        foreach (['customer', 'reply', 'notes'] as $action) {
            $this->post("$this->url/$action")->assertForbidden();
        }
        $this->assertDatabaseCount('inquiry_history', 0);
        $this->actingAs($this->admin)->get('/admin/inquiries/999')->assertNotFound();
        $this->get($this->url)->assertOk()->assertHeaderContains('Cache-Control', 'no-store')
            ->assertInertia(fn (Assert $page) => $page->component('Inquiry', false)
                ->where('inquiry.id', $this->id)->where('simulatedMail', true)
                ->has('accounts', 1)->missing('accounts.0.password')->missing('accounts.0.admin_notes'));
    }

    public function test_conversion_preserves_guest_details_without_sending_mail_or_claiming_other_requests(): void
    {
        Notification::fake();
        $other = DB::table('inquiries')->insertGetId([
            'name' => 'Alex Lee', 'email' => 'alex@example.test', 'type' => 'quote', 'message' => 'Second request',
        ]);
        $this->actingAs($this->admin)->post("$this->url/customer")->assertRedirect($this->url);
        $customer = User::whereEmail('alex@example.test')->firstOrFail();
        $this->assertFalse($customer->is_admin);
        $this->assertNull($customer->email_verified_at);
        $this->assertDatabaseHas('inquiries', [
            'id' => $this->id, 'name' => 'Alex Lee', 'user_id' => $customer->id, 'admin_notes' => 'Original private note',
        ]);
        $this->assertDatabaseHas('inquiries', ['id' => $other, 'user_id' => null]);
        $this->post("$this->url/customer")->assertSessionHasErrors('user_id');
        $this->assertDatabaseCount('inquiry_history', 1);
        Notification::assertNothingSent();
    }

    public function test_existing_customer_requires_explicit_assignment_and_history_remains_private(): void
    {
        $customer = User::factory()->create(['email' => 'Alex@example.test']);
        $this->actingAs($this->admin)->post("$this->url/customer")->assertSessionHasErrors('user_id');
        $this->assertDatabaseHas('inquiries', ['id' => $this->id, 'user_id' => null]);
        $patch = ['status' => 'contacted', 'user_id' => $customer->id];
        $this->patch($this->url, $patch)->assertSessionHasNoErrors();
        $this->patch($this->url, $patch)->assertSessionHasNoErrors();
        $note = ['request_id' => (string) Str::uuid(), 'body' => 'Staff eyes only'];
        $this->post("$this->url/notes", $note)->assertRedirect($this->url);
        $this->post("$this->url/notes", $note)->assertRedirect($this->url);
        $this->get($this->url)->assertInertia(fn (Assert $page) => $page->has('history', 2)
            ->where('history.0.author', $this->admin->name)->where('history.0.body', $note['body'])
            ->where('history.1.type', 'activity')->missing('history.0.request_id'));
        $this->actingAs($customer)->get('/requests')->assertSee('Need a website')
            ->assertDontSee('Staff eyes only')->assertDontSee('Original private note');
    }

    public function test_reply_uses_original_address_and_never_sends_externally_in_testing(): void
    {
        config(['mail.default' => 'smtp']);
        $this->actingAs($this->admin);
        $fields = ['request_id' => (string) Str::uuid(), 'subject' => 'Re: New website', 'body' => 'Can we meet?',
            'recipient' => 'unexpected@example.test'];
        $this->post("$this->url/reply", $fields)->assertRedirect($this->url);
        $this->post("$this->url/reply", $fields)->assertRedirect($this->url);
        $messages = Mail::mailer('array')->getSymfonyTransport()->messages();
        $this->assertCount(1, $messages);
        $message = $messages->first()->getOriginalMessage();
        $this->assertSame('alex@example.test', $message->getTo()[0]->getAddress());
        $this->assertSame($fields['body'], $message->getTextBody());
        $this->assertDatabaseHas('inquiry_history', ['type' => 'reply', 'delivery' => 'simulated']);
        $this->post("$this->url/reply", ['body' => 'Changed'] + $fields)->assertSessionHasErrors('body');
        $this->post("$this->url/reply", ['subject' => "Hi\nCc: bad"] + $fields)->assertSessionHasErrors('subject');
        $this->post("$this->url/notes")->assertSessionHasErrors(['body', 'request_id']);
        $this->assertDatabaseCount('inquiry_history', 1);
    }

    public function test_transport_outcomes_are_recorded_and_retries_cannot_resend_failed_replies(): void
    {
        $this->app['env'] = 'production';
        config(['mail.default' => 'smtp']);
        $this->actingAs($this->admin);
        Mail::shouldReceive('mailer')->with('smtp')->twice()->andReturnSelf();
        Mail::shouldReceive('raw')->once()->andThrow(new \RuntimeException('Private token'));
        Mail::shouldReceive('raw')->once()->andReturn(new \stdClass);
        $token = Str::random(40);
        $this->withSession(['_token' => $token]);
        $fields = ['_token' => $token, 'request_id' => (string) Str::uuid(), 'subject' => 'Re: Website', 'body' => 'Hello'];
        $this->post("$this->url/reply", $fields)->assertSessionHas('admin_notice', fn ($notice) => !str_contains($notice, 'Private token'));
        $this->post("$this->url/reply", $fields)->assertRedirect($this->url);
        $this->assertDatabaseHas('inquiry_history', ['delivery' => 'failed']);
        $this->post("$this->url/reply", ['request_id' => (string) Str::uuid()] + $fields)->assertRedirect($this->url);
        $this->assertDatabaseHas('inquiry_history', ['delivery' => 'submitted']);
    }
}
