<?php

declare(strict_types=1);

namespace Tests\Feature\Auth;

use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use PHPUnit\Framework\Attributes\DataProvider;
use Tests\TestCase;

class AuthViewsTest extends TestCase
{
    use AuthPayloads;
    use RefreshDatabase;

    public function test_login_form_is_well_formed(): void
    {
        $response = $this->get('/login');

        $response->assertOk();
        $response->assertSee('method="POST"', false);
        $response->assertSee('action="'.route('login.store').'"', false);
        $response->assertSee('novalidate', false);

        $response->assertSee('for="email"', false);
        $response->assertSee('id="email"', false);
        $response->assertSee('name="email"', false);
        $response->assertSee('type="email"', false);
        $response->assertSee('autocomplete="username"', false);

        $response->assertSee('for="password"', false);
        $response->assertSee('id="password"', false);
        $response->assertSee('name="password"', false);
        $response->assertSee('type="password"', false);
        $response->assertSee('autocomplete="current-password"', false);

        $response->assertSee('<button type="submit"', false);

        // D42: no "remember me" field nor checkbox.
        $response->assertDontSee('name="remember"', false);
        $response->assertDontSee('type="checkbox"', false);

        $response->assertSee('href="'.route('register').'"', false);
        $response->assertSee('Back to home');
    }

    /**
     * The login form declares only the rules the browser can
     * check on its own (required, type) and a client-side error container per
     * field, hidden by default. The password does NOT have minlength: an old account
     * could have a shorter password and would be locked out.
     */
    public function test_login_form_declares_client_side_validation(): void
    {
        $html = (string) $this->get('/login')->assertOk()->getContent();

        $this->assertMatchesRegularExpression('/<form\b[^>]*\bdata-required-form\b[^>]*>/', $html);

        $inputs = [];

        preg_match_all('/<input\b[^>]*>/', $html, $tags);

        foreach ($tags[0] as $tag) {
            if (preg_match('/\bname="([^"]+)"/', $tag, $name)) {
                $inputs[$name[1]] = $tag;
            }
        }

        foreach (['email', 'password'] as $field) {
            $this->assertArrayHasKey($field, $inputs, "Field [{$field}] is missing.");
            $this->assertMatchesRegularExpression('/\brequired\b/', $inputs[$field], "Field [{$field}] must be required.");

            preg_match('/<p\b[^>]*\bdata-client-error="'.$field.'"[^>]*>/', $html, $container);

            $this->assertNotEmpty($container, "The client error container for [{$field}] is missing.");
            $this->assertMatchesRegularExpression('/\bhidden\b/', $container[0], "The client error for [{$field}] must start hidden.");
        }

        $this->assertMatchesRegularExpression('/\btype="email"/', $inputs['email']);

        // Deliberately less than in registration: without minlength, an old account
        // with a shorter password must still be able to log in.
        $this->assertDoesNotMatchRegularExpression('/\bminlength=/', $inputs['password']);

        preg_match('/<button\b[^>]*\btype="submit"[^>]*>/', $html, $button);

        $this->assertNotEmpty($button);
        // The disabled attribute, not the "disabled:*" class variants.
        $this->assertDoesNotMatchRegularExpression('/\sdisabled(?!:)/', $button[0], 'The button must be enabled in the HTML.');
    }

    public function test_register_form_is_well_formed(): void
    {
        $response = $this->get('/register');

        $response->assertOk();
        $response->assertSee('method="POST"', false);
        $response->assertSee('action="'.route('register.store').'"', false);
        $response->assertSee('novalidate', false);

        $response->assertSee('for="name"', false);
        $response->assertSee('name="name"', false);

        $response->assertSee('for="email"', false);
        $response->assertSee('name="email"', false);
        $response->assertSee('type="email"', false);
        $response->assertSee('autocomplete="username"', false);

        $response->assertSee('for="password"', false);
        $response->assertSee('name="password"', false);
        $response->assertSee('for="password_confirmation"', false);
        $response->assertSee('name="password_confirmation"', false);

        // The submit button is disabled with JS until the fields have a value.
        $response->assertSee('data-required-form', false);

        // Both password fields ask the browser not to autofill an old one.
        $this->assertSame(2, substr_count((string) $response->getContent(), 'autocomplete="new-password"'));
        $this->assertSame(2, substr_count((string) $response->getContent(), 'type="password"'));

        $response->assertSee('<button type="submit"', false);
        $response->assertSee('href="'.route('login').'"', false);
        $response->assertSee('Back to home');
    }

