<?php

namespace Tests\Feature\Map;

use Tests\TestCase;

class MapComponentTest extends TestCase
{
    /** MAP-01: el contenedor queda aislado del morph y expuesto al boot JS. */
    public function test_map_component_renders_an_isolated_container(): void
    {
        $html = (string) $this->blade('<x-map />');

        $this->assertStringContainsString('wire:ignore', $html);
        $this->assertStringContainsString('data-map="public"', $html);
        $this->assertStringContainsString('rounded-[var(--radius)]', $html);
        $this->assertStringContainsString('border border-border', $html);
    }
}
