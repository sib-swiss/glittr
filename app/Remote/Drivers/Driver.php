<?php

namespace App\Remote\Drivers;

use App\Models\Author;
use App\Models\Repository;
use App\Remote\Contracts\DriverContract;

abstract class Driver implements DriverContract
{
    /**
     * Current repository to process
     *
     * @var Repository
     */
    protected $repository;

    /**
     * Current author to process
     *
     * @var Author
     */
    protected $author;

    /**
     * @param mixed $client
     * @param mixed[] $config
     */
    public function __construct(
        /**
         * Client class to make the call
         */
        protected $client = null,
        /**
         * API extra config from remote config info
         */
        protected $config = null
    ) {
    }

    public function setRepository(Repository $repository): self
    {
        $this->repository = $repository;

        return $this;
    }

    public function setAuthor(Author $author): self
    {
        $this->author = $author;

        return $this;
    }
}