    /**
     * The registration form declares the rules the browser can
     * check on its own (required, type, minlength) and a client-side error
     * container per field, hidden by default. The button does NOT have disabled in the
     * HTML: disabling it is a JS progressive enhancement.
     */
    public function test_register_form_declares_client_side_validation(): void
    {
        $html = (string) $this->get('/register')->assertOk()->getContent();

        $this->assertMatchesRegularExpression('/<form\b[^>]*\bdata-required-form\b[^>]*>/', $html);

        $inputs = [];

        preg_match_all('/<input\b[^>]*>/', $html, $tags);

        foreach ($tags[0] as $tag) {
            if (preg_match('/\bname="([^"]+)"/', $tag, $name)) {
                $inputs[$name[1]] = $tag;
            }
        }

        foreach (['name', 'email', 'password', 'password_confirmation'] as $field) {
            $this->assertArrayHasKey($field, $inputs, "Field [{$field}] is missing.");
            $this->assertMatchesRegularExpression('/\brequired\b/', $inputs[$field], "Field [{$field}] must be required.");

            preg_match('/<p\b[^>]*\bdata-client-error="'.$field.'"[^>]*>/', $html, $container);

            $this->assertNotEmpty($container, "The client error container for [{$field}] is missing.");
            $this->assertMatchesRegularExpression('/\bhidden\b/', $container[0], "The client error for [{$field}] must start hidden.");
        }

        $this->assertMatchesRegularExpression('/\btype="email"/', $inputs['email']);

        foreach (['password', 'password_confirmation'] as $field) {
            $this->assertMatchesRegularExpression('/\bminlength="8"/', $inputs[$field]);
        }

        preg_match('/<button\b[^>]*\btype="submit"[^>]*>/', $html, $button);

        $this->assertNotEmpty($button);
        // The disabled attribute, not the "disabled:*" class variants.
        $this->assertDoesNotMatchRegularExpression('/\sdisabled(?!:)/', $button[0], 'The button must be enabled in the HTML.');
    }

    public function test_inline_errors_keep_old_input_and_never_reflect_password(): void
    {
        $response = $this->from('/register')
            ->followingRedirects()
            ->post('/register', $this->validRegistration([
                'name' => 'Ana Pérez',
                'email' => 'ana@example.com',
                'password' => 'Secreta123',
                'password_confirmation' => 'Distinta123',
            ]));

        $response->assertOk();
        $response->assertSee('The password confirmation does not match.');
        $response->assertSee('value="Ana Pérez"', false);
        $response->assertSee('value="ana@example.com"', false);
        $response->assertDontSee('Secreta123');
    }

    #[DataProvider('authPages')]
    public function test_forms_carry_csrf_token_and_expose_no_client_state(string $path): void
    {
        $html = (string) $this->get($path)->assertOk()->getContent();

        preg_match_all('/<input[^>]*type="hidden"[^>]*>/', $html, $hiddenInputs);
        $this->assertCount(1, $hiddenInputs[0], 'The CSRF token must be the only hidden input.');
        $this->assertStringContainsString('name="_token"', $hiddenInputs[0][0]);

        preg_match_all('/<form\b[^>]*>(.*?)<\/form>/s', $html, $forms);
        $this->assertCount(1, $forms[1]);
        $this->assertStringContainsString('name="_token"', $forms[1][0]);

        $this->assertStringNotContainsString('wire:snapshot', $html);
        $this->assertStringNotContainsString('wire:id', $html);
    }

    /**
     * A non-text value (email[]=x, name[]=x) is flashed back as an array, and a
     * view that echoed it blindly would answer 500 instead of showing the form.
     */
    #[DataProvider('arrayOldInputs')]
    public function test_views_tolerate_array_old_input(string $path, array $payload, ?string $keptValue): void
    {
        $response = $this->from($path)->followingRedirects()->post($path, $payload);

        $response->assertOk();
        $response->assertSee('value=""', false);

        if ($keptValue !== null) {
            $response->assertSee($keptValue, false);
        }
    }

