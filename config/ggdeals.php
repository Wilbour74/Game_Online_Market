<?php

return [

    /*
    |--------------------------------------------------------------------------
    | Délai de garantie
    |--------------------------------------------------------------------------
    |
    | Nombre de jours après le paiement pendant lesquels l'acheteur peut
    | signaler une clé. C'est aussi le délai avant que les gains d'une vente
    | soient disponibles pour le vendeur.
    |
    */

    'guarantee_days' => (int) env('GGDEALS_GUARANTEE_DAYS', 14),

];
