<?php

namespace Tests\Feature;

use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class ExampleTest extends TestCase
{
    use RefreshDatabase;

    public function test_the_home_page_sends_visitors_to_the_app()
    {
        $response = $this->get(route('home'));

        $response->assertRedirect('/generations');
    }
}
