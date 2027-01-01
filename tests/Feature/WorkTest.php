<?php

namespace Tests\Feature;

use App\Events\WorkChanged;
use App\Models\Estimate;
use App\Models\Payment;
use App\Models\Project;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Event;
use Illuminate\Support\Str;
use Tests\TestCase;

final class WorkTest extends TestCase
{
    use RefreshDatabase;

    private User $admin;

    private User $owner;

    protected function setUp(): void
    {
        parent::setUp();
        $this->withoutVite();
        $this->admin = User::factory()->create(['is_admin' => true]);
        $this->owner = User::factory()->create(['admin_notes' => 'Private customer memo']);
    }

    public function test_signed_stripe_event_is_encrypted_idempotent_and_only_settles_a_matching_invoice(): void
    {
        Event::fake([WorkChanged::class]);
        $project = $this->acceptOffer();
        $invoice = $this->invoice();
        $this->actingAs($this->admin)->post("/work/projects/$project->id/payments",$invoice)->assertSessionHasNoErrors();
        $data = ['id'=>'evt_demo','object'=>'event','livemode'=>false,'type'=>'invoice.paid','data'=>['object'=>[
            'id'=>'in_demo','livemode'=>false,'object'=>'invoice','status'=>'paid','currency'=>'usd',
            'amount_paid'=>12000,'total'=>12000,'amount_remaining'=>0,'hosted_invoice_url'=>$invoice['invoice_url'],
            'customer_email'=>'private@example.test',
        ]]];
        config(['services.stripe_sandbox'=>['mode'=>'test','secret'=>'sk_test_fixture','webhook_secret'=>'whsec_fixture']]);
        $send = function ($body,$secret='whsec_fixture',$age=0) {
            $raw = json_encode($body);
            $t = time()-$age;
            $signature = hash_hmac('sha256',"$t.$raw",$secret);
            return $this->call('POST','/api/stripe/webhook',[],[],[],[
                'CONTENT_TYPE'=>'application/json','HTTP_STRIPE_SIGNATURE'=>"t=$t,v1=$signature",
            ],$raw);
        };
        $send($data)->assertNotFound();
        $this->app->detectEnvironment(fn () => 'staging');
        $send($data,'wrong')->assertStatus(400);
        $send($data,'whsec_fixture',600)->assertStatus(400);
        $send(['livemode'=>true]+$data)->assertStatus(400);
        $this->assertDatabaseCount('webhook_events',0);
        $wrong = $data;
        $wrong['id']='evt_wrong';
        $wrong['data']['object']['amount_paid']=1;
        $send($wrong)->assertOk();
        $this->assertNull(Payment::sole()->paid_at);
        foreach (['invoice.payment_failed','invoice.voided','invoice.marked_uncollectible'] as $index=>$type) {
            $exception = ['id'=>'evt_exception_'.$index,'type'=>$type] + $data;
            $exception['data']['object']['status'] = 'open';
            $send($exception)->assertOk();
            $this->assertDatabaseHas('webhook_events',['event_id'=>$exception['id'],'status'=>'review','processed_at'=>null]);
        }
        $this->assertNull(Payment::sole()->paid_at);
        Payment::sole()->forceFill(['stripe_invoice_id'=>'in_original'])->save();
        $send(['id'=>'evt_different_invoice'] + $data)->assertOk();
        $this->assertNull(Payment::sole()->paid_at);
        $data['data']['object']['id'] = 'in_original';
        $data['data']['object']['hosted_invoice_url'] = 'https://invoice.stripe.com/i/rotated';
        $send($data)->assertOk();
        $send($data)->assertOk();
        $refund = ['id'=>'evt_refund','type'=>'charge.refunded','livemode'=>false,'data'=>['object'=>[
            'object'=>'charge','amount_refunded'=>2500,'livemode'=>false,
        ]]];
        $send($refund)->assertOk();
        $send($refund)->assertOk();
        $this->assertDatabaseHas('webhook_events',['event_id'=>'evt_refund','status'=>'review','deliveries'=>2]);
        $send(['id'=>'evt_again'] + $data)->assertOk();
        $this->assertNotNull(Payment::sole()->paid_at);
        $this->assertDatabaseHas('webhook_events',['event_id'=>'evt_demo','deliveries'=>2,'status'=>'processed']);
        $this->assertDatabaseHas('webhook_events',['event_id'=>'evt_again','status'=>'ignored']);
        $event = \App\Models\WebhookEvent::where('event_id','evt_demo')->sole();
        $this->assertStringNotContainsString('private@example.test',$event->getRawOriginal('payload'));
        $this->assertStringContainsString('private@example.test',$event->payload);
        $this->get('/admin/webhooks?provider=stripe&status=processed')->assertOk()->assertDontSee('private@example.test')
            ->assertInertia(fn ($page) => $page->has('records.data',1)->missing('records.data.0.payload'));
        $this->actingAs($this->owner)->get('/admin/webhooks')->assertForbidden();
        $reviewPath = '/admin/webhooks/'.\App\Models\WebhookEvent::where('event_id','evt_refund')->sole()->id.'/review';
        $this->withSession(['_token'=>'review-session'])->withHeader('X-CSRF-TOKEN','review-session');
        $this->post($reviewPath)->assertForbidden();
        $this->actingAs($this->admin)->post($reviewPath)->assertRedirect();
        $this->post($reviewPath)->assertConflict();
        $send($refund)->assertOk();
        $this->assertDatabaseHas('webhook_events',['event_id'=>'evt_refund','status'=>'reviewed','deliveries'=>3]);
        $this->assertNotNull(Payment::sole()->paid_at);
        $this->travel(31)->days();
        $this->assertEquals(3,\App\Models\WebhookEvent::pruneProcessed());
        $this->assertDatabaseHas('webhook_events',['event_id'=>'evt_wrong','status'=>'review']);
    }

