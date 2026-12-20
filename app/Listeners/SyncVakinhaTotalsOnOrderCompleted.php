<?php

namespace App\Listeners;

use App\Events\OrderCompleted;
use App\Services\Vakinha\VakinhaDonationService;
use Illuminate\Support\Facades\DB;

class SyncVakinhaTotalsOnOrderCompleted
{
    public function handle(OrderCompleted $event): void
    {
        try {
            DB::transaction(function () use ($event) {
                VakinhaDonationService::applyPaidDonation($event->order->fresh() ?? $event->order);
            });
        } catch (\Throwable $e) {
            report($e);
        }
    }
}
