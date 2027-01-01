<?php

use App\Models\User;
use Illuminate\Contracts\Console\Kernel;
use Illuminate\Support\Facades\Artisan;

require 'vendor/autoload.php';
$app = require 'bootstrap/app.php';
$app->make(Kernel::class)->bootstrap();
$path = config('database.connections.sqlite.database');
if (! $app->environment('browser') || config('database.default') !== 'sqlite' ||
    config('database.connections.sqlite.url') || !is_file($path) || filesize($path) !== 0 ||
    realpath(dirname($path, 2)) !== realpath(base_path('private')) || config('mail.default') !== 'array') {
    throw new RuntimeException('Browser tests require a new isolated SQLite file and in-memory mail.');
}
// Only this disposable, isolated fixture needs fast schema setup on Windows.
config(['database.connections.sqlite.synchronous' => 'OFF']);
if (Artisan::call('migrate', ['--force' => true]) !== 0) {
    throw new RuntimeException(Artisan::output());
}
User::factory()->create(['email' => 'admin@example.test', 'password' => 'OnlyForBrowserTests!', 'is_admin' => true]);

$client = User::factory()->create(['email'=>'combined@example.test']);
$project = $client->projects()->create(['title'=>'Combined billing example']);
$client->projects()->create(['title'=>'Unrelated job']);
foreach (['Design'=>25000, 'Setup'=>10000] as $title=>$amount) {
    $offer = new \App\Models\Estimate([
        'user_id'=>$client->id, 'title'=>$title, 'scope'=>$title.' scope',
        'amount_cents'=>$amount, 'terms'=>'On delivery', 'due_date'=>today()->addMonth(),
    ]);
    $offer->forceFill(['project_id'=>$title==='Design'?$project->id:null,
        'status'=>$title==='Design'?'converted':'accepted','decided_at'=>now()])->save();
    if ($title==='Design') {
        \Illuminate\Support\Facades\DB::table('project_tasks')->insert([
            'project_id'=>$project->id,'estimate_id'=>$offer->id,'position'=>0,'title'=>'Design',
            'description'=>'Delivered design files','amount_cents'=>$amount,
            'source_line'=>json_encode(['quantity'=>1,'unit'=>'fixed','subtotal_cents'=>$amount]),
        ]);
    }
}
