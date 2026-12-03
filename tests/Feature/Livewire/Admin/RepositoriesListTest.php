<?php

namespace Tests\Feature\Livewire\Admin;

use App\Jobs\SyncRepositoryContributors;
use App\Jobs\UpdateRepositoryData;
use App\Livewire\Admin\RepositoriesList;
use App\Models\Repository;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Queue;
use Livewire\Livewire;
use PHPUnit\Framework\Attributes\Test;
use Tests\TestCase;

class RepositoriesListTest extends TestCase
{
    use RefreshDatabase;

    #[Test]
    public function the_component_can_render()
    {
        $component = Livewire::test(RepositoriesList::class);

        $component->assertStatus(200);
    }

    #[Test]
    public function it_renders_without_error_when_a_repository_has_no_name()
    {
        Queue::fake();
        Repository::factory()->create(['name' => null, 'url' => 'https://github.com/test/repo']);

        $component = Livewire::test(RepositoriesList::class);

        $component->assertStatus(200);
    }

    #[Test]
    public function it_dispatches_repository_update_and_contributor_sync_for_a_github_repository()
    {
        Queue::fake();
        $repository = Repository::factory()->create(['name' => null, 'url' => 'https://github.com/test/repo']);
        Queue::fake();

        Livewire::test(RepositoriesList::class)
            ->call('updateRepository', $repository->id)
            ->assertHasNoErrors();

        Queue::assertPushed(
            UpdateRepositoryData::class,
            fn ($job) => $job->repository->is($repository),
        );
        Queue::assertPushed(
            SyncRepositoryContributors::class,
            fn ($job) => $job->repository->is($repository),
        );
    }

    #[Test]
    public function it_dispatches_only_repository_update_for_a_non_github_repository()
    {
        Queue::fake();
        $repository = Repository::factory()->create(['name' => null, 'url' => 'https://gitlab.com/test/repo']);
        Queue::fake();

        Livewire::test(RepositoriesList::class)
            ->call('updateRepository', $repository->id);

        Queue::assertPushed(
            UpdateRepositoryData::class,
            fn ($job) => $job->repository->is($repository),
        );
        Queue::assertNotPushed(SyncRepositoryContributors::class);
    }
}
