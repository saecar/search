<?php

namespace App\Console\Commands;

use App\Models\User;
use Illuminate\Console\Command;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\Hash;

class CreateAdminUserCommand extends Command
{
    /**
     * The name and signature of the console command.
     *
     * @var string
     */
    protected $signature = 'user:create-admin 
                            {email : Email address for the administrator}
                            {--name=Administrator : Admin display name}
                            {--password=adminpassword123 : Plain text password}';

    /**
     * The console command description.
     *
     * @var string
     */
    protected $description = 'Provision or promote a user to administrator role via CLI.';

    /**
     * Execute the console command.
     */
    public function handle(): int
    {
        $email = strtolower(trim((string) $this->argument('email')));

        $user = User::where('email', $email)->first();

        if ($user) {
            $user->role = User::ROLE_ADMIN;
            $user->email_verified_at = Carbon::now();
            $user->save();

            $this->info("User existing [{$email}] berhasil dipromosikan menjadi Admin.");
        } else {
            $user = new User;
            $user->name = (string) $this->option('name');
            $user->email = $email;
            $user->password = Hash::make((string) $this->option('password'));
            $user->role = User::ROLE_ADMIN;
            $user->email_verified_at = Carbon::now();
            $user->save();

            $this->info("Admin baru [{$email}] berhasil dibuat via CLI.");
        }

        return self::SUCCESS;
    }
}
