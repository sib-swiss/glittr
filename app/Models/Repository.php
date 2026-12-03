<?php

namespace App\Models;

use App\Casts\Url;
use App\Facades\Remote;
use App\Jobs\SyncRepositoryContributors;
use App\Jobs\UpdateRepositoryData;
use Artesaos\SEOTools\JsonLd;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsToMany;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\Cache;

class Repository extends Model
{
    use HasFactory;

    protected $fillable = [
        'name',
        'website',
        'stargazers',
        'title',
        'description',
        'readme',
        'license',
        'contributor_names',
        'last_push',
        'url',
        'author_id',
        'refreshed_at',
        'repository_created_at',
        'repository_updated_at',
        'version',
        'version_published_at',
    ];

    public function author()
    {
        return $this->belongsTo(Author::class);
    }

    public function tags()
    {
        return $this->belongsToMany(Tag::class)->using(RepositoryTag::class)->withPivot('order_column');
    }

    public function contributors(): BelongsToMany
    {
        return $this->belongsToMany(Contributor::class)->withPivot('contributions');
    }

    public function getPushStatusClass()
    {
        if ($this->last_push) {
            $days = $this->last_push->diff(Carbon::now())->days;
            if ($days <= 30) {
                return 'bg-green-400';
            }
            if ($days <= 90) {
                return 'bg-yellow-400';
            }
            if ($days <= 365) {
                return 'bg-orange-400';
            }
            return 'bg-red-400';
        }

        return 'bg-gray-400';
    }

    #[\Illuminate\Database\Eloquent\Attributes\Scope]
    protected function enabled(Builder $query): void
    {
        $query->where('repositories.enabled', true)->whereNotNull('repositories.name');
    }

    #[\Illuminate\Database\Eloquent\Attributes\Scope]
    protected function search(Builder $query, string $search): void
    {
        $query->where(function ($query) use ($search) {
            $terms = explode(' ', $search);
            foreach ($terms as $term) {
                $query->where(function ($query) use ($term) {
                    $query
                        ->where('repositories.url', 'like', '%' . $term . '%')
                        ->orwhere('repositories.name', 'like', '%' . $term . '%')
                        ->orWhere('repositories.description', 'like', '%' . $term . '%')
                        ->orWhere('repositories.license', 'like', '%' . $term . '%')
                        ->orWhereHas('author', function (Builder $query) use ($term) {
                            $query->where('name', 'like', '%' . $term . '%')
                                ->orWhere('display_name', 'like', '%' . $term . '%');
                        })
                        ->orWhereHas('tags', function (Builder $query) use ($term) {
                            $query->where('name', 'like', '%' . $term . '%');
                        })
                        ->orWhere('repositories.contributor_names', 'like', '%' . $term . '%');
                });
            }
        });
    }

    #[\Illuminate\Database\Eloquent\Attributes\Scope]
    protected function orderedBy(Builder $query, string $column, string $direction = 'asc'): void
    {
        if ($column === 'author') {
            $query->select('repositories.*');
            $query->join('authors', 'repositories.author_id', '=', 'authors.id');
            $column = 'authors.display_name';
        }

        if ($column === 'last_push') {
            // Number of days so invert the direction (datetime)
            $direction = $direction === 'asc' ? 'desc' : 'asc';
        }

        $query->orderBy($column, $direction);
    }

    /**
     * Returns the named route parameters for generating slug-based URLs.
     */
    protected function routeParams(): \Illuminate\Database\Eloquent\Casts\Attribute
    {
        return \Illuminate\Database\Eloquent\Casts\Attribute::make(get: function () {
            [$username, $reponame] = array_pad(explode('/', $this->name, 2), 2, '');
            return ['username' => $username, 'reponame' => $reponame];
        });
    }

    protected function mainCategory(): \Illuminate\Database\Eloquent\Casts\Attribute
    {
        return \Illuminate\Database\Eloquent\Casts\Attribute::make(get: fn () => $this->tags?->first());
    }

    protected function daysSinceLastPush(): \Illuminate\Database\Eloquent\Casts\Attribute
    {
        return \Illuminate\Database\Eloquent\Casts\Attribute::make(get: fn (): ?int => $this->last_push ? (int) $this->last_push->diffInDays() : null);
    }

    /**
     * The "booted" method of the model.
     *
     * @return void
     */
    protected static function booted()
    {
        /**
         * Automatic api resolve from url
         */
        static::creating(function (Repository $repository) {
            if (! $repository->api || empty($repository->api)) {
                $repository->api = Remote::resolveAPI($repository);
            }
        });

        static::created(function (Repository $repository) {
            UpdateRepositoryData::dispatch($repository);
            if ($repository->api === 'github') {
                SyncRepositoryContributors::dispatch($repository)->delay(now()->addMinutes(2));
            }
        });

        static::saved(function (Repository $repository) {
            Cache::tags('repositories')->flush();
            Cache::forget($repository->jsonLdCacheKey());
        });

        /**
         * If url changed the author might have changed need to recheck
         */
        static::updating(function (Repository $repository) {
            $dirty = $repository->getDirty();
            if (isset($dirty['url'])) {
                $repository->api = Remote::resolveAPI($repository);
                $repository->author_id = null;
                UpdateRepositoryData::dispatch($repository);
            }
        });
    }

