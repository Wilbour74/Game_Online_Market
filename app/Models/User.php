<?php

namespace App\Models;

// use Illuminate\Contracts\Auth\MustVerifyEmail;
use App\Enums\SellerStatus;
use App\Enums\UserRole;
use Database\Factories\UserFactory;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Attributes\Hidden;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Foundation\Auth\User as Authenticatable;
use Illuminate\Notifications\Notifiable;

#[Fillable(['name', 'firstname', 'lastname', 'email', 'password'])]
#[Hidden(['password', 'remember_token'])]
class User extends Authenticatable
{
    /** @use HasFactory<UserFactory> */
    use HasFactory, Notifiable;

    public const ANONYMIZED_EMAIL_DOMAIN = 'anonymized.invalid';

    /**
     * Get the attributes that should be cast.
     *
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'email_verified_at' => 'datetime',
            'password' => 'hashed',
            'role' => UserRole::class,
            'seller_status' => SellerStatus::class,
            'seller_requested_at' => 'datetime',
            'suspended_at' => 'datetime',
            'anonymized_at' => 'datetime',
            'sale_emails_enabled' => 'boolean',
        ];
    }

    public function orders(): HasMany
    {
        return $this->hasMany(Order::class);
    }

    public function receivedRatings(): HasMany
    {
        return $this->hasMany(SellerRating::class, 'seller_id');
    }

    public function gameKeys(): HasMany
    {
        return $this->hasMany(GamesKeys::class);
    }

    public static function fullName(string $firstname, string $lastname): string
    {
        return trim($firstname.' '.$lastname);
    }

    public function hasRole(UserRole $role): bool
    {
        return $this->role->includes($role);
    }

    public function isAdmin(): bool
    {
        return $this->role === UserRole::ADMIN;
    }

    public function isSuspended(): bool
    {
        return $this->suspended_at !== null;
    }

    public function isAnonymized(): bool
    {
        return $this->anonymized_at !== null;
    }

    public function isBlocked(): bool
    {
        return $this->isSuspended() || $this->isAnonymized();
    }

    /**
     * Page d'accueil de l'espace personnel.
     */
    public function homeUrl(): string
    {
        return route($this->isAdmin() ? 'admin.dashboard' : 'profile.edit', absolute: false);
    }

    /**
     * Comptes non anonymisés.
     *
     * @param  Builder<User>  $query
     */
    public function scopeNotAnonymized(Builder $query): void
    {
        $query->whereNull('anonymized_at');
    }

    /**
     * Admins pouvant réellement administrer : ni suspendus, ni anonymisés.
     *
     * @param  Builder<User>  $query
     */
    public function scopeActiveAdmins(Builder $query): void
    {
        $query->where('role', UserRole::ADMIN)
            ->whereNull('suspended_at')
            ->whereNull('anonymized_at');
    }
}
