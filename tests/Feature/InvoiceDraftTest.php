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
use Illuminate\Support\Facades\Mail;
use Illuminate\Support\Facades\Notification;
use Illuminate\Support\Str;
use Inertia\Testing\AssertableInertia as Assert;
use Tests\TestCase;

final class InvoiceDraftTest extends TestCase
{
    use RefreshDatabase;

    private const API = '/api/v1/invoice-drafts';
    private const WEB = '/admin/invoice-drafts';

    private User $admin;
    private User $owner;
    private Project $project;
    private string $token;

    protected function setUp(): void
    {
        parent::setUp();
        $this->withoutVite();
        Event::fake([WorkChanged::class]);
        Mail::fake();
        Notification::fake();
        $this->admin = User::factory()->create(['is_admin' => true]);
        $this->owner = User::factory()->create(['admin_notes' => 'Confidential owner notes']);
        $this->project = $this->projectFor($this->owner);
        $this->token = Str::random(64);
        config(['services.invoice_drafts.token_hash' => hash('sha256', $this->token)]);
    }

    private function projectFor(User $owner): Project
    {
        $project = Project::create(['user_id' => $owner->id, 'title' => 'Website integration']);
        $estimate = $project->estimates()->create([
            'user_id' => $owner->id, 'title' => 'Website integration', 'scope' => 'Product import',
            'amount_cents' => 40001, 'terms' => 'Balance on completion',
            'due_date' => today()->addWeek()->toDateString(), 'request_id' => (string) Str::uuid(),
        ]);
        $estimate->forceFill(['status' => 'converted', 'decided_at' => now()])->save();

        return $project;
    }

    public function test_combined_draft_tracks_each_estimate_after_edits_and_prevents_overbilling(): void
    {
        $this->actingAs($this->admin);
        $first = $this->project->estimates()->sole();
        $second = $first->replicate();
        $second->request_id = (string) Str::uuid();
        $second->save();
        $draft = $this->draft();
        $draft['lines'][0]['estimate_id'] = $first->id;
        $draft['lines'][1]['estimate_id'] = $second->id;
        $draft['lines'][1]['service_id'] = 0;
        $this->post(self::WEB, $draft)->assertSessionHasNoErrors();
        $row = $this->project->invoiceDrafts()->sole();
        $draft['lines'][0]['quantity'] = 1;
        $draft['lines'][1]['rate'] = '70.01';
        $this->patch(self::WEB.'/'.$row->id, ['version'=>1,'lines'=>$draft['lines']])->assertSessionHasNoErrors();
        $this->post('/work/projects/'.$this->project->id.'/payments', $this->invoice($row->id,2,$draft))->assertSessionHasNoErrors();
        $this->assertSame(12001, Payment::sole()->amount_cents);
        $this->project->checkInvoiceEstimate($first->id,35001);
        $this->project->checkInvoiceEstimate($second->id,33000);
        $more = $this->draft();
        $more['lines'] = [['estimate_id'=>$second->id,'service_id'=>0,'rate'=>'330.01','quantity'=>1]];
        $this->post(self::WEB, $more)->assertSessionHasErrors('estimate_id');
        $other = $this->projectFor($this->owner);
        $more['lines'][0]['estimate_id'] = $other->estimates()->sole()->id;
        $this->post(self::WEB, $more)->assertSessionHasErrors('estimate_id');
        $this->get('/work?customer='.$this->owner->id.'&project='.$this->project->id)
            ->assertInertia(fn (Assert $page)=>$page->has('projects',1)->has('estimates',2)->has('customers',0));
    }

    public function test_discounted_draft_retains_gross_and_applies_credit_once(): void
    {
        $this->actingAs($this->admin);
        $draft = $this->draft();
        $draft['lines'][0]['discounts'] = [
            ['scope'=>'item','description'=>'Special rate','type'=>'fixed','value'=>'25'],
            ['scope'=>'document','description'=>'Loyalty','type'=>'percent','value'=>'10'],
        ];
        $draft += ['credit_amount'=>'5','credit_label'=>'Courtesy'];
        $this->post(self::WEB,$draft)->assertSessionHasNoErrors();
        $row = $this->project->invoiceDrafts()->sole();
        $this->assertSame(12001,$row->gross_cents);
        $this->assertSame(8051,$row->amount_cents);
        $payload = ['amount'=>'80.51','credit_amount'=>'5','credit_label'=>'Courtesy']+$this->invoice($row->id,1,$draft);
        $this->post('/work/projects/'.$this->project->id.'/payments',$payload)->assertSessionHasNoErrors();
        $this->assertSame(8051,Payment::sole()->amount_cents);
        $print = $this->actingAs($this->owner)->get('/work/invoices/issued/'.Payment::sole()->id.'/print');
        $print->assertOk()->assertSeeInOrder(['Special rate','−$25.00','Adjusted line total',
            'After item discounts','$95.01','Loyalty','(10%)','−$9.50','Courtesy','−$5.00','Invoice total','$80.51']);
        $this->assertSame(1,substr_count($print->getContent(),'Special rate'));
        $this->assertSame(12001,Payment::sole()->gross_cents);
    }

