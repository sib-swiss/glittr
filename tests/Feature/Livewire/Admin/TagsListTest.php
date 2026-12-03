<?php

namespace Tests\Feature\Livewire\Admin;

use App\Livewire\Admin\TagsList;
use Livewire\Livewire;
use PHPUnit\Framework\Attributes\Test;
use Tests\TestCase;

class TagsListTest extends TestCase
{
    #[Test]
    public function the_component_can_render()
    {
        $component = Livewire::test(TagsList::class);

        $component->assertStatus(200);
    }
}
