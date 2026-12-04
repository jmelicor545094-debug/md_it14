<?php

namespace Tests\Feature;

use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class AppearanceTest extends TestCase
{
    use RefreshDatabase;

    public function test_login_and_dashboard_apply_the_theme_before_styles_and_show_local_brand_assets(): void
    {
        $this->get('/login')->assertOk()->assertSeeInOrder(['localStorage.getItem','medcare.css'],false)
            ->assertSee('davao-medcare-mark.svg')->assertSee('alt="Davao MedCare Pharma OPC"',false);
        $this->actingAs(User::factory()->create())->get('/')->assertOk()
            ->assertSeeInOrder(['localStorage.getItem','medcare.css'],false)
            ->assertSee('class="brand-emblem"',false)->assertSee('rel="icon"',false)
            ->assertSee('aria-label="Color theme"',false);
        $this->get('/reports/stock')->assertOk()->assertSeeInOrder(['ledger-heading','davao-medcare-mark.svg','Davao MedCare Inventory System']);
    }
}