    public function test_estimate_percentage_stays_with_its_group_and_excess_discounts_fail(): void
    {
        $this->actingAs($this->admin);
        $first = $this->project->estimates()->sole();
        $second = $first->replicate();
        $second->request_id = (string) Str::uuid();
        $second->save();
        $draft = $this->draft();
        $draft['lines'][0]['estimate_id'] = $first->id;
        $draft['lines'][1]['estimate_id'] = $second->id;
        $draft['lines'][0]['discounts'] = [
            ['scope'=>'estimate','description'=>'Loyalty','type'=>'percent','value'=>'10'],
            ['scope'=>'document','description'=>'Adjustment','type'=>'fixed','value'=>'111'],
        ];
        $this->post(self::WEB,$draft)->assertSessionHasErrors('lines.0.discounts.1.value');
        $draft['lines'][0]['discounts'][1]['value'] = '25';
        $this->post(self::WEB,$draft)->assertSessionHasNoErrors();
        $row = $this->project->invoiceDrafts()->sole();
        $this->assertSame(8501,$row->amount_cents);
        $this->assertSame(2001,$row->lines[1]['subtotal_cents']);
    }

    private function draft(): array
    {
        return [
            'request_id' => (string) Str::uuid(),
            'project_id' => $this->project->id,
            'label' => 'Private draft for import',
            'lines' => [
                ['service_id' => DB::table('service_catalog')->where('code', 'DEV-HOUR')->value('id'),
                    'quantity' => 2, 'rate' => '50.00', 'description' => 'Import changes'],
                ['service_id' => DB::table('service_catalog')->where('code', 'FIX-SMALL')->value('id'),
                    'quantity' => 1, 'rate' => '20.01'],
            ],
        ];
    }

    private function invoice(int $id, int $version, array $draft): array
    {
        return [
            'request_id' => (string) Str::uuid(), 'draft_id' => $id, 'draft_version' => $version,
            'label' => $draft['label'], 'lines' => $draft['lines'], 'amount' => '120.01',
            'tax_treatment' => 'nontaxable', 'tax_amount' => '0', 'tax_jurisdiction' => 'US-NJ',
            'tax_basis' => 'Internal evidence reference', 'tax_confirmed' => true,
            'invoice_url' => 'https://invoice.stripe.com/i/acct_demo/'.Str::uuid(),
        ];
    }

    public function test_api_requires_an_enabled_token_even_with_an_admin_session(): void
    {
        $this->actingAs($this->admin)->getJson(self::API)->assertUnauthorized();
        $this->withToken(Str::random(64))->postJson(self::API, $this->draft())->assertUnauthorized();
        $this->patchJson(self::API.'/1', ['version' => 1, 'label' => 'Test'])->assertUnauthorized();
        config(['services.invoice_drafts.token_hash' => null]);
        $this->withToken($this->token)->getJson(self::API)->assertUnauthorized();
        $this->postJson(self::API, $this->draft())->assertUnauthorized();
        $this->assertDatabaseCount('invoice_drafts', 0);
    }

    public function test_api_creates_once_and_applies_versioned_edits_without_sending_anything(): void
    {
        $payload = $this->draft();
        $draft = $this->withToken($this->token)->postJson(self::API, $payload)->assertCreated()
            ->assertJsonPath('data.amount_cents', 12001)->assertJsonCount(2, 'data.lines')
            ->assertJsonMissingPath('data.lines.0.tax_note')->json('data');
        $id = $draft['id'];
        $version = $draft['version'];
        $this->postJson(self::API, $payload)->assertOk()->assertJsonPath('data.id', $id);
        $this->postJson(self::API, ['label' => 'Conflicting retry'] + $payload)
            ->assertUnprocessable()->assertJsonValidationErrors('request_id');
        $this->assertDatabaseCount('invoice_drafts', 1);
        $this->getJson(self::API)->assertOk()->assertJsonCount(1, 'data')
            ->assertJsonPath('data.0.id', $id)->assertDontSee('Confidential owner notes');
        $url = self::API.'/'.$id;
        $this->getJson($url)->assertOk()->assertJsonPath('data.label', $payload['label']);
        $this->patchJson($url, ['version' => $version, 'label' => 'Reviewed import'])
            ->assertOk()->assertJsonPath('data.version', $version + 1)->assertJsonPath('data.amount_cents', 12001);
        $this->patchJson($url, ['version' => $version, 'label' => 'Stale edit'])->assertConflict();
        $this->patchJson($url, ['version' => $version + 1, 'lines' => [$payload['lines'][1]]])
            ->assertOk()->assertJsonPath('data.version', $version + 2)->assertJsonPath('data.amount_cents', 2001)
            ->assertJsonPath('data.label', 'Reviewed import');
        $this->assertDatabaseCount('payments', 0);
        Event::assertNotDispatched(WorkChanged::class);
        Mail::assertNothingSent();
        Notification::assertNothingSent();
    }

