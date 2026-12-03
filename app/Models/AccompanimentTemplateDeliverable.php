<?php

namespace App\Models;

use App\Enums\DeliverableResponsibleRole;
use App\Enums\DeliverableTarget;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class AccompanimentTemplateDeliverable extends Model
{
    use HasFactory;

    protected $fillable = [
        'accompaniment_template_id',
        'phase_position',
        'target_type',
        'responsible_role',
        'sequence_order',
        'name',
        'description',
        'instructions',
        'is_required',
        'max_score',
        'passing_score',
        'max_attempts',
    ];

    protected function casts(): array
    {
        return [
            'phase_position' => 'integer',
            'target_type' => DeliverableTarget::class,
            'responsible_role' => DeliverableResponsibleRole::class,
            'sequence_order' => 'integer',
            'is_required' => 'boolean',
            'max_score' => 'integer',
            'passing_score' => 'integer',
            'max_attempts' => 'integer',
        ];
    }

    public function template(): BelongsTo
    {
        return $this->belongsTo(AccompanimentTemplate::class, 'accompaniment_template_id');
    }
}
