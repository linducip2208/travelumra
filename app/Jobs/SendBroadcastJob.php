<?php

namespace App\Jobs;

use App\Models\Broadcast;
use App\Services\NotificationService;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Queue\Queueable;
use Illuminate\Support\Facades\Log;

class SendBroadcastJob implements ShouldQueue
{
    use Queueable;

    public function __construct(public int $broadcastId) {}

    public function handle(NotificationService $notificationService): void
    {
        $broadcast = Broadcast::find($this->broadcastId);
        if (! $broadcast) {
            return;
        }

        try {
            $notificationService->send($broadcast);
        } catch (\Throwable $e) {
            $broadcast->update(['status' => 'failed']);
            Log::error('SendBroadcastJob failed: ' . $e->getMessage(), ['broadcast_id' => $broadcast->id]);
        }
    }
}