    public function test_standalone_estimate_keeps_its_url_and_history_for_both_roles(): void
    {
        Event::fake([WorkChanged::class]);
        $data = $this->offer();
        unset($data['project_id']);
        $this->actingAs($this->admin)->post('/work/estimates',$data)->assertSessionHasNoErrors();
        $offer = Estimate::sole();
        $url = '/work/estimates/'.$offer->id;
        $this->actingAs($this->owner)->post($url.'/decision',['decision'=>'needs_revision','reason'=>'Change terms'])->assertSessionHasNoErrors();
        $this->actingAs($this->admin)->post('/work/estimates',[
            'revision_of'=>$offer->id,'request_id'=>(string) Str::uuid(),'terms'=>'New terms',
        ]+$data)->assertSessionHasNoErrors();
        $this->get('/admin/estimates')->assertInertia(fn ($p)=>$p->has('records.data',1)->where('records.data.0.current_version',2));
        foreach ([$this->admin,$this->owner] as $user) {
            $this->actingAs($user)->get($url)->assertInertia(fn ($p)=>$p->where('offer.id',$offer->id)
                ->has('offer.versions',2)->where('offer.versions.0.change_request','Change terms')
                ->where('offer.versions.0.snapshot.terms',$data['terms'])->where('offer.versions.1.snapshot.terms','New terms'));
        }
        $this->get('/work?view=estimates')->assertInertia(fn ($p)=>$p->has('estimates',1)->where('estimates.0.id',$offer->id));
        $this->actingAs(User::factory()->create())->get($url)->assertNotFound();
    }

    public function test_customer_can_request_a_revision_without_declining_or_changing_the_quote(): void
    {
        $this->actingAs($this->admin)->post('/work/estimates', $this->offer())->assertSessionHasNoErrors();
        Event::fake([WorkChanged::class]);
        $old = Estimate::sole();
        $path = "/work/estimates/$old->id/decision";
        $request = ['decision'=>'needs_revision','reason'=>'Please remove the import.'];
        $this->post($path, $request)->assertForbidden();
        $this->actingAs(User::factory()->create())->post($path, $request)->assertNotFound();
        $this->actingAs($this->owner);
        foreach (['  ', str_repeat('a',1001)] as $invalid) {
            $this->post($path, ['reason'=>$invalid]+$request)->assertSessionHasErrors('reason');
        }
        $this->post($path, $request)->assertSessionHasNoErrors();
        $this->post($path, $request)->assertSessionHasNoErrors();
        Event::assertDispatchedTimes(WorkChanged::class, 1);
        $this->assertTrue($old->refresh()->canRevise());
        $this->assertEmpty($old->declines);
        foreach (['accepted','reconsider','declined'] as $decision) {
            $this->post($path, compact('decision'))->assertSessionHasErrors('decision');
        }
        $this->actingAs($this->admin)->post('/work/estimates', ['revision_of'=>$old->id,'amount'=>'300.00']+$this->offer())->assertSessionHasNoErrors();
        $this->assertSame('pending', $old->refresh()->status);
        $this->assertSame(2, $old->current_version);
        $this->assertSame(40001, $old->versions->first()->amount_cents);
        $this->assertSame($request['reason'], $old->versions->first()->change_request);
        $this->assertDatabaseCount('estimates', 1);
        $this->actingAs($this->owner)->post($path,['decision'=>'accepted','estimate_version'=>1])->assertSessionHasErrors('decision');
        $this->post($path,['estimate_version'=>2]+$request)->assertSessionHasNoErrors();
        $this->actingAs($this->admin)->get('/work/estimates/create?customer='.$this->owner->id.'&revision='.$old->id.'&restore=1')
            ->assertInertia(fn ($page)=>$page->where('revision.amount_cents',40001)->where('revision.restored_from',1));
        $this->post('/work/estimates',['revision_of'=>$old->id,'base_version'=>2,'restored_from'=>1]+$this->offer())->assertSessionHasNoErrors();
        $this->assertSame(3, $old->refresh()->current_version);
        $this->actingAs($this->owner)->post($path,['decision'=>'accepted','estimate_version'=>3])->assertSessionHasNoErrors();
        $this->actingAs($this->admin)->post("/work/estimates/$old->id/convert",['project_id'=>$old->project_id])->assertSessionHasNoErrors();
        $this->assertDatabaseHas('project_estimate_baselines',['estimate_id'=>$old->id,'estimate_version_id'=>$old->versions->last()->id]);
    }

    public function test_reconsideration_preserves_feedback_and_revisions_supersede_declines(): void
    {
        Event::fake([WorkChanged::class]);
        $this->actingAs($this->admin)->post('/work/estimates', $this->offer())->assertSessionHasNoErrors();
        $old = Estimate::sole();
        $path = "/work/estimates/$old->id/decision";
        $reopen = ['decision'=>'reconsider'];
        $this->actingAs($this->owner)->post($path, ['decision'=>'declined', 'reason'=>'Shorter scope'])->assertRedirect();
        $this->actingAs(User::factory()->create())->post($path, $reopen)->assertNotFound();
        $this->actingAs($this->admin)->post($path, $reopen)->assertForbidden();
        $this->actingAs($this->owner)->post($path, $reopen, ['X-Inertia'=>'true'])
            ->assertStatus(409)
            ->assertHeader('X-Inertia-Location', route('work', ['view'=>'estimates', 'project'=>$old->project_id]))
            ->assertSessionHas('work_notice', 'Estimate reopened for review.');
        $this->assertSame('pending', $old->refresh()->status);
        $this->assertNull($old->decided_at);
        $this->assertSame('Shorter scope', $old->declines[0]['reason']);
        $this->assertNotEmpty($old->declines[0]['reopened_at']);
        $this->post($path, ['decision'=>'declined'])->assertRedirect();
        $this->assertCount(2, $old->refresh()->declines);
        $revision = ['revision_of'=>$old->id, 'project_id'=>$old->project_id, 'amount'=>'300.00'] + $this->offer();
        $this->actingAs($this->admin)->post('/work/estimates', $revision)->assertSessionHasNoErrors();
        $new = Estimate::sole();
        $this->assertSame(30000, $new->amount_cents);
        $this->assertSame(40001, $old->versions()->first()->amount_cents);
        $this->actingAs($this->owner)->post($path, $reopen)->assertSessionHasErrors('decision');
        $this->post("/work/estimates/$new->id/decision", ['decision'=>'accepted','estimate_version'=>2])->assertRedirect();
        $this->post("/work/estimates/$new->id/decision", $reopen)->assertSessionHasErrors('decision');
        $this->actingAs($this->admin)->post('/work/estimates', ['request_id'=>(string) Str::uuid()] + $revision)
            ->assertSessionHasErrors('decision');
        $this->assertDatabaseCount('estimates', 1);
        $this->assertDatabaseCount('estimate_versions', 2);
    }

