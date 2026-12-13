<?php

use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Http;

test('feature tests use the dedicated postgresql database', function () {
    expect(DB::connection()->getDriverName())->toBe('pgsql')
        ->and(DB::connection()->getDatabaseName())->toBe('pixelsmith_testing');
});

test('outbound http requests without an explicit fake are blocked', function () {
    Http::get('http://127.0.0.1:9/v1/pricing');
})->throws(RuntimeException::class, 'Attempted request');