    public function test_api_discovery_excludes_private_records_and_writes_require_json(): void
    {
        DB::table('service_catalog')->where('code', 'DEV-HOUR')->update(['tax_note' => 'Internal tax memo']);
        DB::table('service_catalog')->where('code', 'HOST')->update(['active' => false, 'name' => 'Retired item']);
        $this->project->forceFill(['admin_notes' => 'Internal project memo'])->save();
        $projectUrl = '/api/v1/projects/'.$this->project->id;
        $this->getJson('/api/v1/services')->assertUnauthorized();
        $this->getJson($projectUrl)->assertUnauthorized();
        $this->withToken($this->token)->getJson('/api/v1/services')->assertOk()->assertSee('DEV-HOUR')
            ->assertDontSee('Internal tax memo')->assertDontSee('Retired item');
        $this->getJson($projectUrl)->assertOk()->assertDontSee('Internal project memo')
            ->assertDontSee('Confidential owner notes')->assertDontSee($this->owner->email);
        $this->post(self::API, $this->draft())->assertStatus(415);
        $this->assertDatabaseCount('invoice_drafts', 0);
    }

    public function test_estimate_links_are_scoped_and_survive_review_without_overbilling(): void
    {
        $estimate = $this->project->estimates()->sole();
        $other = $this->projectFor(User::factory()->create())->estimates()->sole();
        $payload = $this->draft();
        $this->withToken($this->token)->postJson(self::API, ['estimate_id'=>$other->id] + $payload)
            ->assertUnprocessable()->assertJsonValidationErrors('estimate_id');
        $estimate->forceFill(['status'=>'pending'])->save();
        $this->postJson(self::API, ['estimate_id'=>$estimate->id] + $payload)->assertUnprocessable();
        $estimate->forceFill(['status'=>'converted','amount_cents'=>15000])->save();
        $extra = $estimate->replicate(['request_id']);
        $extra->save();
        $draft = $this->postJson(self::API, ['estimate_id'=>$estimate->id] + $payload)
            ->assertCreated()->assertJsonPath('data.estimate_id',$estimate->id)->json('data');
        $this->actingAs($this->admin)->get('/admin/invoices?drafts=1')
            ->assertInertia(fn ($page) => $page->where('records.data.0.status','draft')->where('records.data.0.estimate_id',$estimate->id));
        $invoice = $this->invoice($draft['id'], 1, $payload);
        $url = '/work/projects/'.$this->project->id.'/payments';
        $this->postJson($url,['estimate_id'=>$extra->id] + $invoice)->assertUnprocessable();
        $this->post($url,['estimate_id'=>$estimate->id] + $invoice)->assertSessionHasNoErrors();
        $this->assertDatabaseHas('payments',['estimate_id'=>$estimate->id,'amount_cents'=>12001]);
        $this->get('/admin/invoices?drafts=1')->assertInertia(fn ($page) => $page->has('records.data',0));
        $this->postJson(self::API, ['estimate_id'=>$estimate->id] + $this->draft())
            ->assertUnprocessable()->assertJsonValidationErrors('estimate_id');
        $this->postJson(self::API, ['estimate_id'=>$extra->id] + $this->draft())->assertCreated();
    }

    public function test_no_tax_and_sandbox_link_need_only_approval_and_preserve_the_draft_total(): void
    {
        $this->actingAs($this->admin)->post(self::WEB, $this->draft())->assertSessionHasNoErrors();
        $draft = $this->project->invoiceDrafts()->sole();
        $payload = $this->invoice($draft->id, 1, $this->draft());
        unset($payload['invoice_url'],$payload['tax_amount'],$payload['tax_confirmed'],$payload['tax_basis'],$payload['tax_jurisdiction']);
        $url = '/work/projects/'.$this->project->id.'/payments';
        $this->postJson($url,$payload)->assertJsonValidationErrors('invoice_url');
        $this->app->detectEnvironment(fn ()=>'staging');
        $this->withSession(['_token'=>'test-session'])->withHeader('X-CSRF-TOKEN','test-session');
        config(['services.stripe_sandbox.mode'=>'test','services.stripe_sandbox.secret'=>'sk_test_fixture']);
        \Illuminate\Support\Facades\Http::fake(['*'=>\Illuminate\Support\Facades\Http::response([
            'id'=>'in_sandbox','livemode'=>false,'currency'=>'usd','total'=>12001,'amount_due'=>12001,
            'auto_advance'=>false,'status'=>'open','hosted_invoice_url'=>'https://invoice.stripe.com/i/automatic',
        ])]);
        $this->postJson($url,['draft_version'=>2]+$payload)->assertJsonValidationErrors('draft_id');
        \Illuminate\Support\Facades\Http::assertNothingSent();
        $this->postJson($url,$payload)->assertRedirect();
        $this->postJson($url,$payload)->assertRedirect();
        $payment = Payment::sole();
        $this->assertSame('in_sandbox',$payment->stripe_invoice_id);
        $this->assertSame('https://invoice.stripe.com/i/automatic',$payment->invoice_url);
        $this->assertSame(0,$payment->tax_cents);
        $this->assertSame(12001,$payment->amount_cents);
        $this->assertSame($payment->id,$draft->refresh()->payment_id);
        \Illuminate\Support\Facades\Http::assertSentCount(7);
    }

