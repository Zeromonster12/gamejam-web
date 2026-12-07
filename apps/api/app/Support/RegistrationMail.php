<?php

namespace App\Support;

use App\Mail\RegistrationConfirmation;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Mail;
use Throwable;

class RegistrationMail
{
    public static function enabled(): bool
    {
        return (bool) config('gamejam.mail.registration_confirmation')
            && ! in_array(config('mail.default'), ['log', 'array'], true);
    }

    public static function send(string $mode, array $people): void
    {
        $event = (string) config('gamejam.event_name');
        $sent = 0;
        foreach ($people as $i => $p) {
            if (! $p['email']) {
                continue;
            }
            $intro = match (true) {
                $i > 0 => "vedúci tímu ťa zaregistroval(a) ako člena tímu na {$event}.",
                $mode === 'team' => "zaregistroval(a) si svoj tím na {$event}.",
                default => "zaregistroval(a) si sa na {$event} ako sólo hráč – do tímu ťa priradia organizátori.",
            };
            try {
                Mail::to($p['email'])->send(new RegistrationConfirmation($intro, $i === 0));
                $sent++;
            } catch (Throwable $e) {
                Log::error('[register] confirmation mail failed', ['code' => ErrorCode::of($e)]);
            }
        }
        Log::info("[register] confirmation mails sent={$sent}");
    }
}