    public function test_discount_snapshot_is_independent_of_customer_defaults_and_catalog(): void
    {
        Event::fake([WorkChanged::class]);
        $this->actingAs($this->admin);
        $loyalty = ['description'=>'Loyalty','type'=>'percent','value'=>'10'];
        $this->post('/admin/catalog/discounts',$loyalty)->assertSessionHasNoErrors();
        $id = DB::table('discounts')->sole()->id;
        $this->put('/admin/catalog/customers/'.$this->owner->id.'/discounts',['ids'=>[$id]])->assertSessionHasNoErrors();
        $this->get('/work/estimates/create?customer='.$this->owner->id)->assertInertia(fn($p)=>$p->where('defaultDiscounts.0',$id));
        $data = ['amount'=>'558.00','lines'=>[
            ['service_id'=>0,'quantity'=>1,'rate'=>'500','discounts'=>[['scope'=>'document','discount_id'=>$id]+$loyalty]],
            ['service_id'=>0,'quantity'=>1,'rate'=>'150','discounts'=>[['scope'=>'item','description'=>'Plugin','type'=>'percent','value'=>'20']]],
        ]] + $this->offer();
        $this->post('/work/estimates',['amount'=>'650']+$data)->assertSessionHasErrors('amount');
        $this->post('/work/estimates',$data)->assertSessionHasNoErrors();
        $this->delete('/admin/catalog/discounts/'.$id)->assertSessionHasNoErrors();
        $this->assertDatabaseCount('customer_discounts',0);
        $snapshot = Estimate::sole()->activeVersion()->snapshot;
        $this->assertSame(55800,$snapshot['amount_cents']);
        $this->assertSame(6200,$snapshot['lines'][0]['discounts'][0]['amount_cents']);
        $this->assertSame(3000,$snapshot['lines'][1]['discounts'][0]['amount_cents']);
    }

    public function test_schedule_follows_the_accepted_version_and_actual_kickoff(): void
    {
        Event::fake([WorkChanged::class]);
        $this->actingAs($this->admin);
        $data = $this->offer() + ['estimated_start'=>today()->toDateString(),
            'requirements'=>'Provide images','blockers'=>'Domain approval',
            'milestones'=>[['title'=>'Preview','days_from_start'=>3]]];
        $this->post('/work/estimates',['due_date'=>today()->addDay()->toDateString()]+$data)->assertSessionHasErrors('due_date');
        $this->post('/work/estimates',$data)->assertSessionHasNoErrors();
        $offer = Estimate::sole();
        $this->assertSame('Provide images',$offer->activeVersion()->snapshot['requirements']);
        $this->actingAs($this->owner)->post('/work/estimates/'.$offer->id.'/decision',['decision'=>'accepted','estimate_version'=>1])->assertSessionHasNoErrors();
        $this->actingAs($this->admin)->post('/work/estimates/'.$offer->id.'/convert',['project_id'=>$offer->project_id])->assertSessionHasNoErrors();
        $this->assertDatabaseHas('project_milestones',['title'=>'Preview','due_date'=>null,'days_from_start'=>3]);
        $this->patch('/work/projects/'.$offer->project_id,['start_date'=>'2031-01-01'])->assertSessionHasNoErrors();
        $this->assertDatabaseHas('project_milestones',['title'=>'Preview','due_date'=>'2031-01-04']);
    }

    private function offer(): array
    {
        $project = $this->owner->projects()->first() ?? $this->owner->projects()->create(['title'=>'Inventory integration']);
        return [
            'project_id'=>$project->id,
            'user_id' => $this->owner->id, 'title' => 'Inventory integration', 'scope' => 'Add catalog import.',
            'amount' => '400.01', 'terms' => 'Deposit then balance on completion.',
            'due_date' => today()->addWeek()->toDateString(), 'request_id' => (string) Str::uuid(),
        ];
    }

    private function invoice(): array
    {
        return [
            'tax_treatment' => 'nontaxable', 'tax_amount' => '0', 'tax_jurisdiction' => 'US-NJ',
            'tax_basis' => 'Custom work for original purchaser', 'tax_confirmed' => true,
            'amount' => '120.00', 'label' => 'Deposit', 'request_id' => (string) Str::uuid(),
            'invoice_url' => 'https://invoice.stripe.com/i/acct_demo/deposit#token',
        ];
    }

    public function test_tax_review_is_required_and_sales_tax_does_not_use_project_budget(): void
    {
        $project = $this->acceptOffer();
        $this->actingAs($this->admin);
        $url = "/work/projects/$project->id/payments";
        $this->post($url, ['tax_treatment'=>'taxable', 'tax_confirmed' => false, 'tax_basis' => ''] + $this->invoice())
            ->assertSessionHasErrors(['tax_confirmed','tax_basis']);
        $this->post($url, ['tax_amount' => '1.00'] + $this->invoice())->assertSessionHasErrors('tax_amount');
        $this->post($url, ['tax_treatment' => 'taxable'] + $this->invoice())->assertSessionHasErrors('tax_amount');
        $payload = ['tax_treatment'=>'taxable','tax_amount'=>'7.95','tax_basis'=>'Internal review memo'] + $this->invoice();
        $this->post($url, $payload)->assertSessionHasNoErrors();
        $this->post($url, $payload)->assertSessionHasNoErrors();
        $this->assertDatabaseCount('payments', 1);
        $this->assertDatabaseHas('payments', ['amount_cents'=>12795,'tax_cents'=>795,'tax_reviewer_id'=>$this->admin->id]);
        $this->post($url, ['amount'=>'280.01','invoice_url'=>'https://invoice.stripe.com/i/final'] + $this->invoice())->assertSessionHasNoErrors();
        $csv = $this->get('/admin/invoice-tax.csv')->assertOk()->streamedContent();
        $this->assertStringContainsString('120.00,7.95,127.95', $csv);
        $this->assertStringContainsString('Internal review memo', $csv);
        $this->assertStringNotContainsString('invoice.stripe.com', $csv);
        $this->actingAs($this->owner)->get('/work')->assertDontSee('Internal review memo');
        $this->get('/admin/invoice-tax.csv')->assertForbidden();
    }

