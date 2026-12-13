<?php

namespace App\Jobs;

use App\Models\Delivery;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Queue\Queueable;

// Previously queued payloads may still reference this class.
class SendProposal implements ShouldQueue
{
    use Queueable;

    public function __construct(public int $deliveryId) {}

    public function handle(): void
    {
        Delivery::whereKey($this->deliveryId)->where('status', 'queued')->update([
            'status' => 'cancelled',
            'error' => 'Alter Versandauftrag. Die E-Mail kann über die Dokumentdetails direkt gesendet werden.',
        ]);
    }
}
