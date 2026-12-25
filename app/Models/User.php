<?php

namespace App\Models;

use App\Enums\UserRole;
use Database\Factories\UserFactory;
use App\Support\Audit;
use App\Support\GardeAdministrateurs;
use App\Support\GardeConnexion;
use Filament\Auth\MultiFactor\App\Concerns\InteractsWithAppAuthentication;
use Filament\Auth\MultiFactor\App\Concerns\InteractsWithAppAuthenticationRecovery;
use Filament\Auth\MultiFactor\App\Contracts\HasAppAuthentication;
use Filament\Auth\MultiFactor\App\Contracts\HasAppAuthenticationRecovery;
use Filament\Models\Contracts\FilamentUser;
use Filament\Panel;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Attributes\Hidden;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Foundation\Auth\User as Authenticatable;
use Illuminate\Notifications\Notifiable;

#[Fillable(['name', 'email', 'password', 'tel', 'role', 'actif', 'alertes_actives', 'photo_path'])]
#[Hidden(['password', 'remember_token'])]
class User extends Authenticatable implements FilamentUser, HasAppAuthentication, HasAppAuthenticationRecovery
{
    /** @use HasFactory<UserFactory> */
    use HasFactory, InteractsWithAppAuthentication, InteractsWithAppAuthenticationRecovery, Notifiable;

    protected static function booted(): void
    {
        static::updated(fn (User $user) => self::prevenirAdministrateur($user));

        static::updating(function (User $user) {
            GardeAdministrateurs::verifier($user);

            if ($user->isDirty('role') || $user->isDirty('actif')) {
                Audit::noter('utilisateur.droits', 'Rôle ou état du compte modifié : '.$user->email, $user, [
                    'role_avant' => $user->getOriginal('role'),
                    'role_apres' => $user->role,
                    'actif_avant' => (bool) $user->getOriginal('actif'),
                    'actif_apres' => (bool) $user->actif,
                ]);
            }

            if ($user->isDirty('password')) {
                Audit::noter('utilisateur.mot_de_passe', 'Mot de passe modifié : '.$user->email, $user);
            }

            if ($user->isDirty('app_authentication_secret')) {
                $active = filled($user->app_authentication_secret);
                Audit::noter('securite.double_authentification', 'Double authentification '.($active ? 'activée' : 'retirée').' : '.$user->email, $user);
                // L'administrateur vient de prouver qu'il a l'application : cette session reste ouverte.
                if ($active && $user->is(auth()->user())) {
                    session()->put(GardeConnexion::SESSION_ADMIN, $user->getKey());
                }
            }
        });
    }

    /** Changement sensible sur un compte administrateur : son propriétaire est toujours prévenu. */
    private static function prevenirAdministrateur(User $user): void
    {
        $quoi = match (true) {
            $user->wasChanged('password') => 'Votre mot de passe a été changé',
            $user->wasChanged('app_authentication_secret') && blank($user->app_authentication_secret) => 'La double authentification a été retirée',
            default => null,
        };
        if ($quoi) {
            GardeConnexion::alerter($user, $quoi, [$quoi.' sur votre compte administrateur.', GardeConnexion::origine(), 'Si ce n’est pas vous, utilisez tout de suite « Mot de passe oublié ».']);
        }
    }

    public function reservations(): HasMany
    {
        return $this->hasMany(Reservation::class);
    }

    public function canAccessPanel(Panel $panel): bool
    {
        return $this->role === UserRole::Admin->value && $this->actif;
    }

    public function estAdmin(): bool
    {
        return $this->role === UserRole::Admin->value;
    }

    /** Appareils où le client a activé les notifications. */
    public function pushAbonnements(): \Illuminate\Database\Eloquent\Relations\HasMany
    {
        return $this->hasMany(PushAbonnement::class);
    }

    public function photoUrl(): ?string
    {
        return $this->photo_path ? \Illuminate\Support\Facades\Storage::disk('public')->url($this->photo_path) : null;
    }

    public function estConducteur(): bool
    {
        return $this->role === UserRole::Conducteur->value && $this->actif;
    }

    public function peutScanner(): bool
    {
        return in_array($this->role, [UserRole::Admin->value, UserRole::Controleur->value], true)
            && $this->actif;
    }

    protected function casts(): array
    {
        return [
            'email_verified_at' => 'datetime',
            'password' => 'hashed',
            'actif' => 'boolean',
            'alertes_actives' => 'boolean',
            'offres_refusees_at' => 'datetime',
        ];
    }
}
