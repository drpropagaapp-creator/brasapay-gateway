<?php

namespace App\Listeners;

use App\Events\OrderRefunded;
use App\Services\Vakinha\VakinhaDonationService;
use Illuminate\Support\Facades\DB;

class SyncVakinhaTotalsOnOrderRefunded
{
    public function handle(OrderRefunded $event): void
    {
        try {
            DB::transaction(function () use ($event) {
                VakinhaDonationService::reversePaidDonation($event->order->fresh() ?? $event->order);
            });
        } catch (\Throwable $e) {
            report($e);
        }
    }
}
