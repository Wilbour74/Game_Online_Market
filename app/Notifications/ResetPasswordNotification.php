<?php

namespace App\Notifications;

use Illuminate\Auth\Notifications\ResetPassword;
use Illuminate\Bus\Queueable;
use Illuminate\Contracts\Queue\ShouldBeEncrypted;
use Illuminate\Contracts\Queue\ShouldQueue;

/**
 * Envoyé par la file d'attente : une panne du serveur mail ne change pas la
 * réponse du formulaire, qui révélerait sinon qu'un compte existe. Le job porte
 * le jeton de réinitialisation : il est chiffré.
 */
class ResetPasswordNotification extends ResetPassword implements ShouldBeEncrypted, ShouldQueue
{
    use Queueable;

    /** @var list<int> Secondes d'attente avant chaque nouvel essai. */
    public array $backoff = [30, 120];
}
