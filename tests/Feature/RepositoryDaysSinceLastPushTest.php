<?php

namespace Tests\Feature;

use App\Models\Repository;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Carbon;
use Tests\TestCase;

class RepositoryDaysSinceLastPushTest extends TestCase
{
    use RefreshDatabase;

    protected function tearDown(): void
    {
        Carbon::setTestNow();

        parent::tearDown();
    }

    public function test_it_returns_whole_days_as_an_integer(): void
    {
        Carbon::setTestNow('2026-12-03 18:00:00');

        $repository = Repository::factory()->create(['last_push' => '2026-11-21 06:00:00']);

        $this->assertSame(12, $repository->days_since_last_push);
    }

    public function test_it_returns_zero_for_a_push_earlier_today(): void
    {
        Carbon::setTestNow('2026-12-03 18:00:00');

        $repository = Repository::factory()->create(['last_push' => '2026-12-03 09:00:00']);

        $this->assertSame(0, $repository->days_since_last_push);
    }

    public function test_it_returns_null_without_a_last_push(): void
    {
        $repository = Repository::factory()->create(['last_push' => null]);

        $this->assertNull($repository->days_since_last_push);
    }

    public function test_api_exposes_an_integer_value(): void
    {
        Carbon::setTestNow('2026-12-03 18:00:00');

        Repository::factory()->enabled()->create(['last_push' => '2026-11-21 06:00:00']);

        $this->getJson('/api/repositories')
            ->assertOk()
            ->assertJsonPath('data.0.days_since_last_push', 12);
    }
}
