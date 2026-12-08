<?php

namespace Tests\Feature\Contributors;

use App\Jobs\FetchContributorOrcid;
use App\Jobs\FetchContributorsPage;
use App\Jobs\FinalizeContributorsSync;
use App\Models\Contributor;
use App\Models\Repository;
use App\Remote\Drivers\GithubDriver;
use App\Remote\RemoteManager;
use Github\Exception\RuntimeException as GithubRuntimeException;
use GrahamCampbell\GitHub\GitHubManager;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Queue;
use Mockery;
use PHPUnit\Framework\Attributes\Test;
use Tests\TestCase;

class ContributorJobsFailureTest extends TestCase
{
    use RefreshDatabase;

    private function makeGithubRepository(): Repository
    {
        return Repository::factory()->createQuietly([
            'name' => 'test/repo',
            'api' => 'github',
            'url' => 'https://github.com/test/repo',
            'enabled' => true,
        ]);
    }

    private function bindDriverThrowing(Repository $repository, \Throwable $exception): void
    {
        $httpClient = Mockery::mock();
        $httpClient->shouldReceive('get')->andThrow($exception);

        $client = Mockery::mock(GitHubManager::class);
        $client->shouldReceive('connection')->with('main')->andReturn($client);
        $client->shouldReceive('getHttpClient')->andReturn($httpClient);

        $driver = new GithubDriver($client, ['connection' => 'main']);
        $driver->setRepository($repository);

        $this->mock(RemoteManager::class)
            ->shouldReceive('for')->with($repository)->andReturn($driver);
    }

    #[Test]
    public function a_missing_github_repository_stops_the_sync_with_a_single_warning(): void
    {
        Queue::fake();
        Log::spy();

        $repository = $this->makeGithubRepository();
        $contributor = Contributor::factory()->create();
        $repository->contributors()->attach($contributor, ['contributions' => 5]);

        $this->bindDriverThrowing($repository, new GithubRuntimeException('Not Found', 404));

        (new FetchContributorsPage($repository, 1))->handle();

        Log::shouldHaveReceived('warning')
            ->once()
            ->withArgs(fn (string $message, array $context): bool => str_contains($message, 'not found on GitHub')
                && $context['repository_id'] === $repository->id
                && $context['url'] === 'https://github.com/test/repo'
                && $context['page'] === 1);
        Log::shouldNotHaveReceived('error');

        Queue::assertNotPushed(FetchContributorsPage::class);
        Queue::assertNotPushed(FinalizeContributorsSync::class);
        $this->assertSame(1, $repository->contributors()->count());
    }

    #[Test]
    public function other_github_errors_are_rethrown_so_the_job_can_retry(): void
    {
        Queue::fake();

        $repository = $this->makeGithubRepository();
        $this->bindDriverThrowing($repository, new GithubRuntimeException('Server Error', 500));

        $this->expectException(GithubRuntimeException::class);

        (new FetchContributorsPage($repository, 1))->handle();
    }

    #[Test]
    public function contributor_jobs_stop_after_three_exceptions_with_backoff(): void
    {
        $repository = $this->makeGithubRepository();
        $contributor = Contributor::factory()->create();

        foreach ([new FetchContributorsPage($repository, 1), new FetchContributorOrcid($contributor)] as $job) {
            $this->assertSame(3, $job->maxExceptions, $job::class);
            $this->assertNotEmpty($job->backoff(), $job::class);
        }
    }

    #[Test]
    public function the_default_log_stack_rotates_daily(): void
    {
        $this->assertSame(['daily'], config('logging.channels.stack.channels'));
        $this->assertSame(14, config('logging.channels.daily.days'));
    }
}
