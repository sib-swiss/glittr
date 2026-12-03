<?php

namespace App\Jobs;

use App\Models\Repository;
use Illuminate\Contracts\Queue\ShouldQueue;

class SyncRepositoryContributors implements ShouldQueue
{
    use \Illuminate\Foundation\Queue\Queueable;

    public int $tries = 3;

    public function __construct(public Repository $repository)
    {
    }

    public function handle(): void
    {
        $this->repository->refresh();

        FetchContributorsPage::dispatch($this->repository, 1)->onQueue($this->queue);
    }
}