    public function test_stripe_preview_is_admin_only_and_never_issues_a_local_invoice(): void
    {
        \Illuminate\Support\Facades\Http::fake(function ($request) {
            $this->assertStringNotContainsString('Import changes', $request->body());
            $this->assertStringNotContainsString($this->owner->email, $request->body());
            $this->assertStringNotContainsString('/send', $request->url());
            return \Illuminate\Support\Facades\Http::response([
                'id'=>'in_test', 'livemode'=>false, 'currency'=>'usd', 'total'=>12001, 'amount_due'=>12001,
                'auto_advance'=>false, 'status'=>'open', 'hosted_invoice_url'=>'https://invoice.stripe.com/i/test',
            ]);
        });
        $this->actingAs($this->admin)->post(self::WEB, $this->draft())->assertRedirect();
        $draft = \App\Models\InvoiceDraft::sole();
        $path = self::WEB.'/'.$draft->id.'/stripe-preview';
        $this->postJson($path,['version'=>1])->assertNotFound();
        $this->withSession(['_token'=>'test-session'])->withHeader('X-CSRF-TOKEN','test-session');
        $this->app->detectEnvironment(fn () => 'staging');
        config(['services.stripe_sandbox.mode'=>'test','services.stripe_sandbox.secret'=>'sk_live_invalid']);
        $this->postJson($path,['version'=>1])->assertNotFound();
        config(['services.stripe_sandbox.secret'=>'sk_test_fixture']);
        $this->actingAs($this->owner)->postJson($path,['version'=>1])->assertForbidden();
        $this->actingAs($this->admin)->postJson($path,['version'=>2])->assertConflict();
        \Illuminate\Support\Facades\Http::assertNothingSent();
        $this->postJson($path,['version'=>1])->assertOk()->assertJsonPath('total',12001);
        $this->assertDatabaseCount('payments',0);
        $this->assertNull($draft->refresh()->payment_id);
        $this->assertNull($draft->recorded_at);
    }

    public function test_only_admin_can_cancel_an_open_current_draft_and_it_cannot_be_billed(): void
    {
        $payload = $this->draft();
        $draft = $this->withToken($this->token)->postJson(self::API,$payload)->json('data');
        $id = $draft['id'];
        $path = self::WEB.'/'.$id.'/cancel';
        $this->actingAs($this->owner)->post($path,['version'=>1])->assertForbidden();
        $this->actingAs($this->admin)->postJson($path,['version'=>2])->assertUnprocessable();
        $this->post($path,['version'=>1])->assertRedirect()->assertSessionHasNoErrors();
        $this->assertNotNull(DB::table('invoice_drafts')->sole()->cancelled_at);
        $this->getJson(self::API)->assertJsonCount(0,'data');
        $this->patchJson(self::API.'/'.$id,['version'=>2,'label'=>'Reopen'])->assertConflict();
        $this->postJson(self::API,$payload)->assertConflict();
        $this->postJson('/work/projects/'.$this->project->id.'/payments',$this->invoice($id,2,$payload))->assertUnprocessable();
        $this->get('/admin/invoices?drafts=1')->assertInertia(fn ($page)=>$page->has('records.data',0));
        $this->get('/work/invoices/covered/'.$id.'/print')->assertNotFound();
        $this->assertDatabaseCount('payments',0);
    }

    public function test_printable_invoice_checks_ownership_and_omits_private_fields(): void
    {
        $payload = $this->draft();
        $draft = $this->withToken($this->token)->postJson(self::API,$payload)->json('data');
        $this->actingAs($this->admin)->post('/work/projects/'.$this->project->id.'/payments',
            $this->invoice($draft['id'],1,$payload))->assertSessionHasNoErrors();
        $payment = Payment::sole();
        $path = '/work/invoices/issued/'.$payment->id.'/print';
        $this->get($path)->assertOk()->assertSee('SS-INV-')->assertSee('$120.01');
        $this->postJson(self::WEB.'/'.$draft['id'].'/cancel',['version'=>1])->assertUnprocessable();
        $this->actingAs(User::factory()->create())->get($path)->assertNotFound();
        $this->actingAs($this->owner)->get($path)->assertOk()->assertSee('Balance due')
            ->assertDontSee('Internal evidence reference')->assertDontSee('invoice.stripe.com');
    }

