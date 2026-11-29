<?php

namespace App\Http\Controllers;

use App\Models\KeyReport;
use App\Services\KeyReportService;
use App\Services\SellerProfileService;
use Inertia\Inertia;
use Inertia\Response;

class TermsController extends Controller
{
    /** Date de la version en vigueur, affichée en tête des CGV. */
    public const VERSION_DATE = '2026-11-29';

    /**
     * Conditions générales de vente, publiques. Les chiffres viennent de la
     * configuration : la page suit les réglages réels du site.
     */
    public function __invoke(KeyReportService $reports): Response
    {
        return Inertia::render('Terms/Show', [
            'version_date' => self::VERSION_DATE,
            'service_fee_percent' => (float) config('services.service_fee.percent'),
            'guarantee_days' => $reports->guaranteeDays(),
            'respond_within_hours' => KeyReport::RESPOND_WITHIN_HOURS,
            'reservation_minutes' => (int) config('services.stripe.reservation_minutes'),
            'retention_months' => SellerProfileService::RETENTION_MONTHS,
        ]);
    }
}
