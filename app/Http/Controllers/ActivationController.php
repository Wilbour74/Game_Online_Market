<?php

namespace App\Http\Controllers;

use App\Enums\Launcher;
use Inertia\Inertia;
use Inertia\Response;

class ActivationController extends Controller
{
    /**
     * Guide d'activation d'un launcher. Le contenu des étapes est dans
     * resources/js/utils/activationGuides.js, partagé avec la commande.
     */
    public function show(string $launcher): Response
    {
        $launcher = Launcher::tryFrom($launcher) ?? abort(404);

        return Inertia::render('Activation/Show', [
            'launcher' => $launcher->toOption(),
            'launchers' => Launcher::options(),
        ]);
    }
}
