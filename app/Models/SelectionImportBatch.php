<?php

namespace App\Models;

use App\Models\Concerns\BelongsToTenant;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

class SelectionImportBatch extends Model
{
    use BelongsToTenant, HasFactory;

    public const STATUS_COMPLETED = 'COMPLETED';

    public const STATUS_PARTIAL = 'PARTIAL';

    protected $fillable = [
        'sae_id',
        'program_id',
        'cohort_id',
        'imported_by',
        'file_name',
        'status',
        'reject_remaining',
        'send_admission_emails',
        'rejection_reason',
        'matched_count',
        'rejected_count',
        'unmatched_count',
        'admission_emails_dispatched_at',
        'rejection_emails_dispatched_at',
        'unmatched_rows',
    ];

    /**
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'reject_remaining' => 'boolean',
            'send_admission_emails' => 'boolean',
            'matched_count' => 'integer',
            'rejected_count' => 'integer',
            'unmatched_count' => 'integer',
            'admission_emails_dispatched_at' => 'datetime',
            'rejection_emails_dispatched_at' => 'datetime',
            'unmatched_rows' => 'array',
        ];
    }

    public function program(): BelongsTo
    {
        return $this->belongsTo(Program::class, 'program_id');
    }

    public function cohort(): BelongsTo
    {
        return $this->belongsTo(Cohort::class, 'cohort_id');
    }

    public function importer(): BelongsTo
    {
        return $this->belongsTo(User::class, 'imported_by');
    }

    public function items(): HasMany
    {
        return $this->hasMany(SelectionImportItem::class, 'batch_id');
    }

    public function admittedItems(): HasMany
    {
        return $this->items()->where('outcome', SelectionImportItem::OUTCOME_ADMITTED);
    }

    public function rejectedItems(): HasMany
    {
        return $this->items()->where('outcome', SelectionImportItem::OUTCOME_REJECTED);
    }

    public function pendingAdmissionEmailItems(): HasMany
    {
        return $this->admittedItems()->whereNull('email_notified_at');
    }

    public function pendingRejectionEmailItems(): HasMany
    {
        return $this->rejectedItems()->whereNull('email_notified_at');
    }
}
