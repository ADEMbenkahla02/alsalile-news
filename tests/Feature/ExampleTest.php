<?php

namespace Tests\Feature;

use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class ExampleTest extends TestCase
{
    use RefreshDatabase;

    public function test_root_route_renders_the_public_homepage(): void
    {
        $this->get('/')
            ->assertOk()
            ->assertViewIs('public.home')
            ->assertSee('آخر الأخبار');
    }
}