    private function line(string $code, int $quantity, string $rate): array
    {
        return [
            'service_id' => DB::table('service_catalog')->where('code', $code)->value('id'),
            'quantity' => $quantity, 'rate' => $rate, 'description' => 'Client-facing scope',
        ];
    }

    public function test_converted_tasks_supply_private_invoice_defaults_without_changing_the_estimate(): void
    {
        $lines = [$this->line('DEV-HOUR', 2, '50'), $this->line('FIX-SMALL', 1, '20.01')];
        $this->actingAs($this->admin)->post('/work/estimates', ['lines'=>$lines,'amount'=>'120.01'] + $this->offer())
            ->assertSessionHasNoErrors();
        $estimate = Estimate::sole();
        $this->actingAs($this->owner)->post("/work/estimates/$estimate->id/decision", ['decision'=>'accepted']);
        $this->convertLinked($estimate->id);
        DB::table('project_tasks')->where('position', 0)->update(['description'=>'Delivered import']);
        $this->get('/work')->assertInertia(fn ($page) => $page
            ->missing('projects.0.tasks.0.billing')->missing('projects.0.tasks.0.source_line'));
        $this->actingAs($this->admin)->get('/work?customer='.$this->owner->id)->assertInertia(fn ($page) => $page
            ->where('projects.0.tasks.0.billing.quantity', 2)
            ->where('projects.0.tasks.0.billing.rate_cents', 5000)
            ->where('projects.0.tasks.1.billing.rate_cents', 2001)
            ->where('projects.0.tasks.0.description', 'Delivered import')
            ->missing('projects.0.tasks.0.source_line'));
        $this->assertSame('Client-facing scope', $estimate->refresh()->lines[0]['description']);
    }

    public function test_service_lines_preserve_price_and_identity_after_changes_and_retries(): void
    {
        $lines = [$this->line('DEV-HOUR', 2, '50'), $this->line('FIX-SMALL', 1, '20.01')];
        $payload = ['lines' => $lines, 'amount' => '120.01'] + $this->offer();
        $this->actingAs($this->admin)->post('/work/estimates', $payload)->assertSessionHasNoErrors();
        $estimate = Estimate::sole();
        $this->assertSame(12001, $estimate->amount_cents);
        $this->assertSame(2001, $estimate->lines[1]['subtotal_cents']);
        $this->assertArrayNotHasKey('tax_note', $estimate->lines[0]);
        $this->actingAs($this->owner)->post("/work/estimates/$estimate->id/decision", ['decision'=>'accepted']);
        $this->convertLinked($estimate->id);
        $path = '/work/projects/'.Project::sole()->id.'/payments';
        $bill = ['lines'=>$lines, 'amount'=>'120.01'] + $this->invoice();
        $this->actingAs($this->admin)->post($path, $bill)->assertSessionHasNoErrors();
        DB::table('service_catalog')->where('code','DEV-HOUR')->update([
            'rate_cents'=>6200, 'name'=>'Revised', 'active'=>false, 'tax_note'=>'Private tax decision',
        ]);
        $this->post('/work/estimates', $payload)->assertSessionHasNoErrors();
        $this->post($path, $bill)->assertSessionHasNoErrors();
        $this->assertSame($estimate->lines, Payment::sole()->lines);
        $this->assertSame(5000, Payment::sole()->lines[0]['rate_cents']);
        $this->post('/work/estimates', ['request_id'=>(string) Str::uuid()] + $payload)
            ->assertSessionHasErrors('lines.0.service_id');
        $this->post($path, ['lines'=>[]] + $bill)->assertSessionHasErrors('request_id');
        $this->actingAs($this->owner)->get('/work')->assertSee('Hourly development')
            ->assertDontSee('Private tax decision')->assertDontSee('Revised');
    }

    public function test_invalid_service_lines_or_forged_subtotals_never_create_estimates(): void
    {
        $this->actingAs($this->admin);
        $line = $this->line('API', 1, '400.01');
        foreach ([
            'amount'=>['quantity'=>2],
            'lines.0.quantity'=>['quantity'=>0],
            'lines.0.service_id'=>['service_id'=>999999],
            'lines.0'=>['name'=>'Injected'],
            'lines'=>['rate'=>'1.005'],
        ] as $error => $changes) {
            $this->post('/work/estimates', ['lines'=>[$changes + $line]] + $this->offer())
                ->assertSessionHasErrors($error);
        }
        $this->assertDatabaseCount('estimates', 0);
    }

