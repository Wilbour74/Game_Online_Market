<?php

namespace App\Enums;

enum SellerType: string
{
    case INDIVIDUAL = 'individual';
    case PROFESSIONAL = 'professional';

    /** Mention publique sur chaque offre. */
    public function label(): string
    {
        return match ($this) {
            self::INDIVIDUAL => 'Particulier',
            self::PROFESSIONAL => 'Vendeur pro',
        };
    }
}
