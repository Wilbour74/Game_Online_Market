<?php

namespace App\Http\Controllers;

use App\Models\KeyReport;
use App\Services\KeyReportService;
use Inertia\Inertia;
use Inertia\Response;

class GuaranteeController extends Controller
{
    /**
     * Page Garantie, publique : ce qui est couvert, ce qui ne l'est pas, les délais.
     */
    public function __invoke(KeyReportService $reports): Response
    {
        return Inertia::render('Warranty/Show', [
            'guarantee_days' => $reports->guaranteeDays(),
            'respond_within_hours' => KeyReport::RESPOND_WITHIN_HOURS,
        ]);
    }
}
