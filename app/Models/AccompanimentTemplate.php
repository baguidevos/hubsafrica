<?php

namespace App\Models;

use App\Models\Concerns\BelongsToTenant;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Support\Str;

class AccompanimentTemplate extends Model
{
    use BelongsToTenant, HasFactory;

    protected $fillable = [
        'sae_id',
        'level_id',
        'created_by_id',
        'name',
        'slug',
        'subtitle',
        'description',
        'badge',
        'duration_weeks',
        'is_active',
        'is_public',
    ];

    protected function casts(): array
    {
        return [
            'duration_weeks' => 'integer',
            'is_active' => 'boolean',
            'is_public' => 'boolean',
        ];
    }

    protected static function booted(): void
    {
        static::creating(function (self $template): void {
            if (blank($template->slug)) {
                $baseSlug = Str::slug($template->name) ?: 'modele-accompagnement';
                $slug = $baseSlug;
                $counter = 2;

                while (static::withoutGlobalScopes()
                    ->where('sae_id', $template->sae_id)
                    ->where('slug', $slug)
                    ->exists()) {
                    $slug = "{$baseSlug}-{$counter}";
                    $counter++;
                }

                $template->slug = $slug;
            }

            if (blank($template->created_by_id) && auth()->check()) {
                $template->created_by_id = auth()->id();
            }
        });
    }

    public function level(): BelongsTo
    {
        return $this->belongsTo(Level::class, 'level_id');
    }

    public function createdBy(): BelongsTo
    {
        return $this->belongsTo(User::class, 'created_by_id');
    }

    public function phases(): HasMany
    {
        return $this->hasMany(AccompanimentTemplatePhase::class, 'accompaniment_template_id')
            ->orderBy('position');
    }

    public function deliverables(): HasMany
    {
        return $this->hasMany(AccompanimentTemplateDeliverable::class, 'accompaniment_template_id')
            ->orderBy('phase_position')
            ->orderBy('sequence_order');
    }

    public function criteria(): HasMany
    {
        return $this->hasMany(AccompanimentTemplateCriterion::class, 'accompaniment_template_id')
            ->orderBy('position');
    }

    public function isOwnedBy(?Sae $sae): bool
    {
        if (! $sae) {
            return false;
        }

        return (int) $this->sae_id === (int) $sae->id;
    }

    public function getTemplateKeyAttribute(): string
    {
        return "custom:{$this->id}";
    }

    /**
     * Retourne les modèles actifs utilisables par une SAE :
     * ses propres modèles + les modèles publics partagés par d'autres SAE.
     */
    public function scopeAvailableForSae(Builder $query, ?Sae $sae, ?int $levelId = null): Builder
    {
        $query->withoutGlobalScopes()
            ->where('is_active', true)
            ->where(function (Builder $visibilityQuery) use ($sae): void {
                $visibilityQuery->where('is_public', true);

                if ($sae) {
                    $visibilityQuery->orWhere('sae_id', $sae->id);
                }
            });

        if ($levelId !== null) {
            $query->where(function (Builder $levelQuery) use ($levelId): void {
                $levelQuery->where('level_id', $levelId)
                    ->orWhereNull('level_id');
            });
        }

        return $query;
    }
}