    public function test_one_pending_revision_resumes_privately_until_sent(): void
    {
        Event::fake([WorkChanged::class]);
        $data=$this->offer();
        unset($data['project_id']);
        $this->actingAs($this->admin)->post('/work/estimates',$data)->assertSessionHasNoErrors();
        $estimate=Estimate::sole();
        $url='/work/estimates/'.$estimate->id;
        $this->actingAs($this->owner)->post($url.'/decision',['decision'=>'needs_revision','reason'=>'Change terms'])->assertSessionHasNoErrors();
        $draft=['request_id'=>(string)Str::uuid(),'base_version'=>1,'revision_of'=>$estimate->id,
            'version'=>0,'terms'=>'Staff edits']+$data;
        $save='/work/estimates/drafts';
        $this->actingAs($this->admin)->post($save,$draft)->assertSessionHasNoErrors();
        $other=['request_id'=>(string)Str::uuid()]+$draft;
        $this->post($save,$other)->assertSessionHasErrors('version');
        $this->post('/work/estimates',$other)->assertSessionHasErrors('version');
        $draft['version']=1;
        $draft['terms']='Preview first';
        $this->post($save,$draft)->assertSessionHasNoErrors();
        $this->assertDatabaseCount('estimate_drafts',1);
        $this->assertDatabaseHas('estimate_drafts',['estimate_id'=>$estimate->id,'pending_version'=>2,'version'=>2]);
        $this->get('/work/estimates/create?customer='.$this->owner->id.'&revision='.$estimate->id)
            ->assertInertia(fn($p)=>$p->where('savedDraft.terms','Preview first')->where('savedDraft.version',2));
        $this->get($url)->assertInertia(fn($p)=>$p->where('offer.pending_version',2));
        $this->actingAs($this->owner)->get($url)->assertInertia(fn($p)=>$p->missing('offer.pending_version')
            ->has('offer.versions',1)->where('offer.terms',$data['terms']));
        $this->actingAs($this->admin)->post('/work/estimates',$draft)->assertSessionHasErrors('version');
        $draft['version']=2;
        $this->post('/work/estimates',$draft)->assertSessionHasNoErrors();
        $this->assertDatabaseCount('estimate_drafts',0);
        $this->assertSame('Preview first',$estimate->fresh()->activeVersion()->snapshot['terms']);
        $this->assertSame(2,$estimate->fresh()->current_version);
    }

    public function test_estimate_drafts_are_private_versioned_and_removed_when_sent(): void
    {
        Event::fake([WorkChanged::class]);
        $data = ['title'=>'Confidential draft proposal','version'=>0] + $this->offer();
        unset($data['project_id']);
        $url = '/work/estimates/drafts';
        $this->actingAs($this->owner)->post($url,$data)->assertForbidden();
        $this->actingAs($this->admin)->post($url,$data)->assertSessionHasNoErrors();
        $id = DB::table('estimate_drafts')->sole()->id;
        $this->get('/work/estimates/create?draft='.$id)->assertOk()->assertSee($data['title']);
        $this->actingAs($this->owner)->get('/work/estimates/create?draft='.$id)->assertForbidden();
        $this->get('/work?view=estimates')->assertDontSee($data['title']);
        Event::assertNotDispatched(WorkChanged::class);
        $this->actingAs($this->admin)->post($url,$data)->assertSessionHasErrors('version');
        $data['version']=1;
        $data['title']='Revised title';
        $this->post($url,$data)->assertSessionHasNoErrors();
        $this->post('/work/estimates',$data)->assertSessionHasErrors('version');
        $data['version']=2;
        $this->post('/work/estimates',$data)->assertSessionHasNoErrors();
        $this->assertDatabaseCount('estimate_drafts',0);
        $this->assertDatabaseHas('estimates',['title'=>$data['title'],'status'=>'pending']);
        $this->post($url,$data)->assertSessionHasErrors('request_id');
    }

    private function convertLinked(int $id): void
    {
        $this->actingAs($this->admin)->post("/work/estimates/$id/convert", ['project_id'=>Estimate::findOrFail($id)->project_id])
            ->assertSessionHasNoErrors()->assertRedirect();
        $this->actingAs($this->owner);
    }

    public function test_conversion_is_admin_only_transactional_and_preserves_accepted_content(): void
    {
        Event::fake([WorkChanged::class]);
        $data = $this->offer();
        unset($data['project_id']);
        $this->actingAs($this->admin)->post('/work/estimates',$data)->assertSessionHasNoErrors();
        $offer = Estimate::sole();
        $this->assertNull($offer->project_id);
        $url = "/work/estimates/$offer->id";
        $new = ['title'=>'Store launch','description'=>'Launch phase'];
        $this->post("$url/convert",$new)->assertSessionHasErrors('estimate');
        $this->actingAs(User::factory()->create())->get($url)->assertNotFound();
        $this->actingAs($this->owner)->post("$url/decision",['decision'=>'accepted'])->assertSessionHasNoErrors();
        $approved = $offer->refresh()->only(['decided_at','amount_cents','title','terms','scope']);
        $this->post("$url/convert",$new)->assertForbidden();
        $this->actingAs($this->admin)->get('/admin/estimates?awaiting=1')->assertSee($offer->title);
        $this->post("$url/convert",$new)->assertSessionHasNoErrors();
        $this->assertSame($approved,$offer->refresh()->only(array_keys($approved)));
        $this->assertSame('converted',$offer->status);
        $this->assertSame('Launch phase',$offer->project->description);
        $this->post("$url/convert",$new)->assertSessionHasErrors('estimate');
        $this->assertDatabaseCount('project_tasks',1);
        $this->assertDatabaseHas('project_tasks',['estimate_id'=>$offer->id,'project_id'=>$offer->project_id,'amount_cents'=>40001]);
    }

    public function test_existing_project_must_be_open_and_owned_by_customer(): void
    {
        Event::fake([WorkChanged::class]);
        $data = $this->offer();
        $open = $data['project_id'];
        unset($data['project_id']);
        $this->actingAs($this->admin)->post('/work/estimates',$data)->assertSessionHasNoErrors();
        $url = '/work/estimates/'.Estimate::sole()->id;
        $this->actingAs($this->owner)->post("$url/decision",['decision'=>'accepted']);
        $this->actingAs($this->admin);
        foreach (['completed','cancelled','foreign'] as $status) {
            $other = ($status==='foreign'?User::factory()->create():$this->owner)->projects()->create(['title'=>'Unavailable']);
            if ($status !== 'foreign') $other->forceFill(['status'=>$status])->save();
            $this->post("$url/convert",['project_id'=>$other->id])->assertSessionHasErrors('project_id');
        }
        $this->get($url)->assertDontSee('Unavailable');
        $this->assertDatabaseCount('project_tasks',0);
        $this->post("$url/convert",['project_id'=>$open])->assertSessionHasNoErrors();
        $this->assertDatabaseHas('project_tasks',['project_id'=>$open]);
    }

