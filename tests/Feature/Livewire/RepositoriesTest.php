<?php

namespace Tests\Feature\Livewire;

use App\Livewire\Repositories;
use Livewire\Livewire;
use PHPUnit\Framework\Attributes\Test;
use Tests\TestCase;

class RepositoriesTest extends TestCase
{
    #[Test]
    public function the_component_can_render()
    {
        $component = Livewire::test(Repositories::class);

        $component->assertStatus(200);
    }
}
