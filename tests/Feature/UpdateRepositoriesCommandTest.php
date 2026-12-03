<?php

namespace Tests\Feature;

use App\Actions\RemoteUpdateRepository;
use App\Jobs\StackableUpdateRepositoryData;
use App\Mail\RepositoriesUpdated;
use App\Models\Repository;
use App\Models\Update;
use Illuminate\Bus\Batch;
use Illuminate\Bus\PendingBatch;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Bus;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Mail;
use Mockery;
use Mockery\MockInterface;
use RuntimeException;
use Tests\TestCase;

class UpdateRepositoriesCommandTest extends TestCase
{
    use RefreshDatabase;

    public function test_it_dispatches_a_batch_with_one_job_per_enabled_repository(): void
    {
        Bus::fake();

        Repository::factory()->count(2)->enabled()->create();
        Repository::factory()->enabled(false)->create();

        $this->artisan('repo:update')->assertSuccessful();

        $update = Update::sole();
        $this->assertSame(2, $update->total);
        $this->assertNotNull($update->started_at);
        $this->assertNull($update->finished_at);

        Bus::assertBatched(function (PendingBatch $batch) use ($update): bool {
            return $batch->name === 'Update Repositories Data'
                && $batch->allowsFailures()
                && $batch->jobs->count() === 2
                && $batch->jobs->every(
                    fn ($job): bool => $job instanceof StackableUpdateRepositoryData && $job->updateId === $update->id
                );
        });
    }

    public function test_it_finalizes_the_update_log_when_all_repositories_succeed(): void
    {
        Mail::fake();
        Cache::forget('last_updated_at');

        Repository::factory()->count(2)->enabled()->create();

        $this->mock(RemoteUpdateRepository::class, function (MockInterface $mock): void {
            $mock->shouldReceive('execute')->twice();
        });

        $this->artisan('repo:update')->assertSuccessful();

        $update = Update::sole();
        $this->assertSame(2, $update->success);
        $this->assertNotNull($update->finished_at);
        $this->assertNotNull(Cache::get('last_updated_at'));
        Mail::assertNothingQueued();
    }

    public function test_it_does_not_dispatch_a_batch_when_a_single_repository_is_given(): void
    {
        Bus::fake();

        $repository = Repository::factory()->enabled()->create();

        $this->mock(RemoteUpdateRepository::class, function (MockInterface $mock): void {
            $mock->shouldReceive('execute')->once();
        });

        $this->artisan('repo:update', ['repository' => $repository->id])->assertSuccessful();

        Bus::assertNothingBatched();
        $this->assertSame(0, Update::count());
    }

    public function test_it_fails_when_the_given_repository_does_not_exist(): void
    {
        $this->artisan('repo:update', ['repository' => 999999])->assertFailed();
    }

    public function test_failed_job_records_the_error_on_the_update_log(): void
    {
        $repository = Repository::factory()->enabled()->create();
        $update = Update::create(['started_at' => now(), 'total' => 1]);

        (new StackableUpdateRepositoryData($repository, $update->id))
            ->failed(new RuntimeException('API rate limit exceeded'));

        $update->refresh();
        $this->assertSame(1, $update->error);
        $this->assertSame([[
            'repository_id' => $repository->id,
            'url' => (string) $repository->url,
            'error' => 'API rate limit exceeded',
        ]], $update->errors);
    }

    public function test_job_handles_a_missing_update_log(): void
    {
        $repository = Repository::factory()->enabled()->create();

        $this->mock(RemoteUpdateRepository::class, function (MockInterface $mock): void {
            $mock->shouldReceive('execute')->once();
        });

        (new StackableUpdateRepositoryData($repository, 999999))->handle(app(RemoteUpdateRepository::class));
        (new StackableUpdateRepositoryData($repository, 999999))->failed(new RuntimeException('boom'));

        $this->assertSame(0, Update::count());
    }

    public function test_partial_failure_sends_the_report_to_valid_support_emails_only(): void
    {
        Bus::fake();
        Mail::fake();
        Cache::forget('last_updated_at');
        config(['glittr.support_emails' => ['support@example.com', 'not-an-email']]);

        Repository::factory()->count(2)->enabled()->create();

        $this->artisan('repo:update')->assertSuccessful();

        $update = Update::sole();
        $update->forceFill(['success' => 1, 'error' => 1])->save();

        $pendingBatch = null;
        Bus::assertBatched(function (PendingBatch $batch) use (&$pendingBatch): bool {
            $pendingBatch = $batch;

            return true;
        });

        foreach ($pendingBatch->finallyCallbacks() as $callback) {
            $callback->getClosure()(Mockery::mock(Batch::class));
        }

        $this->assertNotNull($update->refresh()->finished_at);
        $this->assertNull(Cache::get('last_updated_at'));
        Mail::assertQueued(RepositoriesUpdated::class, 1);
        Mail::assertQueued(RepositoriesUpdated::class, fn (RepositoriesUpdated $mail): bool => $mail->hasTo('support@example.com'));
    }
}
