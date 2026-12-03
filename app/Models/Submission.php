<?php

namespace App\Models;

use App\Casts\Url;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;

class Submission extends Model
{
    use HasFactory;

    protected $fillable = [
        'url',
        'name',
        'email',
        'comment',
        'apicuron_orcid',
        'apicuron_submit',
    ];

    public function validatedBy()
    {
        return $this->belongsTo(User::class);
    }

    public function tags()
    {
        return $this->belongsToMany(Tag::class)->using(SubmissionTag::class);
    }

    #[\Illuminate\Database\Eloquent\Attributes\Scope]
    protected function pending(Builder $query): void
    {
        $query->whereNull('validated_at');
    }

    public function repository()
    {
        return $this->belongsTo(Repository::class);
    }

    public function repositoryExists(): bool
    {
        return Repository::where('url', $this->url)->exists();
    }
    /**
     * The attributes that should be cast.
     */
    protected function casts(): array
    {
        return [
            'url' => Url::class,
            'website' => Url::class,
            'validated' => 'boolean',
            'validated_at' => 'datetime:Y-m-d H:i:s',
        ];
    }
}
