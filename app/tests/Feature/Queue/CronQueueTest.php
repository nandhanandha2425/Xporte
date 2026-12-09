<?php

use App\Jobs\SendQuotationReceipt;
use App\Models\Quotation;
use App\Models\User;
use App\Notifications\QuotationReceived;
use App\Notifications\QuotationReminder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Notification;

/*
 * The cron-driven queue (docs/hostinger-deployment.md §8).
 *
 * Shared hosting has no resident worker, so the queue is drained by `queue:work --stop-when-empty` from a Cron Job.
 * These tests cover what that assumption depends on: a job dispatched during a request is actually picked up and run
 * by that command, a notification pinned to the database connection is delivered the same way, and a failing job
 * lands in failed_jobs rather than disappearing.
 *
 * The suite runs with QUEUE_CONNECTION=sync so ordinary tests execute jobs inline. Each test here switches to the
 * database connection when polling for jobs. Artisan runs inside Pest, so the worker's memory check would also
 * count memory used by tests that ran before it. The worker's time limit still applies.
 */

uses(RefreshDatabase::class);

beforeEach(function (): void {
    config(['queue.default' => 'database']);
});

it('runs a dispatched job when the queue is drained from cron', function () {
    Notification::fake();

    $customer = User::factory()->create();
    $quotation = Quotation::factory()->for($customer, 'customer')->create(['code' => 'QT-9001']);

    SendQuotationReceipt::dispatch($quotation->id, false);

    // Nothing runs until something drains the table.
    expect(DB::table('jobs')->count())->toBe(1);

    $exitCode = Artisan::call('queue:work', [
        '--stop-when-empty' => true, '--max-time' => 50, '--sleep' => 0, '--memory' => 0, '--tries' => 3,
    ]);

    expect($exitCode)->toBe(0)
        ->and(DB::table('jobs')->count())->toBe(0);
    Notification::assertSentTo($customer, QuotationReceived::class);
});

it('delivers a notification pinned to the database connection on the cron drain', function () {
    config(['queue.default' => 'sync']);
    $staff = User::factory()->create();

    $staff->notify(new QuotationReminder('A quotation needs your attention.', 'There is a new vendor response.', '/admin/quotations'));

    expect(DB::table('jobs')->count())->toBe(2);

    $exitCode = Artisan::call('queue:work', [
        'connection' => 'database', '--stop-when-empty' => true, '--max-time' => 50, '--sleep' => 0, '--memory' => 0, '--tries' => 3,
    ]);

    expect($exitCode)->toBe(0)
        ->and(DB::table('jobs')->count())->toBe(0)
        ->and(DB::table('notifications')->where('notifiable_id', $staff->id)->count())->toBe(1);
});

it('records a failing job in failed_jobs instead of losing it', function () {
    dispatch(function (): void {
        throw new RuntimeException('deliberate failure');
    });

    $exitCode = Artisan::call('queue:work', [
        '--stop-when-empty' => true, '--max-time' => 50, '--sleep' => 0, '--memory' => 0, '--tries' => 1,
    ]);

    expect($exitCode)->toBe(0)
        ->and(DB::table('failed_jobs')->count())->toBe(1)
        ->and(DB::table('jobs')->count())->toBe(0);
});