    public static function arrayOldInputs(): array
    {
        $registration = [
            'name' => 'Ana Pérez',
            'email' => 'ana@example.com',
            'password' => 'Secreta123',
            'password_confirmation' => 'Secreta123',
        ];

        return [
            'login: email is an array' => [
                '/login',
                ['email' => ['x'], 'password' => 'Secreta123'],
                null,
            ],
            'register: name is an array' => [
                '/register',
                ['name' => ['x']] + $registration,
                'value="ana@example.com"',
            ],
            'register: email is an array' => [
                '/register',
                ['email' => ['x']] + $registration,
                'value="Ana Pérez"',
            ],
        ];
    }

    public function test_page_titles_follow_the_site_name_format(): void
    {
        $site = config('app.name');

        $this->get('/')->assertOk()->assertSee('<title>'.$site.'</title>', false);
        $this->get('/login')->assertOk()->assertSee('<title>Log in · '.$site.'</title>', false);
        $this->get('/register')->assertOk()->assertSee('<title>Register · '.$site.'</title>', false);
        $this->view('errors.419')->assertSee('<title>Session expired · '.$site.'</title>', false);
    }

    public function test_logout_form_includes_csrf_token(): void
    {
        $response = $this->actingAs(User::factory()->make())->get('/');

        $response->assertOk();

        preg_match('/<form\b[^>]*action="[^"]*\/logout"[^>]*>(.*?)<\/form>/s', (string) $response->getContent(), $logoutForm);

        $this->assertNotEmpty($logoutForm, 'The home must render the logout form of the layout.');
        $this->assertStringContainsString('name="_token"', $logoutForm[1]);
    }

    public function test_password_fields_offer_a_visibility_toggle_and_a_hint(): void
    {
        $login = $this->get('/login');

        $login->assertOk();
        $login->assertSee('data-password-toggle="password"', false);
        // Login does not validate length (old accounts may have short passwords):
        // it must not show a rule that does not apply.
        $login->assertDontSee('At least 8 characters.', false);

        $register = $this->get('/register');

        $register->assertOk();
        $register->assertSee('data-password-toggle="password"', false);
        $register->assertSee('data-password-toggle="password_confirmation"', false);
        $register->assertSee('At least 8 characters.', false);
    }

    public function test_layout_centers_its_content_only_with_the_centered_prop(): void
    {
        // Only the <main> is checked: the nav may use "justify-center" on its own.
        $main = function (string $html): string {
            preg_match('/<main\b[^>]*>/', $html, $match);

            return $match[0] ?? '';
        };

        $plain = $main((string) $this->blade('<x-layouts.app><p>hello</p></x-layouts.app>'));
        $this->assertStringNotContainsString('justify-center', $plain);

        $centered = $main((string) $this->blade('<x-layouts.app :centered="true"><p>hello</p></x-layouts.app>'));
        $this->assertStringContainsString('justify-center', $centered);
    }

    public function test_login_page_marks_login_as_the_current_link(): void
    {
        $nav = $this->navHtml('/login');

        $this->assertStringContainsString('aria-current="page"', $this->navLink($nav, 'Log in'));
        $this->assertStringNotContainsString('aria-current', $this->navLink($nav, 'Register'));
        $this->assertStringNotContainsString('aria-current', $this->navLogo($nav));
    }

    public function test_register_page_marks_register_as_the_current_link(): void
    {
        $nav = $this->navHtml('/register');

        $this->assertStringContainsString('aria-current="page"', $this->navLink($nav, 'Register'));
        $this->assertStringNotContainsString('aria-current', $this->navLink($nav, 'Log in'));
        $this->assertStringNotContainsString('aria-current', $this->navLogo($nav));
    }

    public function test_home_marks_the_home_link_as_the_current_link(): void
    {
        $nav = $this->navHtml('/');

        $this->assertStringContainsString('aria-current="page"', $this->navLink($nav, 'Home'));
        $this->assertStringNotContainsString('aria-current', $this->navLogo($nav));
    }