    public function getJsonLd()
    {
        $jsonLd = new JsonLd();

        $jsonLd->setType('LearningResource');
        $jsonLd->addValue('@id', (string) $this->url);
        $jsonLd->addValue(
            'http://purl.org/dc/terms/conformsTo',
            [
                '@id' => 'https://bioschemas.org/profiles/TrainingMaterial/1.0-RELEASE',
                '@type' => 'CreativeWork',
            ],
        );
        $jsonLd->addValue('description', ($this->description && $this->description != '') ? $this->description : 'none');
        $jsonLd->addValue('keywords', $this->tags->pluck('name')->join(', '));
        $jsonLd->addValue('name', $this->name);

        if ($this->author) {
            $jsonLd->addValue('author', $this->author->getJsonLd());
            $jsonLd->addValue('contributor', $this->author->getJsonLd());
        }

        $jsonLd->addValue('url', $this->website && $this->website != '' ? (string) $this->website : (string) $this->url);

        if ($this->repository_created_at) {
            $jsonLd->addValue('dateCreated', $this->repository_created_at->toIso8601String());
        }
        if ($this->repository_updated_at) {
            $jsonLd->addValue('dateModified', $this->repository_updated_at->toIso8601String());
        }
        if ($this->version_published_at) {
            $jsonLd->addValue('datePublished', $this->version_published_at->toIso8601String());
        }

        if ($this->version != '') {
            $jsonLd->addValue('version', $this->version);
        }

        if ($this->license != '') {
            // Only add controled vocabulary if it exists
            if (isset(config('glittr.licences_url', [])[$this->license])) {
                $jsonLd->addValue('license', [config('glittr.licences_url', [])[$this->license]]);
            }
        }

        $about = [];
        // Add tags ontology in about section.
        foreach ($this->tags as $tag) {
            if ($tag->link != '') {
                $name = $tag->ontology_class != '' ? $tag->ontology_class : $tag->name;
                $data = [];

                if (($tag->ontology->term_set ?? '') != '' && $tag->term_code != '') {
                    $data['@id'] = $tag->link;
                    $data['@type'] = 'DefinedTerm';
                    $data['inDefinedTermSet'] = $tag->ontology->term_set;

                    $data['termCode'] = $tag->term_code;
                    $data['url'] = $tag->link;
                } else {
                    $data['@id'] = $tag->link;
                    /*
                    $data['@type'] = 'Thing';
                    // termCode is not a valid property for Thing
                    if ($tag->term_code != "") {
                        $data['termCode'] = $tag->term_code;
                    }
                    */
                }
                $data['name'] = $name;
                $about[] = $data;
            }
        }
        if ($about !== []) {
            $jsonLd->addValue('about', $about);
        }

        return $jsonLd;
    }

    public function jsonLdCacheKey(): string
    {
        return "repository.jsonld.{$this->id}";
    }

    /**
     * Build the full JSON-LD array for the repository detail page, including
     * contributors. The result is cached indefinitely and invalidated on save
     * or after a contributor sync completes.
     *
     * @return array<string, mixed>
     */
    public function getJsonLdArray(): array
    {
        return Cache::rememberForever($this->jsonLdCacheKey(), function () {
            $this->loadMissing(['tags', 'tags.ontology', 'author', 'contributors']);

            $data = array_merge(
                ['@context' => 'https://schema.org'],
                $this->getJsonLd()->convertToArray(),
            );

            $contributors = $this->getContributorsJsonLd();
            if ($contributors !== []) {
                $data['contributor'] = $contributors;
            }

            if ($this->author && (string) $this->author->url !== '') {
                $authorContributor = $this->contributors
                    ->where('profile_url', (string) $this->author->url)
                    ->first();

                if ($authorContributor?->orcid) {
                    $orcidUrl = 'https://orcid.org/' . $authorContributor->orcid;
                    $authorNodes = array_map(
                        fn ($node) => $node->convertToArray(),
                        $this->author->getJsonLd(),
                    );
                    foreach ($authorNodes as &$node) {
                        if (isset($node['@id'])) {
                            $githubUrl = $node['@id'];
                            $existing = isset($node['sameAs']) ? (array) $node['sameAs'] : [];
                            $node['@id'] = $orcidUrl;
                            $node['sameAs'] = array_values(array_unique(array_merge([$githubUrl], $existing)));
                        }
                    }
                    unset($node);
                    $data['author'] = $authorNodes;
                }
            }

            return $data;
        });
    }

    /**
     * @return array<int, array<string, string>>
     */
    public function getContributorsJsonLd(): array
    {
        return $this->contributors
            ->filter(fn (Contributor $contributor) => ! $contributor->is_bot && ! str_starts_with((string) $contributor->profile_url, 'https://github.com/apps/'))
            ->sortByDesc(fn (Contributor $contributor) => $contributor->pivot->contributions)
            ->values()
            ->map(function (Contributor $contributor) {
                $node = ['@type' => 'Person'];

                $node['@id'] = $contributor->orcid
                    ? 'https://orcid.org/' . $contributor->orcid
                    : (string) $contributor->profile_url;

                $node['name'] = $contributor->full_name ?: $contributor->username;

                if ($contributor->orcid) {
                    $node['sameAs'] = (string) $contributor->profile_url;
                }

                if ($contributor->avatar_url) {
                    $node['image'] = $contributor->avatar_url;
                }

                if ($contributor->company) {
                    $node['affiliation'] = ['@type' => 'Organization', 'name' => $contributor->company];
                }

                return $node;
            })
            ->all();
    }
    /**
     * The attributes that should be cast.
     */
    protected function casts(): array
    {
        return [
            'url' => Url::class,
            'website' => Url::class,
            'stargazers' => 'integer',
            'enabled' => 'boolean',
            'last_push' => 'datetime:Y-m-d H:i:s',
            'refreshed_at' => 'datetime:Y-m-d H:i:s',
            'repository_created_at' => 'datetime:Y-m-d H:i:s',
            'repository_updated_at' => 'datetime:Y-m-d H:i:s',
            'version_published_at' => 'datetime:Y-m-d H:i:s',
        ];
    }
}