    private function acceptOffer(): Project
    {
        $this->actingAs($this->admin)->post('/work/estimates', $this->offer())->assertSessionHasNoErrors();
        $id = Estimate::sole()->id;
        $this->actingAs($this->owner)->post("/work/estimates/$id/decision", ['decision' => 'accepted'])->assertRedirect('/work?view=estimates&project='.Project::sole()->id);

        $this->convertLinked($id);
        return Project::sole();
    }

    public function test_declining_an_estimate_preserves_its_project_and_blocks_late_acceptance(): void
    {
        Event::fake([WorkChanged::class]);
        $this->actingAs($this->admin)->post('/work/estimates', $this->offer())->assertSessionHasNoErrors();
        $estimate = Estimate::sole();
        $path = "/work/estimates/$estimate->id/decision";
        $this->actingAs($this->owner)->post($path, ['decision'=>'declined'])->assertRedirect('/work?view=estimates&project='.$estimate->project_id);
        $this->post($path, ['decision'=>'declined'])->assertRedirect('/work?view=estimates&project='.$estimate->project_id);
        $this->post($path, ['decision'=>'accepted'])->assertSessionHasErrors('decision');
        $this->assertSame('declined', $estimate->refresh()->status);
        $this->assertDatabaseCount('projects', 1);
        Event::assertDispatchedTimes(WorkChanged::class, 2);
    }

    public function test_projects_exist_before_quotes_and_only_approved_scope_increases_the_budget(): void
    {
        Event::fake([WorkChanged::class]);
        $data = ['user_id' => $this->owner->id, 'title' => 'Studio site', 'request_id' => (string) Str::uuid()];
        $this->actingAs($this->owner)->post('/work/projects', $data)->assertForbidden();
        $this->actingAs($this->admin)->post('/work/projects', $data)->assertSessionHasNoErrors();
        $this->post('/work/projects', $data)->assertSessionHasNoErrors();
        $project = Project::sole();
        $this->assertTrue($this->owner->projects()->sole()->is($project));
        $this->assertTrue($project->customer->is($this->owner));
        $this->assertEquals(0, $project->remainingCents());
        $this->get('/admin/projects')->assertSee('Studio site');
        $this->post("/work/projects/$project->id/payments", $this->invoice())->assertSessionHasErrors('amount');
        $link = ['project_id' => $project->id];
        $this->post('/work/estimates', ['user_id' => User::factory()->create()->id] + $link + $this->offer())->assertSessionHasErrors('project_id');
        foreach (['declined', 'accepted', 'accepted'] as $index => $decision) {
            $this->actingAs($this->admin)->post('/work/estimates', $link + $this->offer())->assertSessionHasNoErrors();
            $this->post('/work/estimates', $link + $this->offer())->assertSessionHasErrors('project_id');
            $this->assertEquals($index === 2 ? 40001 : 0, $project->remainingCents());
            $id = $project->estimates()->where('status','pending')->sole()->id;
            $this->actingAs($this->owner)->post("/work/estimates/$id/decision", compact('decision'))->assertSessionHasNoErrors();
            if ($decision === 'accepted') $this->convertLinked($id);
        }
        $this->assertDatabaseCount('projects', 1);
        $this->assertSame(3, $project->estimates()->count());
        $this->assertEquals(80002, $project->remainingCents());
        $this->actingAs($this->admin)->post("/work/projects/$project->id/payments", $this->invoice())->assertSessionHasNoErrors();
        $this->assertEquals(68002, $project->remainingCents());
        $this->get('/admin/projects')->assertInertia(fn ($page) => $page->has('records.data', 1)->where('records.data.0.amount_cents', 80002));
        $this->get('/admin/invoices')->assertInertia(fn ($page) => $page->has('records.data', 1));
    }

    public function test_existing_project_notes_are_encrypted_without_losing_content(): void
    {
        Event::fake([WorkChanged::class]);
        $project = $this->acceptOffer();
        DB::table('projects')->where('id', $project->id)->update(['admin_notes' => 'Legacy note']);
        $migration = require database_path('migrations/2026_12_31_000010_encrypt_project_notes.php');
        $migration->up();
        $this->assertSame('Legacy note', $project->refresh()->admin_notes);
        $this->assertStringNotContainsString('Legacy note', $project->getRawOriginal('admin_notes'));
    }

    public function test_project_start_is_shared_but_only_an_admin_can_read_or_edit_notes(): void
    {
        Event::fake([WorkChanged::class]);
        $project = $this->acceptOffer();
        $data = ['start_date' => '2030-01-03', 'admin_notes' => 'Staff only discussion'];
        $url = "/work/projects/$project->id";
        $this->actingAs($this->owner)->patch($url, $data)->assertForbidden();
        $this->actingAs($this->admin)->patch($url, $data)->assertSessionHasNoErrors();
        $private = $url.'/sensitive-data';
        $this->assertNull($project->refresh()->admin_notes);
        $this->patchJson($private, ['note' => $data['admin_notes']])->assertOk()->assertDontSee('Staff only discussion');
        $raw = $project->refresh()->getRawOriginal('admin_notes');
        $this->assertStringNotContainsString('Staff only discussion', $raw);
        $this->assertSame('Staff only discussion', \Illuminate\Support\Facades\Crypt::decryptString($raw));
        $this->get('/work?customer='.$this->owner->id)->assertDontSee('Staff only discussion');
        $this->getJson($private)->assertOk()->assertJson(['note' => 'Staff only discussion'])
            ->assertHeader('Cache-Control', 'no-store, private');
        $this->patchJson($private, ['note' => str_repeat('a', 4001)])->assertStatus(422);
        $this->actingAs($this->owner)->getJson($private)->assertForbidden();
        $this->patchJson($private, ['note' => 'changed'])->assertForbidden();
        $this->assertSame('Staff only discussion', $project->refresh()->admin_notes);
        $this->actingAs($this->admin)->patchJson($private, ['note' => null])->assertOk();
        $this->assertNull($project->refresh()->admin_notes);
        $this->actingAs($this->owner)->get('/work')->assertSee('2030-01-03')->assertDontSee('Staff only discussion');
    }