    public function test_api_rejects_protected_fields_and_invalid_lines(): void
    {
        $payload = $this->draft();
        $this->withToken($this->token);
        foreach ([
            ['lines' => []], ['lines' => [['rate' => '0.001'] + $payload['lines'][0]]],
            ['lines' => [['quantity' => 0] + $payload['lines'][0]]],
            ['lines' => [['service_id' => 99999] + $payload['lines'][0]]],
            ['lines' => [['subtotal_cents' => 1] + $payload['lines'][0]]],
            ['invoice_url' => 'https://invoice.stripe.com/i/demo'], ['payment_id' => 3],
        ] as $changes) {
            $this->postJson(self::API, $changes + $payload)->assertUnprocessable();
        }
        $this->assertDatabaseCount('invoice_drafts', 0);
        $draft = $this->postJson(self::API, $payload)->assertCreated()->json('data');
        $url = self::API.'/'.$draft['id'];
        $this->patchJson($url, ['label' => 'No version'])->assertUnprocessable();
        foreach ([
            'project_id' => $this->projectFor(User::factory()->create())->id,
            'user_id' => $this->admin->id, 'customer' => 'Other customer', 'amount_cents' => 1,
            'invoice_url' => 'https://invoice.stripe.com/i/demo', 'tax_amount' => '2.00',
            'payment_id' => 1, 'tax_confirmed' => true,
        ] as $field => $value) {
            $this->patchJson($url, ['version' => $draft['version'], 'label' => 'Invalid', $field => $value])
                ->assertUnprocessable();
        }
        $this->assertDatabaseHas('invoice_drafts', ['id' => $draft['id'], 'version' => $draft['version'], 'label' => $payload['label']]);
    }

    public function test_draft_creation_checks_budget_project_customer_and_catalog_availability(): void
    {
        $payload = $this->draft();
        $this->withToken($this->token);
        $over = [['rate' => '200.01'] + $payload['lines'][0]];
        $this->postJson(self::API, ['lines' => $over] + $payload)->assertUnprocessable()->assertJsonValidationErrors('lines');
        $cancelled = $this->projectFor($this->owner);
        $cancelled->forceFill(['status' => 'cancelled'])->save();
        $inactive = $this->projectFor(User::factory()->create(['is_active' => false]));
        foreach ([$cancelled->id, $inactive->id, 99999] as $id) {
            $this->postJson(self::API, ['project_id' => $id] + $payload)
                ->assertUnprocessable()->assertJsonValidationErrors('project_id');
        }
        DB::table('service_catalog')->where('code', 'DEV-HOUR')->update(['active' => false]);
        $this->postJson(self::API, $payload)->assertUnprocessable()->assertJsonValidationErrors('lines.0.service_id');
        $this->assertDatabaseCount('invoice_drafts', 0);
    }

    public function test_web_drafts_are_private_to_admins_and_scoped_to_the_selected_customer(): void
    {
        $payload = $this->draft();
        $this->actingAs($this->owner)->post(self::WEB, $payload)->assertForbidden();
        $this->actingAs($this->admin)->post(self::WEB, $payload)->assertRedirect()->assertSessionHasNoErrors();
        $row = DB::table('invoice_drafts')->sole();
        $changes = ['label' => 'Internal revised draft', 'version' => $row->version];
        $this->patch(self::WEB.'/'.$row->id, $changes)->assertRedirect()->assertSessionHasNoErrors();
        $this->patch(self::WEB.'/'.$row->id, $changes)->assertSessionHasErrors('version');
        $this->get('/work?customer='.$this->owner->id)->assertInertia(fn (Assert $page) => $page
            ->has('drafts', 1)->where('drafts.0.label', $changes['label'])->where('drafts.0.version', $row->version + 1));
        $this->get('/work?customer='.User::factory()->create()->id)->assertInertia(fn (Assert $page) => $page->has('drafts', 0));
        $this->actingAs($this->owner)->get('/work')->assertDontSee($changes['label'])
            ->assertInertia(fn (Assert $page) => $page->has('drafts', 0));
        $this->patch(self::WEB.'/'.$row->id, $changes)->assertForbidden();
        $this->assertDatabaseCount('payments', 0);
    }

