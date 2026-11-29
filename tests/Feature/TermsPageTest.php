<?php

namespace Tests\Feature;

use App\Http\Controllers\TermsController;
use App\Models\KeyReport;
use App\Models\User;
use App\Services\SellerProfileService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Inertia\Testing\AssertableInertia as Assert;
use Tests\TestCase;

class TermsPageTest extends TestCase
{
    use RefreshDatabase;

    public function test_a_guest_reads_the_terms_with_the_real_settings(): void
    {
        config([
            'services.service_fee.percent' => 5,
            'ggdeals.guarantee_days' => 14,
            'services.stripe.reservation_minutes' => 32,
        ]);

        $this->get('/cgv')
            ->assertOk()
            ->assertInertia(fn (Assert $page) => $page
                ->component('Terms/Show')
                ->where('version_date', TermsController::VERSION_DATE)
                ->where('service_fee_percent', 5)
                ->where('guarantee_days', 14)
                ->where('respond_within_hours', KeyReport::RESPOND_WITHIN_HOURS)
                ->where('reservation_minutes', 32)
                ->where('retention_months', SellerProfileService::RETENTION_MONTHS));
    }

    public function test_the_terms_follow_a_change_of_settings(): void
    {
        config([
            'services.service_fee.percent' => 7.5,
            'ggdeals.guarantee_days' => 30,
            'services.stripe.reservation_minutes' => 15,
        ]);

        $this->get(route('terms'))
            ->assertInertia(fn (Assert $page) => $page
                ->where('service_fee_percent', 7.5)
                ->where('guarantee_days', 30)
                ->where('reservation_minutes', 15));
    }

    public function test_a_signed_in_user_reads_them_too(): void
    {
        $this->actingAs(User::factory()->create())
            ->get('/cgv')
            ->assertOk()
            ->assertInertia(fn (Assert $page) => $page->component('Terms/Show'));
    }
}
