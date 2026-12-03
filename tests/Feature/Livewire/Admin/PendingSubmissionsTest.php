<?php

namespace Tests\Feature\Livewire\Admin;

use App\Livewire\Admin\PendingSubmissions;
use Livewire\Livewire;
use PHPUnit\Framework\Attributes\Test;
use Tests\TestCase;

class PendingSubmissionsTest extends TestCase
{
    #[Test]
    public function the_component_can_render()
    {
        $component = Livewire::test(PendingSubmissions::class);

        $component->assertStatus(200);
    }
}
