<?php

namespace App\Models;

use App\Enums\CohortStatus;
use App\Enums\ProgramPhaseStatus;
use App\Models\Concerns\BelongsToTenant;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\BelongsToMany;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Support\Str;

class Cohort extends Model
{
    use BelongsToTenant, HasFactory;

    protected $fillable = [
        'sae_id',
        'program_id',
        'application_form_id',
        'name',
        'slug',
        'number',
        'capacity',
        'start_date',
        'end_date',
        'objectives',
        'status',
    ];

    protected static function booted(): void
    {
        static::creating(function (self $cohort): void {
            if (blank($cohort->slug)) {
                $baseSlug = Str::slug($cohort->name) ?: 'cohorte';
                $uniqueSuffix = Str::lower(Str::random(6));
                $cohort->slug = "{$baseSlug}-{$uniqueSuffix}";
            }
        });
    }

    protected function casts(): array
    {
        return [
            'status' => CohortStatus::class,
            'start_date' => 'date',
            'end_date' => 'date',
            'number' => 'integer',
            'capacity' => 'integer',
            'application_form_id' => 'integer',
        ];
    }

    public function getMaxParticipantsAttribute(): ?int
    {
        return $this->capacity;
    }

    public function getPublicJoinUrlAttribute(): string
    {
        return route('public.cohort.join', ['id' => $this->slug ?: $this->id]);
    }

    public function program(): BelongsTo
    {
        return $this->belongsTo(Program::class, 'program_id');
    }

    public function applicationForm(): BelongsTo
    {
        return $this->belongsTo(Form::class, 'application_form_id');
    }

    public function phases(): HasMany
    {
        return $this->hasMany(CohortPhase::class, 'cohort_id')->orderBy('position');
    }

    public function evaluators(): HasMany
    {
        return $this->hasMany(ApplicationEvaluator::class, 'cohort_id');
    }

    public function enrollments(): HasMany
    {
        return $this->hasMany(Enrollment::class, 'cohort_id');
    }

    public function projects(): BelongsToMany
    {
        return $this->belongsToMany(Project::class, 'enrollments', 'cohort_id', 'project_id')
            ->withPivot(['sae_id', 'entrepreneur_id', 'status', 'enrolled_at'])
            ->withTimestamps();
    }

    public function entrepreneurInvitations(): HasMany
    {
        return $this->hasMany(EntrepreneurInvitation::class, 'cohort_id');
    }

    public function applications(): HasMany
    {
        return $this->hasMany(Application::class, 'cohort_id');
    }

    public function coachingSessions(): HasMany
    {
        return $this->hasMany(CoachingSession::class, 'cohort_id');
    }

    /**
     * Synchronise et instancie les phases du programme pour cette cohorte.
     * Calcule automatiquement les dates prévisionnelles si start_date est renseignée.
     * Met à jour les jalons existants par position sans écraser leur statut d'avancement.
     */
    public function syncPhasesFromProgram(bool $replaceOrphans = false): void
    {
        if (! $this->program) {
            return;
        }

        $programPhases = $this->program->phases()->orderBy('position')->get();
        $currentDate = $this->start_date ? $this->start_date->copy() : null;
        $validPositions = [];

        foreach ($programPhases as $programPhase) {
            $startsOn = $currentDate ? $currentDate->copy() : null;
            $endsOn = null;

            if ($currentDate && $programPhase->duration_weeks) {
                $endsOn = $currentDate->copy()->addWeeks($programPhase->duration_weeks)->subDay();
                $currentDate = $endsOn->copy()->addDay();
            }

            $validPositions[] = $programPhase->position;

            $existingPhase = $this->phases()
                ->where('position', $programPhase->position)
                ->first();

            if ($existingPhase) {
                $existingPhase->update([
                    'program_phase_id' => $programPhase->id,
                    'name' => $programPhase->name,
                    'starts_on' => $startsOn,
                    'ends_on' => $endsOn,
                ]);

                continue;
            }

            $this->phases()->create([
                'sae_id' => $this->sae_id,
                'program_phase_id' => $programPhase->id,
                'name' => $programPhase->name,
                'position' => $programPhase->position,
                'starts_on' => $startsOn,
                'ends_on' => $endsOn,
                'status' => ProgramPhaseStatus::A_VENIR,
            ]);
        }

        if ($replaceOrphans) {
            $this->phases()
                ->when($validPositions !== [], fn ($query) => $query->whereNotIn('position', $validPositions))
                ->delete();
        }
    }
}