    public function test_login_submit_button_says_login(): void
    {
        $html = (string) $this->get('/login')->assertOk()->getContent();

        preg_match('/<button\b[^>]*\btype="submit"[^>]*>\s*Log in\s*<\/button>/u', $html, $submit);

        $this->assertNotEmpty($submit, 'The login submit button must say [Log in].');
    }

    /**
     * The "Sending…" state is set by app.js on submit: the served HTML keeps
     * the button active and with its text, so the form works the same without JS.
     */
    public function test_submit_buttons_keep_their_label_and_stay_active_in_the_html(): void
    {
        foreach (['/login' => 'Log in', '/register' => 'Register'] as $path => $label) {
            $html = (string) $this->get($path)->assertOk()->getContent();

            $this->assertStringNotContainsString('Sending', $html, "The submitting state must not be printed in [{$path}].");

            preg_match('/<button\b[^>]*\btype="submit"[^>]*>\s*'.preg_quote($label, '/').'\s*<\/button>/u', $html, $button);

            $this->assertNotEmpty($button, "The submit button of [{$path}] must say [{$label}].");
            // The disabled attribute, not the "disabled:*" class variants.
            $this->assertDoesNotMatchRegularExpression('/\sdisabled(?!:)/', $button[0], "The button of [{$path}] must be enabled in the HTML.");
        }
    }

    public function test_guest_nav_separates_login_from_register(): void
    {
        $nav = $this->navHtml('/');

        // On mobile the separator is horizontal (links stack);
        // from md on it is the vertical bar between both links.
        $this->assertStringContainsString('<span aria-hidden="true" class="h-px w-full bg-border md:h-3 md:w-px"></span>', $nav);
    }

    public function test_guest_nav_styles_register_as_a_soft_accent_action(): void
    {
        $link = $this->navLink($this->navHtml('/'), 'Register');

        $this->assertStringContainsString('bg-accent-soft', $link);
        $this->assertStringContainsString('border-accent', $link);
        // On mobile the pill takes the panel width; on desktop, its content.
        $this->assertStringContainsString('w-full', $link);
        $this->assertStringContainsString('justify-center', $link);
        $this->assertStringContainsString('md:w-auto', $link);
    }

    /**
     * The mobile menu is a button that controls the links panel: aria-expanded
     * says whether it is open and aria-controls points to the panel. app.js
     * toggles it; on desktop the panel is shown the same way from the md breakpoint.
     */
    public function test_mobile_nav_toggle_controls_the_links_panel(): void
    {
        $html = (string) $this->get('/')->assertOk()->getContent();

        preg_match('/<button\b[^>]*\bid="nav-toggle"[^>]*>/', $html, $button);

        $this->assertNotEmpty($button, 'Missing the [nav-toggle] button of the mobile menu.');
        $this->assertMatchesRegularExpression('/\btype="button"/', $button[0], 'The menu button must not submit the form.');
        $this->assertMatchesRegularExpression('/\baria-expanded="false"/', $button[0], 'The menu must start closed.');
        $this->assertMatchesRegularExpression('/\baria-controls="main-nav"/', $button[0], 'The button must declare which panel it controls.');
        $this->assertMatchesRegularExpression('/\baria-label="Open menu"/', $button[0], 'The button needs an accessible name.');

        preg_match('/<div\b[^>]*\bid="main-nav"[^>]*>/', $html, $panel);

        $this->assertNotEmpty($panel, 'Missing the [main-nav] panel with the nav links.');
    }

