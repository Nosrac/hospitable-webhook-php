<?php

declare(strict_types=1);

namespace Nosrac\HospitableWebhook\Tests;

use App\Jobs\HandleHospitableEvent;
use Illuminate\Support\Facades\Log;
use Orchestra\Testbench\TestCase;

require_once __DIR__ . '/../examples/HandleHospitableEvent.php';

final class ExampleJobTest extends TestCase
{
    private const HOME = ['name' => 'Beach House', 'house_rules' => ['pets_allowed' => false]];

    public function test_a_guest_issue_is_reported(): void
    {
        $this->assertSame(['🚨 Beach House: Broken AC'], $this->messagesFor('reservation.changed', [
            'properties' => [self::HOME], 'issue_alert' => 'Broken AC',
        ], ['guest_issue_detected']));
    }

    public function test_a_surprise_dog_is_reported(): void
    {
        $this->assertSame(["🐕 Beach House: 1 pet(s) on the booking, but pets aren't allowed"], $this->messagesFor('reservation.changed', [
            'properties' => [self::HOME], 'guests' => ['pet_count' => 1],
        ], ['guests_changed']));
    }

    public function test_a_dog_is_fine_where_pets_are_allowed(): void
    {
        $this->assertSame([], $this->messagesFor('reservation.changed', [
            'properties' => [['name' => 'Cabin', 'house_rules' => ['pets_allowed' => true]]], 'guests' => ['pet_count' => 1],
        ], ['guests_changed']));
    }

    public function test_a_moved_checkout_is_reported_once_in_local_time(): void
    {
        $this->assertSame(['🧹 Beach House: checkout is now Sat Jan 5, 11:00 AM'], $this->messagesFor('reservation.changed', [
            'properties' => [self::HOME], 'check_out' => '2019-01-05T11:00:00-05:00',
        ], ['dates_changed', 'checkout_changed']));
    }

    public function test_a_low_cleanliness_score_is_reported(): void
    {
        $this->assertSame(['🧽 Beach House: 3/5 for cleanliness (Hair in the shower)'], $this->messagesFor('review.created', [
            'property' => ['name' => 'Beach House'],
            'public' => ['rating' => 5],
            'private' => ['detailed_ratings' => [
                ['type' => 'location', 'rating' => 4, 'comment' => 'Far from town'],
                ['type' => 'cleanliness', 'rating' => 3, 'comment' => 'Hair in the shower'],
            ]],
        ]));
    }

    public function test_other_events_and_partial_payloads_are_ignored(): void
    {
        $this->assertSame([], $this->messagesFor('something.new', []));
        $this->assertSame([], $this->messagesFor('reservation.changed', ['check_in' => '2019-01-03T16:30:00-05:00'], ['checkin_changed']));
    }

    /** @return list<string> the messages sent */
    private function messagesFor(string $action, array $data, array $triggers = []): array
    {
        $sent = [];
        Log::shouldReceive('channel')->with('slack')->andReturnSelf();
        Log::shouldReceive('critical')->andReturnUsing(function (string $m) use (&$sent) { $sent[] = $m; });

        (new HandleHospitableEvent(compact('action', 'triggers', 'data')))->handle();

        return $sent;
    }
}
