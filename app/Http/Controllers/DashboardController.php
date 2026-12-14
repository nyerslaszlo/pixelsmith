<?php

namespace App\Http\Controllers;

use App\Http\Resources\GenerationResource;
use App\Models\Generation;
use App\Services\Credits\CreditBalanceService;
use Illuminate\Http\Request;
use Inertia\Inertia;
use Inertia\Response;

class DashboardController extends Controller
{
    /** Recent generations shown on the landing page. */
    private const int RECENT_GENERATIONS_LIMIT = 5;

    public function __invoke(Request $request, CreditBalanceService $creditBalances): Response
    {
        $recentGenerations = Generation::query()
            ->whereBelongsTo($request->user())
            ->with(['latestBackgroundJob', 'retryOf', 'creditReservation'])
            ->orderByDesc('created_at')
            ->orderByDesc('id')
            ->limit(self::RECENT_GENERATIONS_LIMIT)
            ->get()
            ->map(fn (Generation $generation): array => GenerationResource::make($generation)->resolve())
            ->all();

        return Inertia::render('Dashboard', [
            'recentGenerations' => $recentGenerations,
            'creditBalance' => $creditBalances->forUser($request->user())->toArray(),
            'creditPack' => $creditBalances->pack(),
        ]);
    }
}
