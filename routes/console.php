<?php
use Illuminate\Support\Facades\Artisan;
use App\Models\User;

Artisan::command('studio:inbox {id} {--revoke}', function () {
    $user = User::findOrFail($this->argument('id'));
    $grant = !$this->option('revoke');
    $action = $grant ? 'Grant' : 'Remove';
    if ($this->confirm("$action inbox access for account #$user->id ($user->email)?")) {
        $user->is_admin = $grant;
        $user->save();
        $this->info('Updated inbox access.');
    }
})->purpose('Manage studio inbox access for a verified account ID');
