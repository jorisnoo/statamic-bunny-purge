<?php

use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Schema;
use Noo\StatamicBunnyPurge\Jobs\PurgeAllJob;
use Noo\StatamicBunnyPurge\Jobs\PurgeUrlJob;
use Noo\StatamicBunnyPurge\Jobs\PurgeUrlsJob;

beforeEach(function () {
    $this->freezeTime();
    config([
        'queue.default' => 'database',
        'queue.connections.database.connection' => 'testing',
        'queue.failed.driver' => 'database-uuids',
        'queue.failed.database' => 'testing',
    ]);
    Schema::create('jobs', function (Blueprint $table) {
        $table->id();
        $table->string('queue');
        $table->text('payload');
        $table->integer('attempts');
        $table->integer('reserved_at')->nullable();
        $table->integer('available_at');
        $table->integer('created_at');
    });
    Schema::create('failed_jobs', function (Blueprint $table) {
        $table->id();
        $table->string('uuid')->unique();
        $table->string('connection');
        $table->string('queue');
        $table->text('payload');
        $table->text('exception');
        $table->timestamp('failed_at');
    });
});

function workPurge(): void
{
    test()->artisan('queue:work database --once --queue=cdn --tries=1 --sleep=0')->assertSuccessful();
}

it('sends waiting page, asset and site purges on the first attempt', function (int $minutes) {
    fakeSites(['default' => 'https://example.com/']);
    Http::fake();
    PurgeUrlsJob::dispatch(['https://example.com/page'])->onQueue('cdn');
    PurgeUrlJob::dispatch('https://example.com/file.jpg')->onQueue('cdn');
    PurgeAllJob::dispatch()->onQueue('cdn');

    $this->travel($minutes)->minutes();
    workPurge();
    workPurge();
    workPurge();

    expect(Http::recorded()->map(fn ($pair) => nativeTarget($pair[0]))->all())->toBe([
        'https://example.com/page', 'https://example.com/file.jpg', 'https://example.com/*',
    ])->and(DB::table('failed_jobs')->count())->toBe(0);
})->with([59, 61]);

it('limits retries to an hour from first processing and allows manual recovery', function () {
    Http::fakeSequence()->push('', 429, ['Retry-After' => '45'])->push('', 503)->push('', 429)->push('');
    PurgeUrlJob::dispatch('https://example.com/page')->onQueue('cdn');
    $this->travel(61)->minutes();
    workPurge();
    $this->travel(44)->seconds();
    workPurge();
    Http::assertSentCount(1);
    $this->travel(1)->second();
    workPurge();
    Http::assertSentCount(2);
    $this->travel(29)->seconds();
    workPurge();
    Http::assertSentCount(2);
    $this->travel(58)->minutes();
    workPurge();
    Http::assertSentCount(3);
    $this->travel(2)->minutes();
    workPurge();
    Http::assertSentCount(3);
    expect(DB::table('failed_jobs')->count())->toBe(1);

    $this->artisan('queue:retry all')->assertSuccessful();
    workPurge();
    Http::assertSentCount(4);
    expect(DB::table('failed_jobs')->count())->toBe(0);
});

it('keeps the original deadline when a retry makes partial progress', function () {
    Http::fakeSequence()->push('', 503)->push('')->push('', 503);
    PurgeUrlsJob::dispatch(exactUrls(2))->onQueue('cdn');
    workPurge();
    $this->travel(59)->minutes();
    workPurge();
    $this->travel(2)->minutes();
    workPurge();

    expect(Http::recorded()->map(fn ($pair) => nativeTarget($pair[0]))->all())
        ->toBe([...exactUrls(1), ...exactUrls(2)])
        ->and(DB::table('failed_jobs')->count())->toBe(1);
});

it('allows a fresh edit while the same URLs await a retry', function () {
    Http::fakeSequence()->push('', 503)->push('')->push('');
    PurgeUrlsJob::dispatch(exactUrls(1))->onQueue('cdn');
    workPurge();
    PurgeUrlsJob::dispatch(exactUrls(1))->onQueue('cdn');
    workPurge();
    Http::assertSentCount(2);
    $this->travel(10)->seconds();
    workPurge();
    Http::assertSentCount(3);
    expect(DB::table('jobs')->count())->toBe(0);
});

it('queues subfolder homepages immediately after the prefixes on a full purge', function () {
    fakeSites(['de' => 'https://example.com/de/', 'fr' => 'https://example.com/fr/']);
    Http::fake();
    PurgeAllJob::dispatch()->onQueue('cdn');
    workPurge();
    Http::assertSentCount(2);
    workPurge();

    expect(Http::recorded()->map(fn ($pair) => nativeTarget($pair[0]))->all())->toBe([
        'https://example.com/de/*', 'https://example.com/fr/*',
        'https://example.com/de', 'https://example.com/fr',
    ]);
});
