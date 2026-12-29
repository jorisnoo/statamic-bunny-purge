<?php

use Illuminate\Http\Client\Request;
use Illuminate\Queue\DeferredQueue;
use Illuminate\Support\Defer\DeferredCallbackCollection;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Queue;
use Illuminate\Support\Sleep;
use Noo\StatamicBunnyPurge\CdnPurgeService;
use Noo\StatamicBunnyPurge\Exceptions\PurgeFailedException;
use Noo\StatamicBunnyPurge\Jobs\PurgeAllJob;
use Noo\StatamicBunnyPurge\Jobs\PurgeUrlJob;
use Noo\StatamicBunnyPurge\Jobs\PurgeUrlsJob;

it('sends one gateway batch per run and queues the rest after the bucket refills', function () {
    config(['statamic.bunny-purge.api_url' => 'https://gateway.example.com/purge']);
    Http::fake(['*' => Http::response('', 200)]);
    Queue::fake();

    $urls = exactUrls(120);
    (new PurgeUrlsJob($urls))->withFakeQueueInteractions()->handle(new CdnPurgeService);

    Http::assertSentCount(1);
    Http::assertSent(fn (Request $request) => $request['urls'] === array_slice($urls, 0, 50));

    Queue::assertPushed(PurgeUrlsJob::class, fn (PurgeUrlsJob $job) => $job->urls === array_slice($urls, 50)
        && $job->delay === CdnPurgeService::EXACT_PACING_SECONDS);
});

it('does not wait before switching to the other bucket', function () {
    Http::fake(['*' => Http::response('', 200)]);
    Queue::fake();

    (new PurgeUrlsJob(['https://example.com/opera', 'https://example.de/*']))
        ->withFakeQueueInteractions()
        ->handle(new CdnPurgeService);

    Http::assertSent(fn (Request $request) => nativeTarget($request) === 'https://example.de/*');
    Queue::assertPushed(PurgeUrlsJob::class, fn (PurgeUrlsJob $job) => $job->urls === ['https://example.com/opera'] && $job->delay === 0);
});

it('purges everything in single-type gateway batches of at most 50 urls', function () {
    config(['statamic.bunny-purge.api_url' => 'https://gateway.example.com/purge']);
    config()->set('queue.default', 'sync');
    Http::fake(['*' => Http::response('', 200)]);

    $wildcards = array_map(fn (int $i) => "https://example.com/section-{$i}/*", range(1, 20));
    PurgeUrlsJob::dispatch([...$wildcards, ...exactUrls(120)]);

    $sent = Http::recorded()->map(fn (array $pair) => $pair[0]['urls']);

    expect($sent->map(fn (array $urls) => count($urls))->all())->toBe([15, 5, 50, 50, 20]);
    expect($sent->flatten()->sort()->values()->all())->toBe(collect([...$wildcards, ...exactUrls(120)])->sort()->values()->all());
    Sleep::assertSequence([Sleep::sleep(30), Sleep::sleep(10), Sleep::sleep(10)]);
});

it('releases a rate-limited job for the floored wait instead of dropping it', function () {
    Http::fake(['*' => Http::response(['type' => 'prefix', 'retry_after_seconds' => 2], 429, ['Retry-After' => '2'])]);
    Queue::fake();

    $job = (new PurgeUrlsJob(['https://example.com/*', 'https://example.com/fr/*']))->withFakeQueueInteractions();
    $job->handle(new CdnPurgeService);

    $job->assertReleased(CdnPurgeService::WILDCARD_PACING_SECONDS);
    $job->assertNotFailed();
    Queue::assertNothingPushed();
});

it('releases a rate-limited single-url job', function () {
    Http::fake(['*' => Http::response('', 429, ['Retry-After' => '45'])]);

    $job = (new PurgeUrlJob('https://example.com/opera'))->withFakeQueueInteractions();
    $job->handle(new CdnPurgeService);

    $job->assertReleased(45);
});

it('throws on a server error so the queue retries the purge', function () {
    Http::fake(['*' => Http::response('down', 503)]);

    $job = (new PurgeUrlJob('https://example.com/opera'))->withFakeQueueInteractions();

    expect(fn () => $job->handle(new CdnPurgeService))->toThrow(PurgeFailedException::class);
});

it('fails a rejected purge so it reaches failed_jobs, and still purges the rest', function () {
    config(['statamic.bunny-purge.api_url' => 'https://gateway.example.com/purge']);
    Http::fake(['*' => Http::response('bad request', 400)]);
    Queue::fake();

    $urls = exactUrls(60);
    $job = (new PurgeUrlsJob($urls))->withFakeQueueInteractions();
    $job->handle(new CdnPurgeService);

    $job->assertFailed();
    Queue::assertPushed(PurgeUrlsJob::class, fn (PurgeUrlsJob $next) => $next->urls === array_slice($urls, 50));
});

it('logs instead of throwing when it cannot be retried', function () {
    Http::fake(['*' => Http::response('down', 503)]);

    // Without a queue job (dispatchSync or the sync driver) there is nothing to
    // release, and throwing would fail the request that saved the content.
    (new PurgeUrlJob('https://example.com/opera'))->handle(new CdnPurgeService);

    Http::assertSentCount(1);
});

