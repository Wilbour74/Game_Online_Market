<?php

namespace App\Enums;

enum KeyReportStatus: string
{
    case OPEN = 'open';
    case SELLER_REPLIED = 'seller_replied';
    case REFUNDED = 'refunded';
    case REPLACED = 'replaced';
    case REJECTED = 'rejected';

    public function label(): string
    {
        return match ($this) {
            self::OPEN => 'Ouvert',
            self::SELLER_REPLIED => 'Réponse du vendeur',
            self::REFUNDED => 'Remboursé',
            self::REPLACED => 'Clé remplacée',
            self::REJECTED => 'Rejeté',
        };
    }

    /**
     * Litige en cours : ni remboursé, ni remplacé, ni rejeté.
     *
     * @return list<self>
     */
    public static function unresolved(): array
    {
        return [self::OPEN, self::SELLER_REPLIED];
    }

    public function isResolved(): bool
    {
        return ! in_array($this, self::unresolved(), true);
    }
}
