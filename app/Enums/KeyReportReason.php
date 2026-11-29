<?php

namespace App\Enums;

/**
 * Motifs de signalement : la liste fermée de la page Garantie.
 */
enum KeyReportReason: string
{
    case ALREADY_USED = 'already_used';
    case INVALID = 'invalid';
    case NOT_RECEIVED = 'not_received';
    case WRONG_LAUNCHER_OR_REGION = 'wrong_launcher_or_region';
    case REVOKED = 'revoked';

    public function label(): string
    {
        return match ($this) {
            self::ALREADY_USED => 'Clé déjà utilisée',
            self::INVALID => 'Clé invalide',
            self::NOT_RECEIVED => 'Clé non reçue',
            self::WRONG_LAUNCHER_OR_REGION => 'Mauvais launcher ou mauvaise région',
            self::REVOKED => 'Clé révoquée',
        };
    }

    /**
     * @return array{value: string, label: string}
     */
    public function toOption(): array
    {
        return ['value' => $this->value, 'label' => $this->label()];
    }

    /**
     * @return list<array{value: string, label: string}>
     */
    public static function options(): array
    {
        return array_map(fn (self $reason): array => $reason->toOption(), self::cases());
    }
}
