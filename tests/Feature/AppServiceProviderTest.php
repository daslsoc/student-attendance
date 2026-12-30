<?php

namespace Tests\Feature;

use App\Providers\AppServiceProvider;
use Illuminate\Support\Facades\URL;
use Tests\TestCase;

class AppServiceProviderTest extends TestCase
{
    public function test_booting_without_an_app_key_throws_a_clear_error(): void
    {
        config(['app.key' => '']);

        $this->expectException(\RuntimeException::class);
        $this->expectExceptionMessage('APP_KEY');
        (new AppServiceProvider($this->app))->boot();
    }

    public function test_production_forces_https_links(): void
    {
        config(['app.url' => 'http://example.test']);
        $this->app['env'] = 'production';

        (new AppServiceProvider($this->app))->boot();

        $this->assertStringStartsWith('https://', URL::to('/login'));
    }
}
