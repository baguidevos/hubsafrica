<?php

namespace App\Models;

use Filament\Facades\Filament;
use Filament\Models\Contracts\FilamentUser;
use Filament\Models\Contracts\HasAvatar;
use Filament\Models\Contracts\HasTenants;
use Filament\Panel;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsToMany;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\Relations\HasOne;
use Illuminate\Foundation\Auth\User as Authenticatable;
use Illuminate\Notifications\Notifiable;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;
use Spatie\Permission\Traits\HasRoles;

class User extends Authenticatable implements FilamentUser, HasAvatar, HasTenants
{
    use HasFactory, HasRoles, Notifiable;

    protected $fillable = [
        'name',
        'email',
        'password',
        'phone',
        'avatar_url',
        'status',
    ];

    protected $hidden = [
        'password',
        'remember_token',
    ];

    protected function casts(): array
    {
        return [
            'email_verified_at' => 'datetime',
            'password' => 'hashed',
        ];
    }

    public function saes(): BelongsToMany
    {
        return $this->belongsToMany(Sae::class, 'sae_users')
            ->withPivot(['role', 'status'])
            ->withTimestamps();
    }

    public function ownedSae(): HasOne
    {
        return $this->hasOne(Sae::class, 'owner_id');
    }

    /**
     * Règle stricte : Un utilisateur ne peut créer qu'une seule structure SAE,
     * et les Coachs / Entrepreneurs ne peuvent pas créer de structure SAE.
     */
    public function canCreateTenants(): bool
    {
        if ($this->ownedSae()->exists()) {
            return false;
        }

        if ($this->isCoach() || $this->isEntrepreneur()) {
            return false;
        }

        if ($this->saes()->wherePivotIn('role', ['COACH', 'ENTREPRENEUR'])->exists()) {
            return false;
        }

        return true;
    }

    public function isSaeManager(): bool
    {
        return $this->ownedSae()->exists()
            || $this->saes()
                ->wherePivot('role', 'RESPONSABLE')
                ->wherePivotIn('status', ['ACTIVE', 'ACTIF'])
                ->exists();
    }

    public function isActiveAccount(): bool
    {
        $status = $this->getAttribute('status');

        if (! is_string($status) || $status === '') {
            return true;
        }

        return in_array(strtoupper($status), ['ACTIVE', 'ACTIF'], true);
    }

    /**
     * Vérifie si l'utilisateur est Propriétaire ou Responsable actif de la structure SAE ciblée.
     */
    public function isSaeManagerFor(?Model $tenant): bool
    {
        if (! $tenant instanceof Sae || ! $this->isActiveAccount()) {
            return false;
        }

        if ($tenant->owner_id !== null && (int) $tenant->owner_id === (int) $this->id) {
            return true;
        }

        return $this->saes()
            ->where('saes.id', $tenant->id)
            ->wherePivot('role', 'RESPONSABLE')
            ->wherePivotIn('status', ['ACTIVE', 'ACTIF'])
            ->exists();
    }

    /**
     * Détermine si l'utilisateur dispose des droits de gouvernance SAE sur le tenant courant.
     */
    public function canManageSae(?Model $tenant): bool
    {
        if ($this->isSuperAdmin()) {
            return true;
        }

        return $this->isSaeManagerFor($tenant);
    }

    public function coachProfile(): HasOne
    {
        return $this->hasOne(Coach::class, 'user_id');
    }

    /**
     * @return HasMany<Coach, $this>
     */
    public function coachProfiles(): HasMany
    {
        return $this->hasMany(Coach::class, 'user_id');
    }

    /**
     * Vérifie strictement qu'un coach est actif (compte + rattachement + profil coach)
     * ET explicitement autorisé à accéder au panel SAE de cette structure précise.
     */
    public function isAuthorizedSaePanelCoachFor(?Model $tenant): bool
    {
        if (! $tenant instanceof Sae || ! $this->isActiveAccount()) {
            return false;
        }

        $hasActiveCoachMembership = $this->saes()
            ->where('saes.id', $tenant->id)
            ->wherePivot('role', 'COACH')
            ->wherePivotIn('status', ['ACTIVE', 'ACTIF'])
            ->exists();

        if (! $hasActiveCoachMembership) {
            return false;
        }

        return Coach::withoutGlobalScopes()
            ->where('sae_id', $tenant->id)
            ->where('user_id', $this->id)
            ->authorizedForSaePanel()
            ->exists();
    }

