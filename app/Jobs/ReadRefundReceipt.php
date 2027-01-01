<?php

namespace App\Jobs;

use App\Services\Finance\ReceiptReader;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Queue\Queueable;

/** Reads one receipt. Running it twice is harmless: ReceiptReader claims the row first. */
class ReadRefundReceipt implements ShouldQueue
{
    use Queueable;

    public int $tries = 3;

    public int $timeout = 300;

    public function __construct(public int $receiptId) {}

    public function backoff(): array
    {
        return [60, 300];
    }

    public function handle(ReceiptReader $reader): void
    {
        $reader->read($this->receiptId);
    }
}
