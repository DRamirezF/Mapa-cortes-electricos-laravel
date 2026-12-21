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
        $response->assertSee('Volver al inicio');
    }

    /**
     * El formulario de login declara solo las reglas que el navegador puede
     * comprobar solo (required, type) y un contenedor de error de cliente por
     * campo, oculto por defecto. La contraseña NO lleva minlength: una cuenta
     * antigua podría tener una clave más corta y quedaría bloqueada.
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
            $this->assertArrayHasKey($field, $inputs, "Falta el campo [{$field}].");
            $this->assertMatchesRegularExpression('/\brequired\b/', $inputs[$field], "El campo [{$field}] debe ser obligatorio.");

            preg_match('/<p\b[^>]*\bdata-client-error="'.$field.'"[^>]*>/', $html, $container);

            $this->assertNotEmpty($container, "Falta el contenedor de error de cliente de [{$field}].");
            $this->assertMatchesRegularExpression('/\bhidden\b/', $container[0], "El error de cliente de [{$field}] debe empezar oculto.");
        }

        $this->assertMatchesRegularExpression('/\btype="email"/', $inputs['email']);

        // Deliberadamente menos que en el registro: sin minlength, una cuenta
        // vieja con una clave más corta debe poder entrar.
        $this->assertDoesNotMatchRegularExpression('/\bminlength=/', $inputs['password']);

        preg_match('/<button\b[^>]*\btype="submit"[^>]*>/', $html, $button);

        $this->assertNotEmpty($button);
        // El atributo disabled, no las variantes de clase "disabled:*".
        $this->assertDoesNotMatchRegularExpression('/\sdisabled(?!:)/', $button[0], 'El botón debe venir activo en el HTML.');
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

        // El botón de envío se deshabilita con JS hasta que los campos tengan valor.
        $response->assertSee('data-required-form', false);

        // Both password fields ask the browser not to autofill an old one.
        $this->assertSame(2, substr_count((string) $response->getContent(), 'autocomplete="new-password"'));
        $this->assertSame(2, substr_count((string) $response->getContent(), 'type="password"'));

        $response->assertSee('<button type="submit"', false);
        $response->assertSee('href="'.route('login').'"', false);
        $response->assertSee('Volver al inicio');
    }

    /**
     * El formulario de registro declara las reglas que el navegador puede
     * comprobar solo (required, type, minlength) y un contenedor de error de
     * cliente por campo, oculto por defecto. El botón NO lleva disabled en el
     * HTML: desactivarlo es una mejora progresiva de JS.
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
            $this->assertArrayHasKey($field, $inputs, "Falta el campo [{$field}].");
            $this->assertMatchesRegularExpression('/\brequired\b/', $inputs[$field], "El campo [{$field}] debe ser obligatorio.");

            preg_match('/<p\b[^>]*\bdata-client-error="'.$field.'"[^>]*>/', $html, $container);

            $this->assertNotEmpty($container, "Falta el contenedor de error de cliente de [{$field}].");
            $this->assertMatchesRegularExpression('/\bhidden\b/', $container[0], "El error de cliente de [{$field}] debe empezar oculto.");
        }

        $this->assertMatchesRegularExpression('/\btype="email"/', $inputs['email']);

        foreach (['password', 'password_confirmation'] as $field) {
            $this->assertMatchesRegularExpression('/\bminlength="8"/', $inputs[$field]);
        }

        preg_match('/<button\b[^>]*\btype="submit"[^>]*>/', $html, $button);

        $this->assertNotEmpty($button);
        // El atributo disabled, no las variantes de clase "disabled:*".
        $this->assertDoesNotMatchRegularExpression('/\sdisabled(?!:)/', $button[0], 'El botón debe venir activo en el HTML.');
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
        $response->assertSee('La confirmación del campo contraseña no coincide.');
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
        $this->get('/login')->assertOk()->assertSee('<title>Iniciar sesión · '.$site.'</title>', false);
        $this->get('/register')->assertOk()->assertSee('<title>Crear cuenta · '.$site.'</title>', false);
        $this->view('errors.419')->assertSee('<title>Sesión expirada · '.$site.'</title>', false);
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
        // El login no valida la longitud (cuentas viejas podrían tener claves cortas):
        // no debe mostrar una regla que no aplica.
        $login->assertDontSee('Mínimo 8 caracteres', false);

        $register = $this->get('/register');

        $register->assertOk();
        $register->assertSee('data-password-toggle="password"', false);
        $register->assertSee('data-password-toggle="password_confirmation"', false);
        $register->assertSee('Mínimo 8 caracteres', false);
    }

    public function test_layout_centers_its_content_only_with_the_centered_prop(): void
    {
        // Se mira solo el <main>: el nav puede usar "justify-center" por su cuenta.
        $main = function (string $html): string {
            preg_match('/<main\b[^>]*>/', $html, $match);

            return $match[0] ?? '';
        };

        $plain = $main((string) $this->blade('<x-layouts.app><p>hola</p></x-layouts.app>'));
        $this->assertStringNotContainsString('justify-center', $plain);

        $centered = $main((string) $this->blade('<x-layouts.app :centered="true"><p>hola</p></x-layouts.app>'));
        $this->assertStringContainsString('justify-center', $centered);
    }

    public function test_login_page_marks_iniciar_sesion_as_the_current_link(): void
    {
        $nav = $this->navHtml('/login');

        $this->assertStringContainsString('aria-current="page"', $this->navLink($nav, 'Iniciar sesión'));
        $this->assertStringNotContainsString('aria-current', $this->navLink($nav, 'Crear cuenta'));
        $this->assertStringNotContainsString('aria-current', $this->navLogo($nav));
    }

    public function test_register_page_marks_crear_cuenta_as_the_current_link(): void
    {
        $nav = $this->navHtml('/register');

        $this->assertStringContainsString('aria-current="page"', $this->navLink($nav, 'Crear cuenta'));
        $this->assertStringNotContainsString('aria-current', $this->navLink($nav, 'Iniciar sesión'));
        $this->assertStringNotContainsString('aria-current', $this->navLogo($nav));
    }

    public function test_home_marks_the_inicio_link_as_the_current_link(): void
    {
        $nav = $this->navHtml('/');

        $this->assertStringContainsString('aria-current="page"', $this->navLink($nav, 'Inicio'));
        $this->assertStringNotContainsString('aria-current', $this->navLogo($nav));
    }

    public function test_login_submit_button_says_iniciar_sesion(): void
    {
        $html = (string) $this->get('/login')->assertOk()->getContent();

        preg_match('/<button\b[^>]*\btype="submit"[^>]*>\s*Iniciar sesión\s*<\/button>/u', $html, $submit);

        $this->assertNotEmpty($submit, 'El botón de envío del login debe decir [Iniciar sesión].');
    }

    /**
     * El estado "Enviando…" lo pone app.js al enviar: el HTML servido mantiene
     * el botón activo y con su texto, así sin JS el formulario funciona igual.
     */
    public function test_submit_buttons_keep_their_label_and_stay_active_in_the_html(): void
    {
        foreach (['/login' => 'Iniciar sesión', '/register' => 'Crear cuenta'] as $path => $label) {
            $html = (string) $this->get($path)->assertOk()->getContent();

            $this->assertStringNotContainsString('Enviando…', $html, "El estado de envío no debe venir impreso en [{$path}].");

            preg_match('/<button\b[^>]*\btype="submit"[^>]*>\s*'.preg_quote($label, '/').'\s*<\/button>/u', $html, $button);

            $this->assertNotEmpty($button, "El botón de envío de [{$path}] debe decir [{$label}].");
            // El atributo disabled, no las variantes de clase "disabled:*".
            $this->assertDoesNotMatchRegularExpression('/\sdisabled(?!:)/', $button[0], "El botón de [{$path}] debe venir activo en el HTML.");
        }
    }

    public function test_guest_nav_separates_iniciar_sesion_from_crear_cuenta(): void
    {
        $nav = $this->navHtml('/');

        // En móvil el separador es horizontal (los enlaces se apilan);
        // desde md vuelve a ser la barra vertical entre ambos enlaces.
        $this->assertStringContainsString('<span aria-hidden="true" class="h-px w-full bg-border md:h-3 md:w-px"></span>', $nav);
    }

    public function test_guest_nav_styles_crear_cuenta_as_a_soft_accent_action(): void
    {
        $link = $this->navLink($this->navHtml('/'), 'Crear cuenta');

        $this->assertStringContainsString('bg-accent-soft', $link);
        $this->assertStringContainsString('border-accent', $link);
        // En móvil la pastilla ocupa el ancho del panel; en escritorio, su contenido.
        $this->assertStringContainsString('w-full', $link);
        $this->assertStringContainsString('justify-center', $link);
        $this->assertStringContainsString('md:w-auto', $link);
    }

    /**
     * El menú móvil es un botón que controla el panel de enlaces: aria-expanded
     * dice si está abierto y aria-controls apunta al panel. Lo alterna el JS de
     * app.js; en escritorio el panel se muestra igual desde el breakpoint md.
     */
    public function test_mobile_nav_toggle_controls_the_links_panel(): void
    {
        $html = (string) $this->get('/')->assertOk()->getContent();

        preg_match('/<button\b[^>]*\bid="nav-toggle"[^>]*>/', $html, $button);

        $this->assertNotEmpty($button, 'Falta el botón [nav-toggle] del menú móvil.');
        $this->assertMatchesRegularExpression('/\btype="button"/', $button[0], 'El botón del menú no debe enviar el formulario.');
        $this->assertMatchesRegularExpression('/\baria-expanded="false"/', $button[0], 'El menú debe empezar cerrado.');
        $this->assertMatchesRegularExpression('/\baria-controls="main-nav"/', $button[0], 'El botón debe declarar qué panel controla.');
        $this->assertMatchesRegularExpression('/\baria-label="Abrir menú"/', $button[0], 'El botón necesita un nombre accesible.');

        preg_match('/<div\b[^>]*\bid="main-nav"[^>]*>/', $html, $panel);

        $this->assertNotEmpty($panel, 'Falta el panel [main-nav] con los enlaces del nav.');
    }

    /**
     * El panel móvil se superpone al contenido: el header lo ancla (relative)
     * y el panel sale del flujo (absolute top-full), así abrirlo no empuja la
     * página; desde md vuelve al flujo (md:static). Cada enlace mide 44 px de
     * alto táctil (py-3) en móvil y vuelve a su alto compacto en escritorio.
     */
    public function test_mobile_nav_panel_overlays_the_content_with_touch_friendly_links(): void
    {
        $html = (string) $this->get('/')->assertOk()->getContent();

        preg_match('/<header\b[^>]*>/', $html, $header);

        $this->assertNotEmpty($header, 'Falta el header del layout.');
        $this->assertMatchesRegularExpression('/\brelative\b/', $header[0], 'El header debe anclar el panel superpuesto.');

        preg_match('/<div\b[^>]*\bid="main-nav"[^>]*>/', $html, $panel);

        $this->assertNotEmpty($panel, 'Falta el panel [main-nav] con los enlaces del nav.');
        $this->assertMatchesRegularExpression('/\bmd:flex\b/', $panel[0], 'En escritorio el panel debe mostrarse siempre.');
        $this->assertMatchesRegularExpression('/\babsolute\b/', $panel[0], 'En móvil el panel debe superponerse, no empujar el contenido.');
        $this->assertMatchesRegularExpression('/\btop-full\b/', $panel[0], 'El panel debe colgar del borde inferior del header.');

        foreach (['Inicio', 'Mapa', 'Iniciar sesión'] as $text) {
            $link = $this->navLink($html, $text);

            $this->assertMatchesRegularExpression('/\bpy-3\b/', $link, "El enlace [{$text}] no tiene altura táctil en móvil.");
            $this->assertMatchesRegularExpression('/\bmd:py-0\b/', $link, "El enlace [{$text}] debe volver a su alto compacto en escritorio.");
        }

        // La pastilla conserva su padding de escritorio (py-1), no el py-0 de los enlaces.
        $pill = $this->navLink($html, 'Crear cuenta');

        $this->assertMatchesRegularExpression('/\bpy-3\b/', $pill, 'La pastilla [Crear cuenta] no tiene altura táctil en móvil.');
        $this->assertMatchesRegularExpression('/\bmd:w-auto\b/', $pill, 'La pastilla debe encogerse a su contenido en escritorio.');
    }

    public function test_invalid_registration_announces_the_email_error(): void
    {
        $response = $this->from('/register')
            ->followingRedirects()
            ->post('/register', $this->validRegistration(['email' => 'no-es-un-email']));

        $response->assertOk();

        preg_match('/<p\b[^>]*\bid="email-error"[^>]*>/', (string) $response->getContent(), $container);

        $this->assertNotEmpty($container, 'Falta el contenedor de error del email.');
        $this->assertStringContainsString('role="alert"', $container[0]);
    }

    public function test_navigation_links_show_a_keyboard_focus_ring(): void
    {
        $guestNav = $this->navHtml('/');

        foreach (['MAPA·CORTES', 'Mapa', 'Iniciar sesión', 'Crear cuenta'] as $text) {
            $this->assertStringContainsString(
                'focus-visible:outline-accent',
                $this->navLink($guestNav, $text),
                "El enlace [{$text}] no muestra anillo de foco.",
            );
        }

        $authNav = $this->navHtml('/', User::factory()->make());

        foreach (['MAPA·CORTES', 'Mapa', 'Mis reportes'] as $text) {
            $this->assertStringContainsString(
                'focus-visible:outline-accent',
                $this->navLink($authNav, $text),
                "El enlace [{$text}] no muestra anillo de foco.",
            );
        }

        preg_match('/<button\b[^>]*>\s*Salir\s*<\/button>/', $authNav, $salir);

        $this->assertNotEmpty($salir, 'Falta el botón [Salir] en el nav.');
        $this->assertStringContainsString('focus-visible:outline-accent', $salir[0]);
    }

    private function navHtml(string $path, ?User $user = null): string
    {
        if ($user !== null) {
            $this->actingAs($user);
        }

        $html = (string) $this->get($path)->assertOk()->getContent();

        preg_match('/<nav\b[^>]*>(.*?)<\/nav>/s', $html, $nav);

        $this->assertNotEmpty($nav, 'La página no renderiza el nav del layout.');

        return $nav[0];
    }

    private function navLink(string $nav, string $text): string
    {
        preg_match('/<a\b[^>]*>\s*'.preg_quote($text, '/').'\s*<\/a>/u', $nav, $link);

        $this->assertNotEmpty($link, "Falta el enlace [{$text}] en el nav.");

        return $link[0];
    }

    private function navLogo(string $nav): string
    {
        preg_match('/<a\b[^>]*>\s*MAPA·CORTES\s*<\/a>/u', $nav, $logo);

        $this->assertNotEmpty($logo, 'Falta el logo [MAPA·CORTES] en el nav.');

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
