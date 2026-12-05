<?php

namespace App\Enums;

/**
 * Launcher sur lequel une clé s'active. L'ordre des cas est celui de
 * l'affichage : listes de choix, filtres et launchers d'une carte.
 */
enum Launcher: string
{
    case STEAM = 'steam';
    case EPIC = 'epic';
    case GOG = 'gog';
    case EA = 'ea';
    case UBISOFT = 'ubisoft';

    public function label(): string
    {
        return match ($this) {
            self::STEAM => 'Steam',
            self::EPIC => 'Epic Games',
            self::GOG => 'GOG',
            self::EA => 'EA app',
            self::UBISOFT => 'Ubisoft Connect',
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
     * Choix proposés aux formulaires, dans l'ordre d'affichage.
     *
     * @return list<array{value: string, label: string}>
     */
    public static function options(): array
    {
        return array_map(fn (self $launcher): array => $launcher->toOption(), self::cases());
    }

    /**
     * Valeurs données, rangées dans l'ordre d'affichage et sans doublon.
     *
     * @param  iterable<self|string>  $launchers
     * @return list<self>
     */
    public static function sorted(iterable $launchers): array
    {
        $values = [];

        foreach ($launchers as $launcher) {
            $values[$launcher instanceof self ? $launcher->value : $launcher] = true;
        }

        return array_values(array_filter(self::cases(), fn (self $launcher): bool => isset($values[$launcher->value])));
    }
}