    public function test_only_an_admin_can_issue_the_current_matching_draft_exactly_once(): void
    {
        $payload = $this->draft();
        $draft = $this->withToken($this->token)->postJson(self::API, $payload)->assertCreated()->json('data');
        $id = $draft['id'];
        $version = $draft['version'];
        $this->patchJson(self::API.'/'.$id, ['version' => $version, 'label' => 'Approved import'])->assertOk();
        $payload['label'] = 'Approved import';
        $bill = $this->invoice($id, $version + 1, $payload);
        $url = '/work/projects/'.$this->project->id.'/payments';
        $this->actingAs($this->owner)->postJson($url, $bill)->assertForbidden();
        $this->actingAs($this->admin);
        $other = $this->projectFor($this->owner);
        $this->postJson("/work/projects/$other->id/payments", $bill)->assertUnprocessable();
        $differentLines = $bill['lines'];
        $differentLines[0]['description'] = 'Unreviewed change';
        foreach ([
            ['draft_version' => $version], ['label' => 'New label'], ['lines' => $differentLines],
            ['tax_treatment'=>'taxable','tax_amount'=>'1.00','tax_confirmed'=>false],
        ] as $change) {
            $this->postJson($url, $change + $bill)->assertUnprocessable();
        }
        $this->assertDatabaseCount('payments', 0);
        $this->assertDatabaseHas('invoice_drafts', ['id' => $id, 'payment_id' => null]);
        $this->post($url, $bill)->assertSessionHasNoErrors();
        $this->post($url, $bill)->assertSessionHasNoErrors();
        $this->postJson($url, $this->invoice($id, $version + 1, $payload))->assertUnprocessable();
        $this->assertDatabaseCount('payments', 1);
        $this->assertDatabaseHas('invoice_drafts', ['id' => $id, 'payment_id' => Payment::sole()->id]);
        Event::assertDispatchedTimes(WorkChanged::class, 1);
        $this->getJson(self::API.'/'.$id)->assertOk()->assertDontSee('Internal evidence reference')->assertDontSee('invoice.stripe.com');
        $this->getJson(self::API)->assertOk()->assertJsonCount(0, 'data');
        $this->patchJson(self::API.'/'.$id, ['version' => $version + 1, 'label' => 'Late edit'])->assertConflict();
        $this->get('/work?customer='.$this->owner->id)->assertInertia(fn (Assert $page) => $page->has('drafts', 0));
    }

    public function test_finalization_rechecks_project_balance_after_an_intervening_invoice(): void
    {
        $payload = $this->draft();
        $draft = $this->withToken($this->token)->postJson(self::API, $payload)->assertCreated()->json('data');
        $bill = $this->invoice($draft['id'], $draft['version'], $payload);
        $other = $this->invoice($draft['id'], $draft['version'], $payload);
        unset($other['draft_id'], $other['draft_version'], $other['lines']);
        $other['label'] = 'Independent charge';
        $other['amount'] = '280.01';
        $url = '/work/projects/'.$this->project->id.'/payments';
        $this->actingAs($this->admin)->post($url, $other)->assertSessionHasNoErrors();
        $this->postJson($url, $bill)->assertUnprocessable();
        $this->assertDatabaseCount('payments', 1);
        $this->assertDatabaseHas('invoice_drafts', ['id' => $draft['id'], 'payment_id' => null]);
        Event::assertDispatchedTimes(WorkChanged::class, 1);
    }

    public function test_only_admin_can_record_a_current_warranty_draft_and_only_its_customer_can_view_it(): void
    {
        $payload = $this->draft();
        $payload['lines'] = [['quantity' => 1.25, 'warranty' => true] + $payload['lines'][0]];
        $draft = $this->withToken($this->token)->postJson(self::API, $payload)->assertCreated()
            ->assertJsonPath('data.amount_cents', 0)
            ->assertJsonPath('data.lines.0.value_cents', 6250)
            ->assertJsonPath('data.lines.0.subtotal_cents', 0)
            ->assertJsonPath('data.lines.0.warranty', true)->json('data');
        $id = $draft['id'];
        $url = self::WEB.'/'.$id.'/record';
        $version = $draft['version'];
        $this->patchJson(self::API.'/'.$id, ['version' => $version, 'label' => 'Warranty correction'])->assertOk();
        $current = ['version' => $version + 1];
        $this->actingAs($this->owner)->get('/work')->assertDontSee('Warranty correction')
            ->assertInertia(fn (Assert $page) => $page->has('warrantyInvoices', 0));
        $this->postJson($url, $current)->assertForbidden();
        $this->actingAs($this->admin)->postJson($url, ['version' => $version])->assertUnprocessable();
        $this->assertDatabaseHas('invoice_drafts', ['id' => $id, 'recorded_at' => null]);
        $this->post($url, $current)->assertRedirect()->assertSessionHasNoErrors();
        $row = DB::table('invoice_drafts')->sole();
        $this->assertNotNull($row->recorded_at);
        $this->assertNull($row->payment_id);
        $this->travel(1)->minute();
        $this->post($url, $current)->assertRedirect()->assertSessionHasNoErrors();
        $this->assertSame($row->recorded_at, DB::table('invoice_drafts')->sole()->recorded_at);
        $this->getJson(self::API)->assertOk()->assertJsonCount(0, 'data');
        $this->patchJson(self::API.'/'.$id, ['version' => $row->version, 'label' => 'Late change'])->assertConflict();
        $this->actingAs($this->owner)->get('/work')->assertInertia(fn (Assert $page) => $page
            ->has('warrantyInvoices', 1)->where('warrantyInvoices.0.label', 'Warranty correction')
            ->where('warrantyInvoices.0.lines.0.value_cents', 6250)->where('warrantyInvoices.0.amount_cents', 0));
        $this->actingAs(User::factory()->create())->get('/work')->assertDontSee('Warranty correction')
            ->assertInertia(fn (Assert $page) => $page->has('warrantyInvoices', 0));
        $this->assertDatabaseCount('payments', 0);
        $this->assertSame(40001, $this->project->remainingCents());
        Event::assertNotDispatched(WorkChanged::class);
        Mail::assertNothingSent();
        Notification::assertNothingSent();
    }

