<?php

namespace App\Jobs;

use App\Mail\ApplicationAdmittedMail;
use App\Models\SelectionImportBatch;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Queue\Queueable;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Mail;

class SendSelectionAdmissionEmailsJob implements ShouldQueue
{
    use Queueable;

    public int $tries = 3;

    /**
     * @var array<int, int>
     */
    public array $backoff = [10, 60, 180];

    public function __construct(
        public readonly int $batchId,
    ) {}

    public function handle(): void
    {
        $batch = SelectionImportBatch::withoutGlobalScopes()->find($this->batchId);

        if (! $batch) {
            return;
        }

        $pendingItems = $batch->pendingAdmissionEmailItems()
            ->with([
                'application' => static fn ($query) => $query
                    ->withoutGlobalScopes()
                    ->with(['entrepreneur', 'project', 'program.sae', 'cohort']),
            ])
            ->orderBy('id')
            ->get();

        foreach ($pendingItems as $item) {
            $application = $item->application;
            $recipientEmail = trim((string) ($application?->entrepreneur?->email ?? ''));

            if ($application === null || $recipientEmail === '' || ! filter_var($recipientEmail, FILTER_VALIDATE_EMAIL)) {
                Log::warning('Selection admission email skipped due to missing or invalid email address.', [
                    'batch_id' => $batch->id,
                    'item_id' => $item->id,
                    'application_id' => $item->application_id,
                ]);

                continue;
            }

            try {
                Mail::to($recipientEmail)->send(new ApplicationAdmittedMail($application));

                $item->update(['email_notified_at' => now()]);
            } catch (\Throwable $exception) {
                Log::error('Failed to send selection admission email for batch item.', [
                    'batch_id' => $batch->id,
                    'item_id' => $item->id,
                    'application_id' => $application->id,
                    'error' => $exception->getMessage(),
                ]);
            }
        }
    }
}