    /**
     * The mobile panel overlays the content: the header anchors it (relative)
     * and the panel leaves the flow (absolute top-full), so opening it does not push the
     * page; from md on it returns to the flow (md:static). Each link measures 44 px
     * tall for touch (py-3) on mobile and returns to its compact height on desktop.
     */
    public function test_mobile_nav_panel_overlays_the_content_with_touch_friendly_links(): void
    {
        $html = (string) $this->get('/')->assertOk()->getContent();

        preg_match('/<header\b[^>]*>/', $html, $header);

        $this->assertNotEmpty($header, 'Missing the layout header.');
        $this->assertMatchesRegularExpression('/\brelative\b/', $header[0], 'The header must anchor the overlay panel.');

        preg_match('/<div\b[^>]*\bid="main-nav"[^>]*>/', $html, $panel);

        $this->assertNotEmpty($panel, 'Missing the [main-nav] panel with the nav links.');
        $this->assertMatchesRegularExpression('/\bmd:flex\b/', $panel[0], 'On desktop the panel must always be shown.');
        $this->assertMatchesRegularExpression('/\babsolute\b/', $panel[0], 'On mobile the panel must overlay, not push the content.');
        $this->assertMatchesRegularExpression('/\btop-full\b/', $panel[0], 'The panel must hang from the bottom edge of the header.');

        foreach (['Home', 'Map', 'Log in'] as $text) {
            $link = $this->navLink($html, $text);

            $this->assertMatchesRegularExpression('/\bpy-3\b/', $link, "Link [{$text}] has no touch height on mobile.");
            $this->assertMatchesRegularExpression('/\bmd:py-0\b/', $link, "Link [{$text}] must return to its compact height on desktop.");
        }

        // The pill keeps its desktop padding (py-1), not the py-0 of the links.
        $pill = $this->navLink($html, 'Register');

        $this->assertMatchesRegularExpression('/\bpy-3\b/', $pill, 'The [Register] pill has no touch height on mobile.');
        $this->assertMatchesRegularExpression('/\bmd:w-auto\b/', $pill, 'The pill must shrink to its content on desktop.');
    }

    public function test_invalid_registration_announces_the_email_error(): void
    {
        $response = $this->from('/register')
            ->followingRedirects()
            ->post('/register', $this->validRegistration(['email' => 'not-an-email']));

        $response->assertOk();

        preg_match('/<p\b[^>]*\bid="email-error"[^>]*>/', (string) $response->getContent(), $container);

        $this->assertNotEmpty($container, 'Missing the email error container.');
        $this->assertStringContainsString('role="alert"', $container[0]);
    }

    public function test_navigation_links_show_a_keyboard_focus_ring(): void
    {
        $guestNav = $this->navHtml('/');

        foreach (['MAP·OUTAGES', 'Map', 'Log in', 'Register'] as $text) {
            $this->assertStringContainsString(
                'focus-visible:outline-accent',
                $this->navLink($guestNav, $text),
                "Link [{$text}] shows no focus ring.",
            );
        }

        $authNav = $this->navHtml('/', User::factory()->make());

        foreach (['MAP·OUTAGES', 'Map', 'My reports'] as $text) {
            $this->assertStringContainsString(
                'focus-visible:outline-accent',
                $this->navLink($authNav, $text),
                "Link [{$text}] shows no focus ring.",
            );
        }

        preg_match('/<button\b[^>]*>\s*Log out\s*<\/button>/', $authNav, $salir);

        $this->assertNotEmpty($salir, 'Missing the [Log out] button in the nav.');
        $this->assertStringContainsString('focus-visible:outline-accent', $salir[0]);
    }

    private function navHtml(string $path, ?User $user = null): string
    {
        if ($user !== null) {
            $this->actingAs($user);
        }

        $html = (string) $this->get($path)->assertOk()->getContent();

        preg_match('/<nav\b[^>]*>(.*?)<\/nav>/s', $html, $nav);

        $this->assertNotEmpty($nav, 'The page does not render the layout nav.');

        return $nav[0];
    }

    private function navLink(string $nav, string $text): string
    {
        preg_match('/<a\b[^>]*>\s*'.preg_quote($text, '/').'\s*<\/a>/u', $nav, $link);

        $this->assertNotEmpty($link, "Missing the link [{$text}] in the nav.");

        return $link[0];
    }

    private function navLogo(string $nav): string
    {
        preg_match('/<a\b[^>]*>\s*MAP·OUTAGES\s*<\/a>/u', $nav, $logo);

        $this->assertNotEmpty($logo, 'Missing the [MAP·OUTAGES] logo in the nav.');

        return $logo[0];
    }

    public static function authPages(): array
    {
        return [
            'login' => ['/login'],
            'register' => ['/register'],
        ];
    }
}