    public function test_mixed_invoice_charges_only_nonwarranty_hours_and_preserves_the_waived_value(): void
    {
        $payload = $this->draft();
        $hour = $payload['lines'][0];
        $payload['lines'] = [
            ['warranty' => true, 'quantity' => '1.25'] + $hour,
            ['quantity' => '0.75', 'description' => 'Additional changes'] + $hour,
        ];
        $draft = $this->withToken($this->token)->postJson(self::API, $payload)->assertCreated()
            ->assertJsonPath('data.amount_cents', 3750)
            ->assertJsonPath('data.lines.0.value_cents', 6250)
            ->assertJsonPath('data.lines.0.subtotal_cents', 0)
            ->assertJsonPath('data.lines.1.subtotal_cents', 3750)->json('data');
        $this->actingAs($this->admin)->postJson(self::WEB.'/'.$draft['id'].'/record', ['version' => $draft['version']])
            ->assertUnprocessable();
        $bill = $this->invoice($draft['id'], $draft['version'], $payload);
        $url = '/work/projects/'.$this->project->id.'/payments';
        $this->postJson($url, ['amount' => '100.00'] + $bill)->assertUnprocessable();
        $bill['amount'] = '37.50';
        $this->post($url, $bill)->assertSessionHasNoErrors();
        $this->post($url, $bill)->assertSessionHasNoErrors();
        $payment = Payment::sole();
        $this->assertSame(3750, $payment->amount_cents);
        $this->assertTrue($payment->lines[0]['warranty']);
        $this->assertSame(6250, $payment->lines[0]['value_cents']);
        $this->assertSame(0, $payment->lines[0]['subtotal_cents']);
        $this->assertSame(36251, $this->project->remainingCents());
        Event::assertDispatchedTimes(WorkChanged::class, 1);
    }

    public function test_drafts_reject_invalid_warranty_units_overprecise_quantities_and_accidental_zero_totals(): void
    {
        $payload = $this->draft();
        [$hour, $fixed] = $payload['lines'];
        $this->withToken($this->token);
        foreach ([
            ['warranty' => true] + $fixed,
            ['quantity' => '1.25'] + $fixed,
            ['quantity' => '1.125'] + $hour,
            ['quantity' => '0.001', 'warranty' => true] + $hour,
            ['quantity' => '0.00', 'warranty' => true] + $hour,
            ['quantity' => '0.01', 'rate' => '0.01'] + $hour,
            ['value_cents' => 0, 'warranty' => true] + $hour,
        ] as $line) {
            $this->postJson(self::API, ['lines' => [$line]] + $payload)->assertUnprocessable();
        }
        $this->assertDatabaseCount('invoice_drafts', 0);
    }

    public function test_draft_blocks_completion_until_no_charge_invoice_is_recorded(): void
    {
        $payload = ['credit_amount'=>'120.01','credit_label'=>'Warranty'] + $this->draft();
        $draft = $this->withToken($this->token)->postJson(self::API, $payload)->assertCreated()->json('data');
        $url = "/work/projects/{$this->project->id}/updates";
        $done = ['status'=>'completed','body'=>'Work delivered','billing_final'=>true];
        $this->actingAs($this->admin)->post($url, $done)->assertSessionHasErrors('status');
        $this->post(self::WEB.'/'.$draft['id'].'/record', ['version'=>$draft['version']])->assertSessionHasNoErrors();
        $this->post($url, $done)->assertSessionHasNoErrors();
        $this->assertSame('completed', $this->project->refresh()->status);
        $this->assertDatabaseCount('payments', 0);
        $this->postJson(self::API, $this->draft())->assertUnprocessable()->assertJsonValidationErrors('project_id');
    }

