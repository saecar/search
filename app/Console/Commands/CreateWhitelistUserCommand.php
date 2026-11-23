<?php

namespace App\Console\Commands;

use App\Models\Profile;
use App\Models\User;
use Illuminate\Console\Command;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\Hash;

class CreateWhitelistUserCommand extends Command
{
    /**
     * The name and signature of the console command.
     *
     * @var string
     */
    protected $signature = 'user:create-whitelist 
                            {email : Email address of the whitelisted account}
                            {--name=Whitelist User : Name of the user}
                            {--password=password123 : Plain text password}
                            {--role=pelamar : Role for the user (default: pelamar)}';

    /**
     * The console command aliases.
     *
     * @var array<int, string>
     */
    protected $aliases = ['automation:create-user'];

    /**
     * The console command description.
     *
     * @var string
     */
    protected $description = 'Provision a verified whitelisted user account for automation access.';

    /**
     * Execute the console command.
     */
    public function handle(): int
    {
        $email = strtolower(trim((string) $this->argument('email')));
        $whitelist = array_map(fn ($e) => strtolower(trim((string) $e)), (array) config('automation.whitelist', []));

        if (! in_array($email, $whitelist, true)) {
            $this->warn("Perhatian: Email [{$email}] belum terdaftar dalam AUTOMATION_WHITELIST di .env.");
            if ($this->input->isInteractive() && ! $this->confirm('Tetap buat user ini?', true)) {
                return self::FAILURE;
            }
        }

        $user = User::where('email', $email)->first();

        if ($user) {
            $user->name = (string) $this->option('name');
            $user->password = Hash::make((string) $this->option('password'));
            $user->role = (string) $this->option('role');
            $user->email_verified_at = Carbon::now();
            $user->save();

            $this->info("User whitelist [{$email}] berhasil diperbarui dan diverifikasi.");
        } else {
            $user = new User;
            $user->name = (string) $this->option('name');
            $user->email = $email;
            $user->password = Hash::make((string) $this->option('password'));
            $user->role = (string) $this->option('role');
            $user->email_verified_at = Carbon::now();
            $user->save();

            Profile::firstOrCreate(['user_id' => $user->id], ['skills' => []]);

            $this->info("User whitelist baru [{$email}] berhasil dibuat dengan status verified.");
        }

        return self::SUCCESS;
    }
}
