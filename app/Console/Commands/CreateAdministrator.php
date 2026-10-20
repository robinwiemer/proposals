<?php
namespace App\Console\Commands;
use App\Models\User;
use Illuminate\Console\Command;
use Illuminate\Support\Str;
use Illuminate\Support\Facades\Validator;

class CreateAdministrator extends Command
{
    protected $signature = 'proposals:admin {email?} {--name=Administrator} {--generate : Zufälliges Kennwort erstellen}';
    protected $description = 'Ein Administratorkonto anlegen (bestehende Konten werden nicht überschrieben)';
    public function handle(): int
    {
        $email = strtolower($this->argument('email') ?: $this->ask('E-Mail-Adresse'));
        $password = $this->option('generate') ? Str::password(20) : $this->secret('Passwort (mindestens 12 Zeichen)');
        $validator = Validator::make(['email' => $email, 'password' => $password], ['email' => 'required|email|unique:users,email', 'password' => 'required|string|min:12']);
        if ($validator->fails()) { $this->error($validator->errors()->first()); return self::FAILURE; }
        $user = User::create(['name' => $this->option('name'), 'email' => $email, 'password' => $password, 'role' => 'admin', 'active' => true]);
        $user->forceFill(['email_verified_at' => now()])->save();
        $this->info('Administrator angelegt: '.$email);
        if ($this->option('generate')) $this->line('Einmalig angezeigtes Passwort: '.$password);
        return self::SUCCESS;
    }
}
