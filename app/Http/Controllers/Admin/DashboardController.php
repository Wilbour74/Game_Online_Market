<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Http\Requests\PeriodRequest;
use App\Services\SalesStatistics;
use Inertia\Inertia;
use Inertia\Response;

class DashboardController extends Controller
{
    public function __invoke(PeriodRequest $request, SalesStatistics $statistics): Response
    {
        return Inertia::render('Admin/Dashboard', $statistics->forAdmin($request->period()));
    }
}
