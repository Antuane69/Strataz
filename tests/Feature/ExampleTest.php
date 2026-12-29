<?php

namespace Tests\Feature;

use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Http;
use Tests\TestCase;

class ExampleTest extends TestCase
{
    use RefreshDatabase;

    public function test_returns_a_successful_response()
    {
        Http::fake(['v1.american-football.api-sports.io/*' => Http::response(['errors' => [], 'response' => []])]);
        $response = $this->get(route('home'));

        $response->assertOk();
    }
}
