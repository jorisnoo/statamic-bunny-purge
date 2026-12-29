<?php

namespace Noo\StatamicBunnyPurge\Jobs;

use Illuminate\Bus\Queueable;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Bus\Dispatchable;
use Illuminate\Queue\InteractsWithQueue;
use Illuminate\Queue\SerializesModels;
use Noo\StatamicBunnyPurge\CdnPurgeService;
use Noo\StatamicBunnyPurge\Jobs\Concerns\SendsPurgeRequests;

/**
 * A delayed retry must not hold the uniqueness lock for a new edit.
 */
class RetryPurgeJob implements ShouldQueue
{
    use Dispatchable, InteractsWithQueue, Queueable, SendsPurgeRequests, SerializesModels;

    /** @param list<string> $urls */
    public function __construct(
        public readonly array $urls,
        public readonly int $retryUntil,
    ) {}

    /** The first delay was applied when this retry was queued. */
    public array $backoff = [30, 60, 120, 300];

    public function handle(CdnPurgeService $cdnPurgeService): void
    {
        $this->purge($cdnPurgeService, $this->urls);
    }
}
