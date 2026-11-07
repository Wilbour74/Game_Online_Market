<?php

namespace App\Enums;

enum UserRole: string
{
    case USER = 'user';
    case SELLER = 'seller';
    case ADMIN = 'admin';

    /**
     * Les rôles sont cumulatifs : admin > seller > user.
     */
    public function includes(self $role): bool
    {
        return $this->rank() >= $role->rank();
    }

    private function rank(): int
    {
        return match ($this) {
            self::USER => 1,
            self::SELLER => 2,
            self::ADMIN => 3,
        };
    }
}
