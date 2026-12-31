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
