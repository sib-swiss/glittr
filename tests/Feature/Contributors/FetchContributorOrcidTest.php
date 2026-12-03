<?php

namespace Tests\Feature\Contributors;

use App\Actions\FetchContributorInfo;
use App\Jobs\FetchContributorOrcid;
use App\Models\Contributor;
use App\Models\Repository;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Http;
use PHPUnit\Framework\Attributes\Test;
use Tests\TestCase;

class FetchContributorOrcidTest extends TestCase
{
    use RefreshDatabase;

    #[Test]
    public function it_clears_repository_json_ld_cache_when_orcid_is_found(): void
    {
        $repository = Repository::factory()->create();
        $contributor = Contributor::factory()->create([
            'username' => 'octocat',
            'orcid' => null,
            'orcid_fetched_at' => null,
        ]);
        $repository->contributors()->attach($contributor, ['contributions' => 1]);

        Cache::forever($repository->jsonLdCacheKey(), ['cached' => 'schema']);

        Http::fake([
            'https://github.com/octocat' => Http::response(
                '<html><a href="https://orcid.org/0000-0002-1825-0097">ORCID</a></html>',
                200,
            ),
        ]);

        (new FetchContributorOrcid($contributor))->handle(new FetchContributorInfo());

        $this->assertNull(Cache::get($repository->jsonLdCacheKey()));
    }

    #[Test]
    public function it_decodes_html_entities_in_full_name(): void
    {
        $contributor = Contributor::factory()->create([
            'username' => 'aaronol',
            'full_name' => null,
            'orcid_fetched_at' => null,
        ]);

        Http::fake([
            'https://github.com/aaronol' => Http::response(
                '<html><span itemprop="name">Aaron O&#39;Leary</span></html>',
                200,
            ),
        ]);

        (new FetchContributorOrcid($contributor))->handle(new FetchContributorInfo());

        $this->assertSame("Aaron O'Leary", $contributor->fresh()->full_name);
    }

    #[Test]
    public function it_does_not_clear_repository_json_ld_cache_when_no_orcid_is_found(): void
    {
        $repository = Repository::factory()->create();
        $contributor = Contributor::factory()->create([
            'username' => 'noctocat',
            'orcid' => null,
            'orcid_fetched_at' => null,
        ]);
        $repository->contributors()->attach($contributor, ['contributions' => 1]);

        Cache::forever($repository->jsonLdCacheKey(), ['cached' => 'schema']);

        Http::fake([
            'https://github.com/noctocat' => Http::response('<html>No ORCID here</html>', 200),
        ]);

        (new FetchContributorOrcid($contributor))->handle(new FetchContributorInfo());

        $this->assertEquals(['cached' => 'schema'], Cache::get($repository->jsonLdCacheKey()));
    }
}