    /**
     * Retourne uniquement les SAE sur lesquelles ce coach est actif et explicitement autorisé sur le panel SAE.
     *
     * @return Collection<int, Sae>
     */
    public function authorizedSaePanelCoachSaes(): Collection
    {
        if (! $this->isActiveAccount()) {
            return collect();
        }

        $activeCoachSaeIds = $this->saes()
            ->wherePivot('role', 'COACH')
            ->wherePivotIn('status', ['ACTIVE', 'ACTIF'])
            ->pluck('saes.id');

        if ($activeCoachSaeIds->isEmpty()) {
            return collect();
        }

        $authorizedSaeIds = Coach::withoutGlobalScopes()
            ->where('user_id', $this->id)
            ->whereIn('sae_id', $activeCoachSaeIds)
            ->authorizedForSaePanel()
            ->pluck('sae_id')
            ->unique();

        if ($authorizedSaeIds->isEmpty()) {
            return collect();
        }

        return Sae::query()->whereIn('id', $authorizedSaeIds)->get();
    }

    public function hasAuthorizedSaePanelCoachAccess(): bool
    {
        return $this->authorizedSaePanelCoachSaes()->isNotEmpty();
    }

    /**
     * Détermine si l'utilisateur peut accéder au panel /sae pour une structure donnée.
     */
    public function canAccessSaePanelFor(?Model $tenant): bool
    {
        if (! $tenant instanceof Sae) {
            return false;
        }

        if ($this->isSuperAdmin()) {
            return true;
        }

        return $this->isSaeManagerFor($tenant)
            || $this->isAuthorizedSaePanelCoachFor($tenant);
    }

    /**
     * Détermine si l'utilisateur peut accéder au panel /coach pour une structure donnée.
     */
    public function canAccessCoachPanelFor(?Model $tenant): bool
    {
        if (! $tenant instanceof Sae) {
            return false;
        }

        if ($this->isSuperAdmin()) {
            return true;
        }

        if (! $this->isActiveAccount()) {
            return false;
        }

        return $this->saes()
            ->where('saes.id', $tenant->id)
            ->wherePivot('role', 'COACH')
            ->wherePivotIn('status', ['ACTIVE', 'ACTIF'])
            ->exists();
    }

    public function entrepreneurProfile(): HasOne
    {
        return $this->hasOne(Entrepreneur::class, 'user_id');
    }

    public function entrepreneur(): HasOne
    {
        return $this->entrepreneurProfile();
    }

    public function isSuperAdmin(): bool
    {
        $initialAdmin = env('INITIAL_ADMIN_EMAIL', 'admin@hubsafrica.org');

        if ($this->email === 'admin@hubsafrica.org' || ($initialAdmin && $this->email === $initialAdmin)) {
            return true;
        }

        return DB::table('model_has_roles')
            ->join('roles', 'roles.id', '=', 'model_has_roles.role_id')
            ->where('model_has_roles.model_id', $this->id)
            ->where('model_has_roles.model_type', static::class)
            ->where('roles.name', 'super_admin')
            ->exists();
    }

    public function isCoach(): bool
    {
        return $this->coachProfile()->exists() || $this->hasRole('coach');
    }

    public function isEntrepreneur(): bool
    {
        return $this->entrepreneurProfile()->exists() || $this->hasRole('entrepreneur');
    }

