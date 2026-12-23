<?php

declare(strict_types=1);

namespace Tests\Feature\Map;

trait ReadsMapConfig
{
    /**
     * Extract and decode the data-map-config attribute from the rendered HTML.
     *
     * @return array<string, mixed>
     */
    private function mapConfig(string $html): array
    {
        $this->assertSame(1, preg_match('/data-map-config="([^"]+)"/', $html, $matches));

        // The browser decodes entities when reading dataset; this mimics that.
        $payload = html_entity_decode($matches[1]);

        return json_decode($payload, true, flags: JSON_THROW_ON_ERROR);
    }
}