    public function test_full_manual_credit_can_be_recorded_without_payment_and_keeps_the_original_value(): void
    {
        $payload = ['credit_amount' => '120.01', 'credit_label' => 'WELCOME'] + $this->draft();
        $draft = $this->withToken($this->token)->postJson(self::API, $payload)->assertCreated()
            ->assertJsonPath('data.credit_cents', 12001)->assertJsonPath('data.credit_label', 'WELCOME')
            ->assertJsonPath('data.gross_cents', 12001)->assertJsonPath('data.warranty_cents', 0)
            ->assertJsonPath('data.amount_cents', 0)->json('data');
        $this->postJson(self::API, $payload)->assertOk()->assertJsonPath('data.id', $draft['id']);
        $this->actingAs($this->admin)->post(self::WEB.'/'.$draft['id'].'/record', ['version' => $draft['version']])
            ->assertRedirect()->assertSessionHasNoErrors();
        $this->assertNotNull(DB::table('invoice_drafts')->sole()->recorded_at);
        $this->actingAs($this->owner)->get('/work')->assertInertia(fn (Assert $page) => $page
            ->where('warrantyInvoices.0.credit_cents', 12001)->where('warrantyInvoices.0.credit_label', 'WELCOME')
            ->where('warrantyInvoices.0.amount_cents', 0));
        $this->assertDatabaseCount('payments', 0);
        $this->assertSame(40001, $this->project->remainingCents());
        Event::assertNotDispatched(WorkChanged::class);
        Mail::assertNothingSent();
        Notification::assertNothingSent();
    }

    public function test_credit_is_applied_after_warranty_and_only_the_net_subtotal_is_billed(): void
    {
        $payload = ['credit_amount' => '5.01', 'credit_label' => 'Referral credit'] + $this->draft();
        $payload['lines'][0]['warranty'] = true;
        $this->withToken($this->token);
        foreach ([
            ['credit_amount' => '20.02'], ['credit_amount' => '-1.00'], ['credit_amount' => '1.125'],
            ['credit_label' => ' '], ['credit_label' => null],
        ] as $change) {
            $this->postJson(self::API, $change + $payload)->assertUnprocessable();
        }
        $this->assertDatabaseCount('invoice_drafts', 0);
        $draft = $this->postJson(self::API, $payload)->assertCreated()
            ->assertJsonPath('data.gross_cents', 12001)->assertJsonPath('data.warranty_cents', 10000)
            ->assertJsonPath('data.credit_cents', 501)->assertJsonPath('data.credit_label', 'Referral credit')
            ->assertJsonPath('data.amount_cents', 1500)->json('data');
        $bill = [
            'credit_amount' => $payload['credit_amount'], 'credit_label' => $payload['credit_label'], 'amount' => '15.00',
            'tax_amount' => '1.00', 'tax_treatment' => 'taxable',
        ] + $this->invoice($draft['id'], $draft['version'], $payload);
        $url = '/work/projects/'.$this->project->id.'/payments';
        $this->actingAs($this->admin)->postJson($url, ['amount' => '20.01'] + $bill)->assertUnprocessable();
        $this->postJson($url, ['credit_label' => 'Different reason'] + $bill)->assertUnprocessable();
        $this->post($url, $bill)->assertSessionHasNoErrors();
        $this->post($url, $bill)->assertSessionHasNoErrors();
        $payment = Payment::sole();
        $this->assertSame(1600, $payment->amount_cents);
        $this->assertSame(100, $payment->tax_cents);
        $this->assertSame(12001, $payment->gross_cents);
        $this->assertSame(10000, $payment->warranty_cents);
        $this->assertSame(501, $payment->credit_cents);
        $this->assertSame('Referral credit', $payment->credit_label);
        $this->assertSame(38501, $this->project->remainingCents());
        Event::assertDispatchedTimes(WorkChanged::class, 1);
    }

    public function test_credit_only_edits_recalculate_net_and_do_not_overwrite_other_fields(): void
    {
        $draft = $this->withToken($this->token)->postJson(self::API, $this->draft())->assertCreated()->json('data');
        $url = self::API.'/'.$draft['id'];
        $version = $draft['version'];
        $this->patchJson($url, ['version' => $version, 'credit_amount' => '20.01', 'credit_label' => 'Promo'])
            ->assertOk()->assertJsonPath('data.amount_cents', 10000)->assertJsonPath('data.credit_cents', 2001);
        $this->patchJson($url, ['version' => $version + 1, 'label' => 'Project milestone'])
            ->assertOk()->assertJsonPath('data.credit_label', 'Promo')->assertJsonPath('data.amount_cents', 10000);
        $this->patchJson($url, ['version' => $version + 2, 'credit_amount' => '0', 'credit_label' => null])
            ->assertOk()->assertJsonPath('data.credit_cents', 0)->assertJsonPath('data.credit_label', null)
            ->assertJsonPath('data.amount_cents', 12001)->assertJsonPath('data.label', 'Project milestone');
        $this->assertDatabaseCount('payments', 0);
    }
}
