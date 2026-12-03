<?php

namespace App\Models;

use App\Enums\CoachStatus;
use App\Models\Concerns\BelongsToTenant;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

class Coach extends Model
{
    use BelongsToTenant, HasFactory;

    /**
     * @var array<int, string>
     */
    public const ACTIVE_STATUS_VALUES = [
        CoachStatus::ACTIF->value,
        CoachStatus::ACTIVE->value,
    ];

    protected $fillable = [
        'sae_id',
        'user_id',
        'name',
        'email',
        'phone',
        'specialties',
        'availability',
        'max_capacity',
        'is_external',
        'can_access_sae_panel',
        'status',
    ];

    protected function casts(): array
    {
        return [
            'status' => CoachStatus::class,
            'specialties' => 'array',
            'is_external' => 'boolean',
            'can_access_sae_panel' => 'boolean',
            'max_capacity' => 'integer',
        ];
    }

    /**
     * Filtre strictement les profils coach actifs ET explicitement autorisés à accéder au panel SAE.
     *
     * @param  Builder<Coach>  $query
     * @return Builder<Coach>
     */
    public function scopeAuthorizedForSaePanel(Builder $query): Builder
    {
        return $query
            ->whereIn('status', self::ACTIVE_STATUS_VALUES)
            ->where('can_access_sae_panel', true);
    }

    public function isActive(): bool
    {
        $status = $this->getAttribute('status');

        if ($status instanceof CoachStatus) {
            return $status->isActive();
        }

        return is_string($status) && in_array(strtoupper($status), self::ACTIVE_STATUS_VALUES, true);
    }

    /**
     * Décision pure : vérifie d'abord que le coach est actif, puis qu'il est explicitement autorisé sur le panel SAE.
     */
    public function isAuthorizedForSaePanel(): bool
    {
        if (! $this->isActive()) {
            return false;
        }

        return (bool) $this->can_access_sae_panel;
    }

    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class, 'user_id');
    }

    public function assignments(): HasMany
    {
        return $this->hasMany(CoachAssignment::class, 'coach_id');
    }

    public function sessions(): HasMany
    {
        return $this->hasMany(CoachingSession::class, 'coach_id');
    }

    public function activeAssignmentsCount(): int
    {
        return $this->assignments()->where('status', 'ACTIF')->count();
    }

    public function hasCapacity(): bool
    {
        return $this->activeAssignmentsCount() < $this->max_capacity;
    }
}
