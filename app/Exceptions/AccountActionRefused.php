<?php

namespace App\Exceptions;

use Illuminate\Http\RedirectResponse;
use RuntimeException;

/**
 * Action métier refusée sur un compte : l'utilisateur revoit la page avec le
 * motif en `flash.error`.
 */
class AccountActionRefused extends RuntimeException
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
