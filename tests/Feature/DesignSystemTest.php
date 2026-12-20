<?php

namespace Tests\Feature;

use App\Models\User;
use Illuminate\Support\Carbon;
use Tests\TestCase;

class DesignSystemTest extends TestCase
{
    public function test_card_component_renders_its_slot_with_the_shared_radius_token(): void
    {
        $this->blade('<x-card>Contenido de prueba</x-card>')
            ->assertSee('Contenido de prueba')
            ->assertSee('rounded-[var(--radius)]', false);
    }

    public function test_window_component_renders_the_legend_and_the_three_dots(): void
    {
        $this->blade('<x-window title="mapa público">x</x-window>')
            ->assertSee('mapa público')
            ->assertSee('bg-accent', false);
    }

    public function test_step_component_renders_number_title_and_description(): void
    {
        $this->blade('<x-step number="01" title="Reportá el corte">Elegí el punto en el mapa.</x-step>')
            ->assertSee('01')
            ->assertSee('Reportá el corte')
            ->assertSee('Elegí el punto en el mapa.');
    }

    public function test_tag_component_uses_the_soft_accent(): void
    {
        $this->blade('<x-tag>Activo</x-tag>')
            ->assertSee('Activo')
            ->assertSee('bg-accent-soft', false);
    }

    public function test_button_component_supports_both_variants(): void
    {
        $this->blade('<x-button>Guardar</x-button>')
            ->assertSee('Guardar')
            ->assertSee('bg-accent', false)
            ->assertSee('hover:bg-accent-soft', false)
            ->assertDontSee('brightness-95');

        $this->blade('<x-button variant="secondary">Cancelar</x-button>')
            ->assertSee('Cancelar')
            ->assertSee('border-border', false);
    }

    public function test_field_component_shows_the_inline_validation_error(): void
    {
        $this->withViewErrors(['email' => 'El correo es obligatorio.'])
            ->blade('<x-field name="email" label="Correo" />')
            ->assertSee('Correo')
            ->assertSee('El correo es obligatorio.')
            ->assertSee('aria-invalid="true"', false)
            ->assertSee('aria-describedby="email-error"', false)
            ->assertSee('id="email-error"', false);
    }

    public function test_time_component_prints_utc_on_the_server(): void
    {
        // 10:00 en -05:00 son las 15:00 UTC: si se quita ->utc() el test falla.
        $value = Carbon::parse('2026-12-20 10:00:00', '-05:00');

        $this->blade('<x-time :value="$value" />', ['value' => $value])
            ->assertSee('datetime="2026-12-20T15:00:00Z"', false)
            ->assertSee('15:00 UTC')
            ->assertDontSee('10:00 UTC');
    }

    public function test_time_component_renders_a_dash_when_the_value_is_null(): void
    {
        $this->blade('<x-time :value="null" />')
            ->assertSee('—')
            ->assertDontSee('datetime=', false);
    }

    public function test_layout_renders_the_navigation(): void
    {
        $this->blade('<x-layouts.app title="Prueba"><p>hola</p></x-layouts.app>')
            ->assertSee('Prueba')
            ->assertSee('lang="es"', false)
            ->assertSee('Inicio')
            ->assertSee('Mapa');
    }

    public function test_layout_links_render_the_real_urls_for_a_guest(): void
    {
        $this->blade('<x-layouts.app title="Prueba"><p>hola</p></x-layouts.app>')
            ->assertSee('href="'.url('/').'"', false)
            ->assertSee('href="'.url('/mapa').'"', false)
            ->assertSee('href="'.url('/login').'"', false)
            ->assertSee('href="'.url('/register').'"', false)
            ->assertSee('Entrar')
            ->assertSee('Registro')
            ->assertDontSee('Mis reportes')
            ->assertDontSee('Salir');
    }

    public function test_layout_shows_the_private_links_for_an_authenticated_user(): void
    {
        $this->actingAs(User::factory()->make())
            ->blade('<x-layouts.app title="Prueba"><p>hola</p></x-layouts.app>')
            ->assertSee('Mis reportes')
            ->assertSee('Salir')
            ->assertDontSee('Registro');
    }

    public function test_custom_404_page_renders(): void
    {
        $this->get('/esta-ruta-no-existe')
            ->assertNotFound()
            ->assertSee('Página no encontrada');
    }

    public function test_error_pages_render(): void
    {
        $this->view('errors.403')->assertSee('Acceso denegado');
        $this->view('errors.419')->assertSee('La sesión expiró');
        $this->view('errors.429')->assertSee('Demasiadas solicitudes');
        $this->view('errors.500')->assertSee('Algo salió mal');
    }

    public function test_500_page_does_not_depend_on_the_session(): void
    {
        $this->actingAs(User::factory()->make())
            ->view('errors.500')
            ->assertSee('Algo salió mal')
            ->assertDontSee('Salir')
            ->assertDontSee('Entrar');
    }
}
