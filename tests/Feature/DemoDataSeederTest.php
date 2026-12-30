<?php

namespace Tests\Feature;

use App\Models\User;
use Database\Seeders\DemoDataSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class DemoDataSeederTest extends TestCase
{
    use RefreshDatabase;

    public function test_it_refuses_to_run_in_production(): void
    {
        $this->app['env'] = 'production';

        try {
            (new DemoDataSeeder)->run();
            $this->fail('Expected the seeder to refuse.');
        } catch (\RuntimeException $e) {
            $this->assertStringContainsString('production', $e->getMessage());
        }

        $this->assertSame(0, User::where('email', 'demo.teacher@example.com')->count());
    }

    public function test_it_still_runs_outside_production(): void
    {
        (new DemoDataSeeder)->run();

        $this->assertSame(1, User::where('email', 'demo.teacher@example.com')->count());
    }
}
