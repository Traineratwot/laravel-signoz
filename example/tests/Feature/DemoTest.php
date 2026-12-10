<?php

namespace Tests\Feature;

use Tests\TestCase;

class DemoTest extends TestCase
{
    public function test_the_demo_page_is_available(): void
    {
        $this->get('/')
            ->assertOk()
            ->assertSee('Laravel → SigNoz')
            ->assertSee('admin@example.com');
    }

    public function test_the_combined_action_runs_without_external_services(): void
    {
        $this->getJson('/demo/all')
            ->assertOk()
            ->assertJsonPath('status', 'ok')
            ->assertJsonPath('signals.exceptions.reported', true)
            ->assertJsonPath('signals.traces.database', 'SigNoz demo');
    }

    public function test_the_exception_action_reports_an_exception(): void
    {
        $this->getJson('/demo/exception')
            ->assertStatus(500)
            ->assertJsonPath('reported', true);
    }
}
