<?php

namespace App\Jobs;

use App\Facades\Remote;
use App\Models\Contributor;
use App\Models\Repository;
use App\Remote\Drivers\GithubDriver;
use DateTime;
use Github\Exception\RuntimeException as GithubRuntimeException;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Queue\Middleware\RateLimited;
use Illuminate\Support\Facades\Log;

class FetchContributorsPage implements ShouldQueue
{
    use \Illuminate\Foundation\Queue\Queueable;

    /**
     * Stop after this many unhandled exceptions; rate-limit releases do not count.
     *
     * @var int
     */
    public $maxExceptions = 3;

    /**
     * @param array<int, int> $accumulated [contributor_id => contributions]
     */
    public function __construct(
        public Repository $repository,
        public int $page,
        public array $accumulated = [],
    ) {
    }

    /**
     * Keep retrying for 24 hours so rate-limit releases never exhaust the job.
     */
    public function retryUntil(): DateTime
    {
        return now()->addHours(24);
    }

    /**
     * Seconds to wait before retrying after an exception.
     *
     * @return array<int, int>
     */
    public function backoff(): array
    {
        return [60, 300, 900];
    }

    /**
     * @return array<object>
     */
    public function middleware(): array
    {
        return [new RateLimited('github_contributors')];
    }

    public function handle(): void
    {
        $driver = Remote::for($this->repository);

        if (! $driver instanceof GithubDriver) {
            return;
        }

        try {
            $contributors = $driver->getContributorsPage($this->page);
        } catch (GithubRuntimeException $exception) {
            if ($exception->getCode() !== 404) {
                throw $exception;
            }

            Log::warning('FetchContributorsPage: repository not found on GitHub, skipping contributors sync', [
                'repository_id' => $this->repository->id,
                'url' => (string) $this->repository->url,
                'page' => $this->page,
            ]);

            return;
        }

        if ($contributors === []) {
            FinalizeContributorsSync::dispatch($this->repository, $this->accumulated)->onQueue($this->queue);

            return;
        }

        $accumulated = $this->accumulated;

        foreach ($contributors as $data) {
            $updateData = [
                'username' => $data->username,
                'profile_url' => $data->profile_url,
                'avatar_url' => $data->avatar_url,
            ];

            if ($data->full_name !== null) {
                $updateData['full_name'] = $data->full_name;
            }

            $contributor = Contributor::updateOrCreate(
                ['remote_id' => $data->remote_id, 'api' => 'github'],
                $updateData,
            );

            $accumulated[$contributor->id] = $data->contributions;
        }

        self::dispatch($this->repository, $this->page + 1, $accumulated)->onQueue($this->queue);
    }
}
