<?php

namespace App\Exceptions;

use Illuminate\Http\RedirectResponse;
use RuntimeException;

/**
 * Action refusée sur un litige (déjà traité, Stripe absent ou en erreur) :
 * l'utilisateur revoit la page avec le motif en `flash.error`.
 */
class DisputeRefused extends RuntimeException
{
    public function report(): bool
    {
        return true;
    }

    public function render(): RedirectResponse
    {
        return back()->with('error', $this->getMessage());
    }
}
