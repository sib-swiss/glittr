<?php

namespace App\Jobs;

use App\Actions\RemoteUpdateRepository;
use App\Models\Repository;
use App\Models\Update;
use Illuminate\Bus\Batchable;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Queue\Queueable;
use Throwable;

class StackableUpdateRepositoryData implements ShouldQueue
{
    use Batchable;
    use Queueable;

    /**
     * The repository to udpate
     *
     * @var Repository
     */
    public $repository;

    /**
     * The update log id shared across the batch
     *
     * @var int
     */
    public $updateId;

    /**
     * Number of allowed tries
     *
     * @var int
     */
    public $tries = 3;

    /**
     * Calculate the number of seconds to wait before retrying the job.
     *
     * @return array
     */
    public function backoff()
    {
        return [10, 30, 60];
    }

    public function __construct(Repository $repository, int $updateId)
    {
        $this->repository = $repository;
        $this->updateId = $updateId;
    }

    public function handle(RemoteUpdateRepository $remoteUpdateRepository): void
    {
        $this->repository->refresh();

        $remoteUpdateRepository->execute($this->repository);

        $logger = $this->getUpdateLog();
        if ($logger instanceof Update) {
            $logger->increment('success');
        }
    }

    /**
     * Handle a job failure.
     *
     * @return void
     */
    public function failed(Throwable $exception)
    {
        $logger = $this->getUpdateLog();
        if ($logger instanceof Update) {
            $logger->increment('error');

            $errors = $logger->errors;
            $errors[] = [
                'repository_id' => $this->repository->id,
                'url' => (string) $this->repository->url,
                'error' => $exception->getMessage(),
            ];
            $logger->errors = $errors;
            $logger->save();
        }
    }

    protected function getUpdateLog(): ?Update
    {
        return Update::find($this->updateId);
    }
}
