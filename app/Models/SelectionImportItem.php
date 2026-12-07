<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class SelectionImportItem extends Model
{
    use HasFactory;

    public const OUTCOME_ADMITTED = 'ADMITTED';

    public const OUTCOME_REJECTED = 'REJECTED';

    public const MATCHED_BY_EMAIL = 'email';

    public const MATCHED_BY_ID = 'id';

    public const MATCHED_BY_REMAINING = 'remaining';

    protected $fillable = [
        'batch_id',
        'application_id',
        'outcome',
        'previous_status',
        'matched_by',
        'imported_score',
        'imported_comment',
        'email_notified_at',
    ];

    /**
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'imported_score' => 'integer',
            'email_notified_at' => 'datetime',
        ];
    }

    public function batch(): BelongsTo
    {
        return $this->belongsTo(SelectionImportBatch::class, 'batch_id');
    }

    public function application(): BelongsTo
    {
        return $this->belongsTo(Application::class, 'application_id');
    }
}
