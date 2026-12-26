<?php

namespace Tests\Feature;

use App\Support\StoreTheme;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Tests\TestCase;

class StoreThemeTest extends TestCase
{
    use RefreshDatabase;

    public function test_store_colours_are_rendered_on_the_catalog(): void
    {
        $this->set('brand_color', '#3b1b14');
        $this->set('accent_color', '#FBB731');

        $this->get('/toko')->assertOk()->assertSee('--brand:#3b1b14;--accent:#fbb731;--on-accent:#231815', false);
    }

    public function test_invalid_colours_fall_back_to_the_defaults(): void
    {
        $this->set('brand_color', 'red}</style><script>');

        $this->assertStringContainsString('--brand:'.StoreTheme::DEFAULT_BRAND.';', StoreTheme::cssVariables());
    }

    public function test_pale_brand_is_darkened_and_dark_accent_gets_white_text(): void
    {
        $this->set('brand_color', '#ffee88');
        $this->set('accent_color', '#101040');

        $css = StoreTheme::cssVariables();
        $this->assertStringNotContainsString('#ffee88', $css);
        $this->assertStringContainsString('--on-accent:#ffffff', $css);
    }

    public function test_theme_uses_saved_value_and_allows_only_known_previews(): void
    {
        $this->get('/toko')->assertSee('data-theme="ceria"', false);

        $this->set('theme', 'butik');
        $this->get('/toko')->assertSee('data-theme="butik"', false);
        $this->get('/toko?tema=minimal')->assertSee('data-theme="minimal"', false);
        $this->get('/toko?tema=malam')->assertSee('data-theme="malam"', false);
        $this->get('/toko?tema=%22onload')->assertSee('data-theme="butik"', false);
        $this->get('/toko?tema[]=malam')->assertSee('data-theme="butik"', false);
    }

    public function test_self_registration_applies_chosen_industry_preset(): void
    {
        $this->post('/register', [
            'name' => 'Toko Serba Ada',
            'slug' => 'toko-serba-ada',
            'email' => 'serba@example.test',
            'preset' => 'umum',
            'password' => 'rahasia-1234',
            'password_confirmation' => 'rahasia-1234',
            'terms' => '1',
        ])->assertRedirect('/admin');

        $this->get('/toko-serba-ada')
            ->assertOk()
            ->assertSee('data-theme="minimal"', false)
            ->assertSee('--brand:#1f3fbf', false);

        auth('admin')->logout();

        $this->post('/register', [
            'name' => 'Kopi Pagi',
            'slug' => 'kopi-pagi',
            'email' => 'kopi@example.test',
            'preset' => 'cafe',
            'password' => 'rahasia-1234',
            'password_confirmation' => 'rahasia-1234',
            'terms' => '1',
        ])->assertRedirect('/admin');

        $this->get('/kopi-pagi')
            ->assertOk()
            ->assertSee('data-theme="butik"', false)
            ->assertSee('--brand:#3b1b14', false);
    }

    private function set(string $key, string $value): void
    {
        DB::table('store_settings')->insert(['store_id' => 1, 'key' => $key, 'value' => $value]);
    }
}
