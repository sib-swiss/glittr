<?php

namespace App\Console\Commands;

use App\Actions\AttachAuthor;
use App\Actions\RemoteUpdateRepository;
use App\Jobs\StackableUpdateRepositoryData;
use App\Mail\RepositoriesUpdated;
use App\Models\Repository;
use App\Models\Update;
use Illuminate\Bus\Batch;
use Illuminate\Console\Command;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\Bus;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Mail;

class UpdateRepositoriesCommand extends Command
{
    /**
     * The name and signature of the console command.
     *
     * @var string
     */
    protected $signature = 'repo:update {repository?}';

    /**
     * The console command description.
     *
     * @var string
     */
    protected $description = 'Update repositories with remote data';

    /**
     * Execute the console command.
     *
     * @return int
     */
    public function handle(RemoteUpdateRepository $remoteUpdateRepository, AttachAuthor $attachAuthorAction)
    {
        if ($this->hasArgument('repository') && $this->argument('repository')) {
            $this->comment('Start updating repository.');
            $this->newLine();

            $repository = Repository::find($this->argument('repository'));
            if ($repository) {
                $this->comment("Updating repository {$repository->url}");
                $remoteUpdateRepository->execute($repository);
            } else {
                $this->error("Repository not found {$this->argument('repository')}");

                return 1;
            }

            $this->newLine();
            $this->comment('Finished updating repository.');
        } else {
            $this->comment('Start updating all repositories.');
            $this->newLine();

            $repositories = Repository::enabled();
            $update = Update::create([
                'started_at' => Carbon::now(),
                'total' => $repositories->count(),
            ]);
            $updateId = $update->id;

            $jobs = [];
            $repositories->chunk(500, function ($repositories) use (&$jobs, $updateId) {
                foreach ($repositories as $repository) {
                    $this->comment("Adding repository to the stack {$repository->url}");
                    $jobs[] = new StackableUpdateRepositoryData($repository, $updateId);
                }
            });

            Bus::batch($jobs)
                ->name('Update Repositories Data')
                ->allowFailures()
                ->finally(function (Batch $batch) use ($updateId) {
                    $update = Update::find($updateId);
                    if (! $update) {
                        return;
                    }

                    $update->finished_at = Carbon::now();
                    $update->save();

                    // If success percentage > 90 add date to cache for footer render
                    if ($update->percentSuccess() > 90) {
                        Cache::forever('last_updated_at', $update->finished_at);
                    }

                    // Send report if not all repositories were updated.
                    if ($update->percentSuccess() < 100) {
                        foreach (config('glittr.support_emails', []) as $recipient) {
                            if (filter_var($recipient, FILTER_VALIDATE_EMAIL)) {
                                Mail::to($recipient)->queue(new RepositoriesUpdated($update));
                            }
                        }
                    }
                })
                ->dispatch();

            $this->newLine();
            $this->comment('Finished stacking repositories for update.');
        }

        return 0;
    }
}