it('keeps retrying for an hour regardless of the worker tries', function () {
    $this->freezeTime();

    foreach ([new PurgeUrlJob('https://example.com/opera'), new PurgeUrlsJob(['https://example.com/opera']), new PurgeAllJob] as $job) {
        expect($job->retryUntil()->getTimestamp())->toBe(now()->addHour()->getTimestamp())
            ->and($job->backoff())->not->toBeEmpty();
    }
});

it('purges every site with one wildcard per host', function () {
    config()->set('queue.default', 'sync');
    Http::fake(['*' => Http::response('', 200)]);
    fakeSites(['english' => 'https://example.com/', 'french' => 'https://example.com/fr/']);

    PurgeAllJob::dispatch();

    expect(Http::recorded()->map(fn (array $pair) => nativeTarget($pair[0]))->all())->toBe([
        'https://example.com/*',
    ]);
});

it('still attempts the next site on sync after a purge fails', function (int $status) {
    config(['queue.default' => 'sync']);
    Http::fakeSequence()->push('', $status)->push('', 200);
    fakeSites(['english' => 'https://example.com/', 'german' => 'https://example.de/']);

    PurgeAllJob::dispatch();

    expect(Http::recorded()->map(fn ($pair) => nativeTarget($pair[0]))->all())->toBe([
        'https://example.com/*',
        'https://example.de/*',
    ]);
})->with([429, 503, 400]);

it('keeps the entire pending URL set on a worker retry', function () {
    Queue::fake();
    config(['statamic.bunny-purge.api_url' => 'https://gateway.example.com/purge']);
    Http::fakeSequence()->push('', 429)->push('', 200);
    $urls = exactUrls(55);
    $job = (new PurgeUrlsJob($urls))->withFakeQueueInteractions();
    $job->handle(new CdnPurgeService);
    $job->assertReleased();
    Queue::assertNothingPushed();

    (new PurgeUrlsJob($job->urls))->withFakeQueueInteractions()->handle(new CdnPurgeService);
    Queue::assertPushed(PurgeUrlsJob::class, fn ($next) => $next->urls === array_slice($urls, 50));
});

it('attempts later batches on the in-process deferred queue too', function () {
    if (! class_exists(DeferredQueue::class)) {
        $this->markTestSkipped('This Laravel version does not ship the deferred queue.');
    }

    config(['statamic.bunny-purge.api_url' => 'https://gateway.example.com/purge']);
    config(['queue.default' => 'deferred', 'queue.connections.deferred.driver' => 'deferred']);
    Http::fakeSequence()->push('', 503)->push('', 200);
    $urls = exactUrls(51);
    PurgeUrlsJob::dispatch($urls);
    Http::assertNothingSent();
    app(DeferredCallbackCollection::class)->invoke();
    expect(Http::recorded()->map(fn ($pair) => $pair[0]['urls'])->all())->toBe(array_chunk($urls, 50));
});

it('queues only unfinished native URLs after a partial batch', function (int $status, bool $retry, int $delay) {
    Queue::fake();
    Http::fakeSequence()->push('')->push('', $status, ['Retry-After' => '45']);
    $urls = exactUrls(4);
    $job = (new PurgeUrlsJob($urls))->onQueue('cdn')->withFakeQueueInteractions();
    $job->handle(new CdnPurgeService);
    expect(Http::recorded()->map(fn ($pair) => nativeTarget($pair[0]))->all())->toBe(array_slice($urls, 0, 2));
    Queue::assertPushed(PurgeUrlsJob::class, fn ($next) => $next->urls === array_slice($urls, $retry ? 1 : 2)
        && $next->delay === $delay && $next->queue === 'cdn');
    $retry ? $job->assertNotFailed() : $job->assertFailed();
})->with([[429, true, 45], [503, true, 10], [400, false, 10]]);

it('checkpoints a slow native batch before the default worker timeout', function () {
    $this->freezeTime();
    Queue::fake();
    Http::fake(function () {
        $this->travel(16)->seconds();

        return Http::response();
    });
    $urls = exactUrls(3);
    (new PurgeUrlsJob($urls))->withFakeQueueInteractions()->handle(new CdnPurgeService);
    Http::assertSentCount(1);
    Queue::assertPushed(PurgeUrlsJob::class, fn ($job) => $job->urls === array_slice($urls, 1));
});

it('purges slashless homepages as well as prefixes for subfolder-only sites', function () {
    config(['queue.default' => 'sync']);
    Http::fake();
    fakeSites([
        'german' => 'https://example.com/de/',
        'french' => 'https://example.com/fr',
        'nested' => 'https://example.com/de/at/',
    ]);

    PurgeAllJob::dispatch();

    expect(Http::recorded()->map(fn ($pair) => nativeTarget($pair[0]))->all())->toBe([
        'https://example.com/de/*', 'https://example.com/fr/*',
        'https://example.com/de', 'https://example.com/fr',
    ]);
});
