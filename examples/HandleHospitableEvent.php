<?php

namespace App\Jobs;

use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Queue\Queueable;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\Log;

class HandleHospitableEvent implements ShouldQueue
{
    use Queueable;

    public function __construct(public array $event) {}

    public function handle(): void
    {
        $data = $this->event['data'];

        match ($this->event['action']) {
            'reservation.changed' => $this->reservationChanged($data, $this->event['triggers'] ?? []),
            'review.created' => $this->reviewCreated($data),
            default => null, // events you don't use, and ones Hospitable adds later
        };
    }

    private function reservationChanged(array $stay, array $triggers): void
    {
        $home = $stay['properties'][0]['name'] ?? 'Unknown property';

        // "Broken AC" reaches you before the bad review does.
        if (in_array('guest_issue_detected', $triggers) && ! empty($stay['issue_alert'])) {
            $this->tell("🚨 {$home}: {$stay['issue_alert']}");
        }

        // The guest added a dog to a no-pets booking.
        $petsAllowed = $stay['properties'][0]['house_rules']['pets_allowed'] ?? null;
        $pets = $stay['guests']['pet_count'] ?? 0;

        if (in_array('guests_changed', $triggers) && $pets > 0 && $petsAllowed === false) {
            $this->tell("🐕 {$home}: {$pets} pet(s) on the booking, but pets aren't allowed");
        }

        // The date and the time have separate triggers. The cleaner cares about both.
        if (array_intersect(['dates_changed', 'checkout_changed'], $triggers) && ! empty($stay['check_out'])) {
            $checkout = Carbon::parse($stay['check_out'])->format('D M j, g:i A');
            $this->tell("🧹 {$home}: checkout is now {$checkout}");
        }
    }

    private function reviewCreated(array $review): void
    {
        // A 5-star review can still have a 3 for cleanliness, and only the host sees it.
        foreach ($review['private']['detailed_ratings'] ?? [] as $detail) {
            if ($detail['type'] === 'cleanliness' && $detail['rating'] < 5) {
                $comment = $detail['comment'] ?? 'no comment';
                $this->tell("🧽 {$review['property']['name']}: {$detail['rating']}/5 for cleanliness ({$comment})");
            }
        }
    }

    private function tell(string $message): void
    {
        Log::channel('slack')->critical($message);
    }
}
