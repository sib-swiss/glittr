<?php

namespace Tests\Feature\Livewire;

use App\Livewire\ContactForm;
use Livewire\Livewire;
use PHPUnit\Framework\Attributes\Test;
use Tests\TestCase;

class ContactFormTest extends TestCase
{
    #[Test]
    public function the_component_can_render()
    {
        $component = Livewire::test(ContactForm::class);

        $component->assertStatus(200);
    }
}