    public function canAccessPanel(Panel $panel): bool
    {
        $panelId = $panel->getId();

        // 1. Super Admin a accès à tous les panels
        if ($this->isSuperAdmin()) {
            return true;
        }

        // 2. Panel Hubs-HQ (Admin Central) : Réservé aux Super Admins Hubs Africa
        if ($panelId === 'hubs-hq' || $panelId === 'admin') {
            return $this->isSuperAdmin();
        }

        // 3. Panel SAE : Responsables / Propriétaires de SAE, Coachs actifs explicitement autorisés, ou nouveau compte SAE en cours d'enregistrement
        if ($panelId === 'sae') {
            return $this->isSaeManager()
                || $this->hasAuthorizedSaePanelCoachAccess()
                || $this->canCreateTenants();
        }

        // 4. Panel Coach : Réservé aux coachs / mentors
        if ($panelId === 'coach') {
            return $this->coachProfile()->exists()
                || $this->saes()->wherePivot('role', 'COACH')->exists();
        }

        // 5. Panel Entrepreneur : Réservé aux porteurs de projets disposant d'un profil actif
        if ($panelId === 'entrepreneur') {
            return $this->entrepreneurProfile()->exists();
        }

        return true;
    }

    public function getTenants(Panel $panel): Collection
    {
        if ($this->isSuperAdmin()) {
            return Sae::all();
        }

        $panelId = $panel->getId();

        if ($panelId === 'sae') {
            $tenants = collect();
            if ($this->ownedSae) {
                $tenants->push($this->ownedSae);
            }

            return $tenants
                ->merge($this->saes()->wherePivot('role', 'RESPONSABLE')->wherePivotIn('status', ['ACTIVE', 'ACTIF'])->get())
                ->merge($this->authorizedSaePanelCoachSaes())
                ->unique('id')
                ->values();
        }

        if ($panelId === 'coach') {
            return $this->saes()
                ->wherePivot('role', 'COACH')
                ->get()
                ->unique('id');
        }

        if ($panelId === 'entrepreneur') {
            return $this->saes()
                ->wherePivot('role', 'ENTREPRENEUR')
                ->get()
                ->unique('id');
        }

        $tenants = collect();
        if ($this->ownedSae) {
            $tenants->push($this->ownedSae);
        }

        return $tenants->merge($this->saes)->unique('id');
    }

    public function canAccessTenant(Model $tenant): bool
    {
        if ($this->isSuperAdmin()) {
            return true;
        }

        $currentPanelId = Filament::getCurrentPanel()?->getId();

        if ($currentPanelId === 'sae') {
            return $this->canAccessSaePanelFor($tenant);
        }

        if ($currentPanelId === 'coach') {
            return $this->saes()
                ->where('saes.id', $tenant->id)
                ->wherePivot('role', 'COACH')
                ->exists();
        }

        if ($currentPanelId === 'entrepreneur') {
            return $this->entrepreneurProfile()->exists()
                && $this->saes()
                    ->where('saes.id', $tenant->id)
                    ->wherePivot('role', 'ENTREPRENEUR')
                    ->exists();
        }

        if ($this->ownedSae && $this->ownedSae->id === $tenant->id) {
            return true;
        }

        return $this->saes()->where('saes.id', $tenant->id)->exists();
    }

    public function getFilamentAvatarUrl(): ?string
    {
        return $this->avatar_url;
    }

    /**
     * Retourne le portail principal et la route de déconnexion pour la barre de navigation publique.
     *
     * @return array{url: string, label: string, logout_url: string}
     */
    public function resolvePrimaryPortal(): array
    {
        if ($this->isSuperAdmin()) {
            return [
                'url' => '/hubs-hq',
                'label' => 'Hubs-HQ',
                'logout_url' => route('filament.hubs-hq.auth.logout'),
            ];
        }

        if ($this->isSaeManager()) {
            return [
                'url' => '/sae',
                'label' => 'Mon espace SAE',
                'logout_url' => route('filament.sae.auth.logout'),
            ];
        }

        if ($this->isCoach()) {
            return [
                'url' => '/coach',
                'label' => 'Mon espace Coach',
                'logout_url' => route('filament.coach.auth.logout'),
            ];
        }

        if ($this->entrepreneurProfile()->exists()) {
            return [
                'url' => '/portal',
                'label' => 'Mon espace',
                'logout_url' => route('filament.entrepreneur.auth.logout'),
            ];
        }

        return [
            'url' => route('public.rejoindre'),
            'label' => 'Mon espace',
            'logout_url' => route('filament.entrepreneur.auth.logout'),
        ];
    }
}
