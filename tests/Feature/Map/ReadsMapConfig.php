<?php

declare(strict_types=1);

namespace Tests\Feature\Map;

trait ReadsMapConfig
{
    /**
     * Extrae y decodifica el atributo data-map-config del HTML renderizado.
     *
     * @return array<string, mixed>
     */
    private function mapConfig(string $html): array
    {
        $this->assertSame(1, preg_match('/data-map-config="([^"]+)"/', $html, $matches));

        // El navegador decodifica las entidades al leer dataset; acá se imita.
        $payload = html_entity_decode($matches[1]);

        return json_decode($payload, true, flags: JSON_THROW_ON_ERROR);
    }
}
