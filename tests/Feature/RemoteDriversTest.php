<?php

namespace Tests\Feature;

use App\Actions\AttachAuthor;
use App\Actions\RemoteUpdateRepository;
use App\Facades\Remote;
use App\Models\Repository;
use App\Remote\Drivers\GitLabDriver;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Mockery;
use ReflectionProperty;
use Spatie\Url\Url;
use Tests\TestCase;

class RemoteDriversTest extends TestCase
{
    use RefreshDatabase;

    public function test_remote_for_returns_null_when_the_model_has_no_api(): void
    {
        $repository = Repository::factory()->create(['api' => '']);

        $this->assertNull(Remote::for($repository));
    }

    public function test_remote_for_returns_a_driver_bound_to_the_repository(): void
    {
        $repository = Repository::factory()->createQuietly([
            'url' => 'https://gitlab.com/owner/project',
            'api' => 'gitlab',
        ]);

        $this->assertInstanceOf(GitLabDriver::class, Remote::for($repository));
    }

    public function test_gitlab_author_data_returns_null_when_the_user_cannot_be_resolved(): void
    {
        $api = Mockery::mock();
        $api->shouldReceive('projects->show')
            ->with('owner/project')
            ->andReturn(['namespace' => ['kind' => 'user']]);
        $api->shouldReceive('users->all')
            ->with(['username' => 'owner'])
            ->andReturn([]);

        $client = Mockery::mock();
        $client->shouldReceive('connection')->with('main')->andReturn($api);

        $driver = new GitLabDriver($client, ['connection' => 'main']);

        $this->assertNull($driver->getAuthorData(Url::fromString('https://gitlab.com/owner/project')));
    }

    public function test_gitlab_author_data_returns_null_when_the_group_has_no_name(): void
    {
        $api = Mockery::mock();
        $api->shouldReceive('projects->show')
            ->with('owner/project')
            ->andReturn(['namespace' => ['kind' => 'group']]);
        $api->shouldReceive('groups->show')
            ->with('owner')
            ->andReturn(['id' => 12]);

        $client = Mockery::mock();
        $client->shouldReceive('connection')->with('main')->andReturn($api);

        $driver = new GitLabDriver($client, ['connection' => 'main']);

        $this->assertNull($driver->getAuthorData(Url::fromString('https://gitlab.com/owner/project')));
    }

    public function test_remote_update_repository_keeps_the_attach_author_action(): void
    {
        $action = app(RemoteUpdateRepository::class);

        $property = new ReflectionProperty(RemoteUpdateRepository::class, 'attachAuthorAction');

        $this->assertInstanceOf(AttachAuthor::class, $property->getValue($action));
    }
}