    public function test_acceptance_progress_and_payment_retries_are_idempotent(): void
    {
        Event::fake([WorkChanged::class]);
        $project = $this->acceptOffer();
        $this->post("/work/estimates/{$project->estimates->sole()->id}/decision", ['decision' => 'accepted'])->assertRedirect('/work?view=estimates&project='.$project->id);
        $this->post("/work/estimates/{$project->estimates->sole()->id}/decision", ['decision' => 'declined'])->assertSessionHasErrors('decision');
        $this->assertDatabaseCount('projects', 1);
        $this->assertSame(40001, $project->estimates->sole()->amount_cents);
        $this->assertSame('pending', $project->status);
        $update = ['status' => 'in_progress', 'body' => 'Import preview ready', 'request_id' => (string) Str::uuid()];
        $invoice = $this->invoice();
        $this->actingAs($this->admin);
        $url = '/work?customer='.$this->owner->id;
        foreach ([1, 2] as $try) {
            $this->post("/work/projects/$project->id/updates", $update)->assertRedirect($url.'&project='.$project->id.'&tab=overview');
            $this->post("/work/projects/$project->id/payments", $invoice)->assertRedirect($url.'&project='.$project->id.'&tab=invoices');
            $payment = Payment::sole();
            $this->post("/work/payments/$payment->id/paid")->assertRedirect($url.'&project='.$project->id.'&tab=invoices');
        }
        $this->assertNotNull($payment->refresh()->paid_at);
        $this->assertSame('in_progress', $project->refresh()->status);
        $this->assertDatabaseCount('project_updates', 1);
        $this->assertDatabaseCount('payments', 1);
        Event::assertDispatchedTimes(WorkChanged::class, 5);
        $this->actingAs($this->owner)->get('/work')->assertOk()
            ->assertSee('Inventory integration')->assertSee('Import preview ready')->assertSee('Deposit')
            ->assertDontSee('Private customer memo')->assertDontSee('invoice_key');
    }

    public function test_task_progress_is_admin_only_scoped_and_preserves_the_quote(): void
    {
        $project = $this->acceptOffer();
        $task = DB::table('project_tasks')->sole();
        $url = "/work/projects/$project->id/tasks/$task->id";
        $change = ['status'=>'in_progress','previous'=>'pending'];
        $this->actingAs($this->owner)->patch($url, $change)->assertForbidden();
        $other = $this->owner->projects()->create(['title'=>'Other']);
        $this->actingAs($this->admin)->patch("/work/projects/$other->id/tasks/$task->id", $change)->assertNotFound();
        $this->patch($url, ['status'=>'paid'] + $change)->assertSessionHasErrors('status');
        $this->patch($url, $change)->assertSessionHasNoErrors();
        $this->patch($url, ['status'=>'completed'] + $change)->assertSessionHasErrors('status');
        $this->assertDatabaseHas('project_tasks', ['id'=>$task->id,'status'=>'in_progress','source_line'=>$task->source_line]);
        $this->patch($url, ['status'=>'completed','previous'=>'in_progress'])->assertSessionHasNoErrors();
        $this->assertNotSame('completed', $project->refresh()->status);
        $this->assertDatabaseCount('payments', 0);
        $project->forceFill(['status'=>'completed'])->save();
        $this->patch($url, ['status'=>'pending','previous'=>'completed'])->assertSessionHasErrors('status');
        $this->assertDatabaseHas('project_tasks', ['id'=>$task->id,'status'=>'completed']);
    }

    public function test_completion_requires_settlement_and_explicit_confirmation_for_a_deposit(): void
    {
        $project = $this->acceptOffer();
        $url = "/work/projects/$project->id";
        $done = ['status'=>'completed','body'=>'Delivered','request_id'=>(string) Str::uuid()];
        $this->actingAs($this->admin)->post("$url/updates", $done)->assertSessionHasErrors('status');
        $this->post("$url/payments", $this->invoice())->assertSessionHasNoErrors();
        $this->post("$url/updates", $done + ['billing_final'=>true])->assertSessionHasErrors('status');
        $payment = Payment::sole();
        $this->post("/work/payments/$payment->id/paid")->assertSessionHasNoErrors();
        $this->assertNotSame('completed', $project->refresh()->status);
        $this->post("$url/updates", $done)->assertSessionHasErrors('billing_final');
        $this->assertDatabaseCount('project_updates', 0);
        $this->post("$url/updates", $done + ['billing_final'=>true])->assertSessionHasNoErrors();
        $this->assertSame('completed', $project->refresh()->status);
        $this->post("$url/payments", ['invoice_url'=>'https://invoice.stripe.com/i/acct_demo/second'] + $this->invoice())->assertSessionHasErrors('amount');
        $this->assertDatabaseCount('payments', 1);
    }

    public function test_private_records_and_post_permissions_are_scoped_server_side(): void
    {
        $this->get('/work')->assertRedirect('/login');
        $project = $this->acceptOffer();
        $this->actingAs($this->admin)->post("/work/projects/$project->id/payments", $this->invoice())->assertSessionHasNoErrors();
        $payment = Payment::sole();
        $this->post("/work/estimates/{$project->estimates->sole()->id}/decision", ['decision' => 'accepted'])->assertForbidden();
        $other = User::factory()->create();
        $this->actingAs($other)->get('/work?customer='.$this->owner->id)->assertOk()
            ->assertDontSee($this->owner->email)->assertDontSee('Inventory integration')->assertDontSee('invoice.stripe.com');
        $this->post("/work/estimates/{$project->estimates->sole()->id}/decision", ['decision' => 'accepted'])->assertNotFound();
        $this->actingAs($this->owner)->post('/work/estimates', $this->offer())->assertForbidden();
        $this->post("/work/projects/$project->id/updates", ['status' => 'completed', 'body' => 'Done'])->assertForbidden();
        $this->post("/work/projects/$project->id/payments", $this->invoice())->assertForbidden();
        $this->post("/work/payments/$payment->id/paid")->assertForbidden();
        $this->assertNull($payment->refresh()->paid_at);
    }

