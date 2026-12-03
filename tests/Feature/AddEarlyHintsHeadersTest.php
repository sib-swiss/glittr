<?php

namespace Tests\Feature;

use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class AddEarlyHintsHeadersTest extends TestCase
{
    use RefreshDatabase;

    public function test_html_responses_preload_the_js_entry_as_a_module(): void
    {
        $links = $this->get('/')->assertOk()->headers->all('link');

        $this->assertCount(4, $links);
        $this->assertCount(1, array_filter($links, fn (string $link): bool => str_ends_with($link, '>; rel=modulepreload')));
        $this->assertCount(1, array_filter($links, fn (string $link): bool => str_ends_with($link, '>; rel=preload; as=style')));
        $this->assertEmpty(array_filter($links, fn (string $link): bool => str_contains($link, 'as=script')));
    }

    public function test_json_responses_do_not_get_preload_headers(): void
    {
        $this->getJson('/api/repositories')->assertOk()->assertHeaderMissing('link');
    }
}
