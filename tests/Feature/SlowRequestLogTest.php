<?php

namespace Tests\Feature;

use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Route;
use Tests\TestCase;

class SlowRequestLogTest extends TestCase
{
    protected function setUp(): void
    {
        parent::setUp();
        Route::get('/_ops67-slow', function () {
            usleep(5000);

            return 'ok';
        });
    }

    public function test_slow_request_is_logged(): void
    {
        config(['app.slow_request_ms' => 0]);
        Log::spy();

        $this->get('/_ops67-slow')->assertOk();

        Log::shouldHaveReceived('warning')->once()->withArgs(
            fn ($m) => str_contains($m, 'GET') && str_contains($m, '/_ops67-slow')
                && str_contains($m, 'status=200') && str_contains($m, 'duration_ms=')
        );
    }

    public function test_fast_request_is_not_logged(): void
    {
        config(['app.slow_request_ms' => 600000]);
        Log::spy();

        $this->get('/_ops67-slow')->assertOk();

        Log::shouldNotHaveReceived('warning');
    }

    public function test_query_string_is_never_logged(): void
    {
        config(['app.slow_request_ms' => 0]);
        Log::spy();

        $this->get('/_ops67-slow?token=secret')->assertOk();

        Log::shouldHaveReceived('warning')->once()->withArgs(
            fn ($m) => ! str_contains($m, 'secret') && ! str_contains($m, 'token') && ! str_contains($m, '?')
        );
    }
}
