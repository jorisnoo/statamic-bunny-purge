<?php

namespace Noo\StatamicBunnyPurge\Jobs\Concerns;

use Illuminate\Queue\Jobs\SyncJob;
use Noo\StatamicBunnyPurge\CdnPurgeService;
use Noo\StatamicBunnyPurge\Exceptions\PurgeFailedException;
use Noo\StatamicBunnyPurge\Exceptions\RateLimitedException;
use Noo\StatamicBunnyPurge\Jobs\PurgeUrlsJob;
use Noo\StatamicBunnyPurge\Jobs\RetryPurgeJob;

/**
 * Each run sends one logical batch. After a partial native batch, a new
 * job starts at the failed URL instead of replaying completed requests.
 */
trait SendsPurgeRequests
{
    /**
     * Initial dispatch has no deadline. Laravel reads the retry job's
     * property first when queueing, but calls this method on queue:retry
     * to clear the expired deadline for a fresh attempt.
     */
    public function retryUntil(): ?int
    {
        return null;
    }

    /**
     * @param  array<int, string>  $urls
     */
    protected function purge(CdnPurgeService $cdnPurgeService, array $urls): void
    {
        // Inline queues cannot release a job; pace independent requests in
        // process and continue after a failure.
        if ($this->job === null || $this->job instanceof SyncJob) {
            $cdnPurgeService->purgeUrls($urls);

            return;
        }

        $deadline = $this->job->retryUntil();
        $firstAttemptDeadline = now()->addHour()->getTimestamp();
        $batches = $cdnPurgeService->batches($urls);
        $batch = array_shift($batches);

        if ($batch === null) {
            return;
        }

        try {
            // Leave time for one more 30s HTTP call in a default 60s worker.
            if ($tail = $cdnPurgeService->sendBatchUntil($batch, now()->addSeconds(15))) {
                array_unshift($batches, $tail);
            }
        } catch (PurgeFailedException $e) {
            // A gateway rejects the whole batch; Bunny only rejects one URL.
            // The batch was deduplicated, so the first failed URL identifies
            // exactly where the successful prefix ends.
            $offset = array_search($e->urls[0], $batch, true);
            if ($offset === false) {
                throw $e;
            }

            if ($e->retryable) {
                // Releasing the original job would reuse its undated payload.
                // Once a deadline is queued, Laravel can handle further retries.
                if ($deadline === null || $offset > 0) {
                    array_unshift($batches, array_slice($batch, $offset));
                    $delay = match (true) {
                        $e instanceof RateLimitedException => $e->retryAfter,
                        $offset > 0 => CdnPurgeService::pacingSeconds($batch),
                        default => CdnPurgeService::EXACT_PACING_SECONDS,
                    };

                    RetryPurgeJob::dispatch(array_merge(...$batches), $deadline ?? $firstAttemptDeadline)
                        ->onConnection($this->connection)
                        ->onQueue($this->queue)
                        ->delay($delay);

                    return;
                }

                if ($e instanceof RateLimitedException) {
                    $this->release($e->retryAfter);

                    return;
                }

                throw $e;
            }

            // Retrying a rejected request would not help: purge the rest
            // and fail this job so it shows up in failed_jobs.
            if ($tail = array_slice($batch, $offset + count($e->urls))) {
                array_unshift($batches, $tail);
            }
            $this->dispatchRemaining($batch, $batches);
            $this->fail($e);

            return;
        }

        $this->dispatchRemaining($batch, $batches);
    }

    /**
     * @param  list<string>  $sent
     * @param  list<list<string>>  $remaining
     */
    private function dispatchRemaining(array $sent, array $remaining): void
    {
        if ($remaining === []) {
            return;
        }

        $next = $remaining[0];
        $sameBucket = CdnPurgeService::pacingSeconds($sent) === CdnPurgeService::pacingSeconds($next);

        PurgeUrlsJob::dispatch(array_merge(...$remaining))
            ->onConnection($this->connection)
            ->onQueue($this->queue)
            ->delay($sameBucket ? CdnPurgeService::pacingSeconds($sent) : 0);
    }
}
