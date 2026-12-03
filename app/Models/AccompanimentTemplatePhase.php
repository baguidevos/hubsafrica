<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class AccompanimentTemplatePhase extends Model
{
    use HasFactory;

    protected $fillable = [
        'accompaniment_template_id',
        'position',
        'name',
        'duration_weeks',
        'description',
        'objectives',
        'passing_criteria',
    ];

    protected function casts(): array
    {
        return [
            'position' => 'integer',
            'duration_weeks' => 'integer',
        ];
    }

    public function template(): BelongsTo
    {
        return $this->belongsTo(AccompanimentTemplate::class, 'accompaniment_template_id');
    }
}
