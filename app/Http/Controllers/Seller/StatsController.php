<?php

namespace App\Http\Controllers\Seller;

use App\Http\Controllers\Controller;
use App\Http\Requests\PeriodRequest;
use App\Services\SalesStatistics;
use App\Services\SellerBalance;
use App\Services\SellerReputation;
use Inertia\Inertia;
use Inertia\Response;

class StatsController extends Controller
{
    public function __invoke(PeriodRequest $request, SalesStatistics $statistics, SellerReputation $reputation, SellerBalance $balance): Response
    {
        return Inertia::render('Seller/Stats', [
            ...$statistics->forSeller($request->user(), $request->period()),
            'reputation' => $reputation->forSellerSpace($request->user()),
            'balance' => $balance->forSeller($request->user()),
        ]);
    }
}
