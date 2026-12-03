<?php

namespace Tests\Feature\Livewire;

use App\Livewire\TagSelect;
use Livewire\Livewire;
use PHPUnit\Framework\Attributes\Test;
use Tests\TestCase;

class TagSelectTest extends TestCase
{
    #[Test]
    public function the_component_can_render()
    {
        $component = Livewire::test(TagSelect::class);

        $component->assertStatus(200);
    }
}
