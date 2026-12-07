<?php

use App\Models\User;
use App\Support\Housekeeping;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schedule;

Artisan::command('admin:create {email} {--name=} {--password-stdin : heslo z STDIN (pre skripty)}', function (string $email) {
    $email = mb_strtolower(trim($email));
    if (! filter_var($email, FILTER_VALIDATE_EMAIL)) {
        $this->error('Neplatný e-mail.');

        return 1;
    }
    $password = $this->option('password-stdin')
        ? rtrim((string) stream_get_contents(STDIN), "\r\n")
        : (string) $this->secret('Heslo (aspoň 12 znakov)');
    if (mb_strlen($password) < 12 || strlen($password) > 256) {
        $this->error('Heslo musí mať 12 – 256 znakov.');

        return 1;
    }
    if (! $this->option('password-stdin') && $this->secret('Heslo znova') !== $password) {
        $this->error('Heslá sa nezhodujú.');

        return 1;
    }

    $user = User::query()->whereRaw('lower(email) = ?', [$email])->first();
    $name = $this->option('name') ?: ($user?->name ?? strstr($email, '@', true));
    if ($user) {
        $user->forceFill(['name' => $name, 'password' => $password])->save();
        DB::table(config('session.table', 'sessions'))->where('user_id', $user->id)->delete();
        $this->info("Účet {$email} aktualizovaný (nové heslo, všetky sessions odhlásené).");
    } else {
        User::query()->forceCreate(['name' => $name, 'email' => $email, 'password' => $password]);
        $this->info("Účet organizátora {$email} vytvorený.");
    }

    return 0;
})->purpose('Vytvorí účet organizátora alebo mu nastaví nové heslo');

Artisan::command('admin:list', function () {
    $this->table(['ID', 'Meno', 'E-mail', 'Vytvorený'], User::query()->orderBy('id')->get(['id', 'name', 'email', 'created_at'])->toArray());
})->purpose('Vypíše účty organizátorov');

Artisan::command('admin:delete {email}', function (string $email) {
    $user = User::query()->whereRaw('lower(email) = ?', [mb_strtolower(trim($email))])->first();
    if (! $user) {
        $this->error('Účet neexistuje.');

        return 1;
    }
    DB::table(config('session.table', 'sessions'))->where('user_id', $user->id)->delete();
    $user->delete();
    $this->info("Účet {$user->email} zmazaný.");

    return 0;
})->purpose('Zmaže účet organizátora a odhlási ho');

Artisan::command('gamejam:housekeeping', function () {
    foreach (Housekeeping::run() as $k => $n) {
        $this->line("{$k}: {$n}");
    }
})->purpose('GDPR upratovanie: anonymizácia IP odtlačkov, mazanie starých pokusov');

Schedule::command('gamejam:housekeeping')->everyTenMinutes()->withoutOverlapping();
