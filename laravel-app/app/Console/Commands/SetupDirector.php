<?php

namespace App\Console\Commands;

use App\Models\User;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\Validator;
use Illuminate\Validation\Rules\Password;

class SetupDirector extends Command
{
    protected $signature = 'dsr:setup-director';
    protected $description = 'Create the first Daily Sales Report director account';

    public function handle(): int
    {
        $username = strtolower(trim($this->ask('Director username')));
        $name = trim($this->ask('Director name'));
        $email = trim((string) $this->ask('Director email (optional)')) ?: null;
        $password = $this->secret(app()->isProduction()
            ? 'Director password (12+ characters, mixed case, number, symbol)'
            : 'Director password (4+ characters)');

        $passwordValidation = Validator::make(
            ['password' => $password],
            ['password' => ['required', 'string', Password::default(), 'max:200']],
        );

        if ($passwordValidation->fails()) {
            $this->error($passwordValidation->errors()->first('password'));
            return self::FAILURE;
        }
        $user = User::where('username', $username)->first();
        if ($user && !$user->isDirector()) {
            $this->error('That username belongs to a branch account.');
            return self::FAILURE;
        }
        if ($email && User::where('email', $email)->where('id', '!=', $user?->id ?? 0)->exists()) {
            $this->error('That email address is already assigned to an account.');
            return self::FAILURE;
        }

        $user ??= new User();
        $user->fill([
            'name' => $name, 'username' => $username, 'email' => $email,
            'password' => Hash::make($password), 'role' => 'director',
            'branch' => null, 'active' => true, 'email_verified_at' => now(),
        ])->save();
        $this->info('Director account is ready. Sign in at /login.');

        return self::SUCCESS;
    }
}
