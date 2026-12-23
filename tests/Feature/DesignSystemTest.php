<?php

namespace Tests\Feature;

use App\Models\User;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\Route;
use Tests\TestCase;

class DesignSystemTest extends TestCase
{
    public function test_card_component_renders_its_slot_with_the_shared_radius_token(): void
    {
        $this->blade('<x-card>Test content</x-card>')
            ->assertSee('Test content')
            ->assertSee('rounded-[var(--radius)]', false);
    }

    public function test_window_component_renders_the_legend_and_the_three_dots(): void
    {
        $html = (string) $this->blade('<x-window title="public map">x</x-window>');

        $this->assertStringContainsString('public map', $html);
        $this->assertSame(3, substr_count($html, 'size-2 rounded-full'));
        $this->assertSame(1, substr_count($html, 'size-2 rounded-full bg-accent'));
    }

    public function test_step_component_renders_number_title_and_description(): void
    {
        $this->blade('<x-step number="01" title="Report the outage">Pick the point on the map.</x-step>')
            ->assertSee('01')
            ->assertSee('Report the outage')
            ->assertSee('text-accent', false)
            ->assertSee('Pick the point on the map.');
    }

    public function test_tag_component_uses_the_soft_accent(): void
    {
        $this->blade('<x-tag>Active</x-tag>')
            ->assertSee('Active')
            ->assertSee('bg-accent-soft', false);
    }

    public function test_button_component_supports_both_variants(): void
    {
        $this->blade('<x-button>Save</x-button>')
            ->assertSee('Save')
            ->assertSee('font-semibold', false)
            ->assertSee('text-white', false)
            ->assertSee('hover:bg-accent-soft', false)
            ->assertSee('hover:text-accent', false)
            ->assertDontSee('brightness-95');

        $this->blade('<x-button variant="secondary">Cancel</x-button>')
            ->assertSee('Cancel')
            ->assertSee('border-border', false);
    }

    public function test_field_component_shows_the_inline_validation_error(): void
    {
        $this->withViewErrors(['email' => 'Email is required.'])
            ->blade('<x-field name="email" label="Email" />')
            ->assertSee('Email')
            ->assertSee('Email is required.')
            ->assertSee('aria-invalid="true"', false)
            ->assertSee('aria-describedby="email-error"', false)
            ->assertSee('id="email-error"', false);
    }

    public function test_radius_component_formats_kilometers_with_english_decimals(): void
    {
        $this->blade('<x-radius :meters="2500" />')
            ->assertSee('2.5 km')
            ->assertDontSee('2,5 km');

        // One decimal is enough: 5000 m reads "5 km", not "5.0 km" (D28).
        $this->blade('<x-radius :meters="5000" />')
            ->assertSee('5 km')
            ->assertDontSee('5.0 km');
    }

    public function test_time_component_prints_utc_on_the_server(): void
    {
        // 10:00 at -05:00 is 15:00 UTC: if ->utc() is removed the test fails.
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
        $this->blade('<x-layouts.app title="Test"><p>hello</p></x-layouts.app>')
            ->assertSee('Test')
            ->assertSee('lang="en"', false)
            ->assertSee('MAP·OUTAGES')
            ->assertSee('Map');
    }

    public function test_layout_links_render_the_real_urls_for_a_guest(): void
    {
        $this->blade('<x-layouts.app title="Test"><p>hello</p></x-layouts.app>')
            ->assertSee('href="'.url('/').'"', false)
            ->assertSee('href="'.url('/mapa').'"', false)
            ->assertSee('href="'.url('/login').'"', false)
            ->assertSee('href="'.url('/register').'"', false)
            ->assertSee('Log in')
            ->assertSee('Register')
            ->assertDontSee('My reports')
            ->assertDontSee('Log out');
    }

    public function test_layout_shows_the_private_links_for_an_authenticated_user(): void
    {
        $this->actingAs(User::factory()->make())
            ->blade('<x-layouts.app title="Test"><p>hello</p></x-layouts.app>')
            ->assertSee('My reports')
            ->assertSee('Log out')
            ->assertDontSee('Register');
    }

    public function test_custom_404_page_renders(): void
    {
        $this->get('/this-route-does-not-exist')
            ->assertNotFound()
            ->assertSee('Page not found');
    }

    public function test_error_pages_render(): void
    {
        Route::middleware('web')->get('/_test/403', fn () => abort(403));
        Route::middleware('web')->get('/_test/419', fn () => abort(419));
        Route::middleware('web')->get('/_test/429', fn () => abort(429));
        Route::middleware('web')->get('/_test/500', fn () => abort(500));

        $this->get('/_test/403')->assertForbidden()->assertSee('Access denied');
        $this->get('/_test/419')->assertStatus(419)->assertSee('Session expired');
        $this->get('/_test/429')->assertStatus(429)->assertSee('Too many requests');
        $this->get('/_test/500')->assertStatus(500)->assertSee('Something went wrong');
    }

    public function test_500_page_does_not_depend_on_the_session(): void
    {
        $this->actingAs(User::factory()->make())
            ->view('errors.500')
            ->assertSee('Something went wrong')
            ->assertDontSee('Log out')
            ->assertDontSee('Log in');
    }
}
