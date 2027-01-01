<?php
use Illuminate\Support\Facades\Artisan;
use App\Models\User;

Artisan::command('webhooks:prune', function () {
    $this->info('Removed '.\App\Models\WebhookEvent::pruneProcessed().' expired webhook deliveries.');
})->daily();

Artisan::command('studio:stripe-test', function (\App\Services\StripeSandbox $stripe) {
    $draft = new \App\Models\InvoiceDraft([
        'version'=>1, 'lines'=>[['value_cents'=>15000],['value_cents'=>6250]],
        'warranty_cents'=>6250, 'credit_cents'=>1500, 'amount_cents'=>13500,
    ]);
    $result = $stripe->preview($draft);
    $this->info('Verified test invoice '.$result['id'].' · USD cents '.$result['total']);
})->purpose('Check a fictional credited invoice in Stripe test mode');

Artisan::command('studio:inbox {id} {--revoke}', function () {
    $user = User::findOrFail($this->argument('id'));
    $grant = !$this->option('revoke');
    if ($grant && (!$user->is_active || !$user->hasVerifiedEmail())) {
        $this->error('Administrator access requires an active account with verified email.');
        return 1;
    }
    $action = $grant ? 'Grant' : 'Remove';
    if ($this->confirm("$action full administrator access for account #$user->id ($user->email)?")) {
        $user->is_admin = $grant;
        $user->save();
        $this->info('Updated administrator access.');
    }
})->purpose('Manage full administrator access for a verified account ID');

$summary = Artisan::command('studio:admin-digest', function () {
    \App\Services\AdminDigest::deliver();
})->purpose('Send one pending studio activity summary, if any');
$interval = config('mail.admin_digest_minutes');
if (isset(\App\Services\AdminDigest::SCHEDULES[$interval])) {
    $summary->cron(\App\Services\AdminDigest::SCHEDULES[$interval]);
}
