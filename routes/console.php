<?php

use Illuminate\Foundation\Inspiring;
use Illuminate\Support\Facades\Artisan;

Artisan::command('inspire', function () {
    $this->comment(Inspiring::quote());
})->purpose('Display an inspiring quote');


// Trusted local provisioning until the Google sign-in flow issues API tokens.
\Illuminate\Support\Facades\Artisan::command('api:issue-token {user_id}', function () {
    $user = \App\Models\User::findOrFail($this->argument('user_id'));
    if ($user->status !== \App\Enums\UserStatus::Active || $user->role === null) {
        $this->error('Activate the user and assign a role first.');

        return 1;
    }
    $token = bin2hex(random_bytes(32));
    $user->forceFill(['api_token_hash' => hash('sha256', $token)])->save();
    $this->line($token);

    return 0;
});