    public function test_an_inquiry_must_belong_to_the_selected_customer_and_cannot_be_quoted_twice_while_pending(): void
    {
        $id = DB::table('inquiries')->insertGetId([
            'type' => 'quote', 'user_id' => $this->owner->id, 'name' => 'Tester',
            'email' => $this->owner->email, 'message' => 'My inquiry', 'admin_notes' => 'Admin only',
        ]);
        $other = User::factory()->create();
        $data = ['inquiry_id' => $id] + $this->offer();
        $this->actingAs($this->admin)->get("/work?customer=$other->id&inquiry=$id")->assertNotFound();
        $this->get("/work?customer={$this->owner->id}&inquiry=$id")->assertOk()->assertSee('My inquiry')->assertDontSee('Admin only');
        $this->post('/work/estimates', ['user_id' => $other->id] + $data)->assertSessionHasErrors('inquiry_id');
        $this->post('/work/estimates', $data)->assertSessionHasNoErrors();
        $this->post('/work/estimates', $data)->assertSessionHasNoErrors();
        $this->post('/work/estimates', ['terms' => 'Different terms'] + $data)->assertSessionHasErrors('request_id');
        $this->post('/work/estimates', ['inquiry_id' => $id] + $this->offer())->assertSessionHasErrors('inquiry_id');
        $estimate = Estimate::sole();
        $this->actingAs($this->owner)->post("/work/estimates/$estimate->id/decision", ['decision' => 'declined'])->assertRedirect('/work?view=estimates&project='.$estimate->project_id);
        $this->post("/work/estimates/$estimate->id/decision", ['decision' => 'accepted'])->assertSessionHasErrors('decision');
        $this->assertDatabaseCount('projects', 1);
        $this->assertDatabaseHas('inquiries', ['id' => $id, 'status' => 'estimating']);
        $this->actingAs($this->admin)->post('/work/estimates', ['inquiry_id' => $id] + $this->offer())->assertSessionHasNoErrors();
        $this->assertDatabaseHas('inquiries', ['id' => $id, 'status' => 'estimate_sent']);
        $replacement = Estimate::where('status', 'pending')->sole();
        $this->actingAs($this->owner)->post("/work/estimates/$replacement->id/decision", ['decision' => 'accepted'])->assertRedirect('/work?view=estimates&project='.$replacement->project_id);
        $this->convertLinked($replacement->id);
        $this->assertDatabaseHas('inquiries', ['id' => $id, 'status' => 'converted']);
        $this->assertSame(5, DB::table('inquiry_history')->where('inquiry_id', $id)->count());
    }

    public function test_invoices_require_a_unique_hosted_url_and_cannot_exceed_unbilled_amount(): void
    {
        $project = $this->acceptOffer();
        $this->actingAs($this->admin);
        $path = "/work/projects/$project->id/payments";
        foreach (['http://invoice.stripe.com/i/test', 'https://invoice.stripe.com.invalid/i/test', 'https://invoice.stripe.com@other.test/i/test', 'https://invoice.stripe.com/'] as $url) {
            $this->post($path, ['invoice_url' => $url] + $this->invoice())->assertSessionHasErrors('invoice_url');
        }
        $this->post($path, ['amount' => '0.001'] + $this->invoice())->assertSessionHasErrors('amount');
        $this->post($path, $this->invoice())->assertSessionHasNoErrors();
        $this->post($path, ['invoice_url' => 'https://invoice.stripe.com/i/acct_demo/deposit?duplicate=1'] + $this->invoice())
            ->assertSessionHasErrors('invoice_url');
        $balance = ['invoice_url' => 'https://invoice.stripe.com/i/acct_demo/balance'] + $this->invoice();
        $this->post($path, ['amount' => '280.02'] + $balance)->assertSessionHasErrors('amount');
        $this->post($path, ['amount' => '280.01'] + $balance)->assertSessionHasNoErrors();
        $this->assertSame(40001, Payment::sum('amount_cents'));
    }

    public function test_false_customers_and_invalid_estimate_terms_never_create_records(): void
    {
        $inactive = User::factory()->create(['is_active' => false]);
        $this->actingAs($this->admin);
        foreach ([$inactive->id, $this->admin->id] as $id) {
            $this->post('/work/estimates', ['user_id' => $id] + $this->offer())->assertSessionHasErrors('user_id');
        }
        $this->post('/work/estimates', ['amount' => '0'] + $this->offer())->assertSessionHasErrors('amount');
        $this->post('/work/estimates', ['terms' => '', 'due_date' => today()->subDay()->toDateString()] + $this->offer())
            ->assertSessionHasErrors(['terms', 'due_date']);
        $this->assertDatabaseCount('estimates', 0);
    }

    public function test_stale_update_retry_cannot_reopen_a_cancelled_project_or_create_an_invoice(): void
    {
        $project = $this->acceptOffer();
        $this->actingAs($this->admin);
        $url = "/work/projects/$project->id/updates";
        $update = ['status' => 'in_progress', 'body' => 'Under way', 'request_id' => (string) Str::uuid()];
        $this->post($url, ['status' => 'unrecognized'] + $update)->assertSessionHasErrors('status');
        $this->post($url, $update)->assertSessionHasNoErrors();
        $this->post($url, ['status' => 'cancelled', 'body' => 'Cancelled by customer'])->assertSessionHasNoErrors();
        $this->post($url, $update)->assertSessionHasNoErrors();
        $this->assertSame('cancelled', $project->refresh()->status);
        $this->assertDatabaseCount('project_updates', 2);
        $this->post("/work/projects/$project->id/payments", $this->invoice())->assertSessionHasErrors('amount');
        $this->assertDatabaseCount('payments', 0);
    }
}
