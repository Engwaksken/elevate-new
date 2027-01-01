<?php

namespace App\Console\Commands;

use App\Models\StaffRefundReceipt;
use App\Services\Finance\ReceiptReader;
use Illuminate\Console\Command;
use Throwable;

/** Reads receipts no queue worker has picked up, so reading works on hosting that only runs the scheduler. */
class ReadRefundReceipts extends Command
{
    protected $signature = 'refunds:read-receipts {--limit=5}';

    protected $description = 'Read submitted refund receipts that are still waiting';

    public function handle(ReceiptReader $reader): int
    {
        if (! $reader->available()) {
            return self::SUCCESS;
        }
        $done = 0;
        $waiting = StaffRefundReceipt::where('status', 'pending')->whereNull('read_at')->where('attempts', '<', ReceiptReader::MAX_ATTEMPTS)
            ->where('updated_at', '<', now()->subMinutes(2))->whereHas('refund', fn ($q) => $q->where('status', 'submitted'))
            ->orderBy('id')->limit((int) $this->option('limit'))->pluck('id');
        foreach ($waiting as $id) {
            try {
                $done += $reader->read($id) ? 1 : 0;
            } catch (Throwable) {
                // Logged by the AI service and tried again next time.
            }
        }
        $this->info("Read {$done} receipt(s).");

        return self::SUCCESS;
    }
}
