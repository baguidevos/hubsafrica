<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class AccompanimentTemplateCriterion extends Model
{
    use HasFactory;

    protected $table = 'accompaniment_template_criteria';

    protected $fillable = [
        'accompaniment_template_id',
        'position',
        'name',
        'description',
        'weight',
        'max_score',
    ];

    protected function casts(): array
    {
        return [
            'position' => 'integer',
            'weight' => 'integer',
            'max_score' => 'integer',
        ];
    }

    public function template(): BelongsTo
    {
        return $this->belongsTo(AccompanimentTemplate::class, 'accompaniment_template_id');
    }
}
