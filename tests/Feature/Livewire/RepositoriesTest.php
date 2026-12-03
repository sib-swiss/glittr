<?php

namespace Tests\Feature\Livewire;

use App\Livewire\Repositories;
use App\Models\Author;
use App\Models\Repository;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Livewire\Livewire;
use PHPUnit\Framework\Attributes\Test;
use Tests\TestCase;

class RepositoriesTest extends TestCase
{
    use RefreshDatabase;

    #[Test]
    public function the_component_can_render()
    {
        $component = Livewire::test(Repositories::class);

        $component->assertStatus(200);
    }

    #[Test]
    public function it_sorts_repositories_by_owner_display_name(): void
    {
        $zed = Author::factory()->create(['name' => 'zed', 'display_name' => 'Zed Lab']);
        $alpha = Author::factory()->create(['name' => 'alpha', 'display_name' => 'Alpha Lab']);

        Repository::factory()->enabled()->createQuietly(['name' => 'zed/repo-zed', 'url' => 'https://github.com/zed/repo-zed', 'author_id' => $zed->id]);
        Repository::factory()->enabled()->createQuietly(['name' => 'alpha/repo-alpha', 'url' => 'https://github.com/alpha/repo-alpha', 'author_id' => $alpha->id]);
        Repository::factory()->enabled(false)->createQuietly(['name' => 'alpha/disabled-repo', 'url' => 'https://github.com/alpha/disabled', 'author_id' => $alpha->id]);

        $component = Livewire::test(Repositories::class)
            ->set('sort_by', 'author')
            ->set('sort_direction', 'asc')
            ->assertOk();

        $this->assertSame(
            ['alpha/repo-alpha', 'zed/repo-zed'],
            collect($component->viewData('repositories')->items())->pluck('name')->all(),
        );

        $component->set('sort_direction', 'desc');

        $this->assertSame(
            ['zed/repo-zed', 'alpha/repo-alpha'],
            collect($component->viewData('repositories')->items())->pluck('name')->all(),
        );
    }

    #[Test]
    public function it_sorts_by_owner_while_filters_are_applied(): void
    {
        $author = Author::factory()->create(['name' => 'octo', 'display_name' => 'Octo Lab']);

        Repository::factory()->enabled()->createQuietly([
            'name' => 'octo/matching-repo', 'url' => 'https://github.com/octo/matching',
            'author_id' => $author->id,
            'license' => 'mit',
            'stargazers' => 50,
            'last_push' => now()->subDays(2),
            'contributor_names' => 'Jane Doe',
        ]);
        Repository::factory()->enabled()->createQuietly([
            'name' => 'octo/other-repo', 'url' => 'https://github.com/octo/other',
            'author_id' => $author->id,
            'license' => 'gpl-3.0',
            'stargazers' => 1,
        ]);

        Livewire::test(Repositories::class)
            ->set('sort_by', 'author')
            ->set('search', 'Matching')
            ->set('author', 'octo')
            ->set('contributor', 'Jane')
            ->set('minStars', '10')
            ->set('maxPush', '30')
            ->set('license', 'mit')
            ->assertOk()
            ->assertSee('octo/matching-repo')
            ->assertDontSee('octo/other-repo');
    }
}
