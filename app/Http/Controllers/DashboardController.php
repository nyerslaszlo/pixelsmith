<?php

namespace App\Http\Controllers;

use App\Http\Resources\GenerationResource;
use App\Models\Generation;
use App\Services\Credits\CreditBalanceService;
use App\Services\Generations\GenerationFormOptions;
use Illuminate\Http\Request;
use Inertia\Inertia;
use Inertia\Response;

class DashboardController extends Controller
{
    /** Generations shown per page in the studio gallery. */
    private const int GENERATIONS_PER_PAGE = 24;

    public function __invoke(
        Request $request,
        CreditBalanceService $creditBalances,
        GenerationFormOptions $options,
    ): Response {
        $generations = Generation::query()
            ->whereBelongsTo($request->user())
            ->with(['latestBackgroundJob', 'retryOf', 'creditReservation'])
            ->orderByDesc('created_at')
            ->orderByDesc('id')
            ->paginate(self::GENERATIONS_PER_PAGE)
            ->through(fn (Generation $generation): array => GenerationResource::make($generation)->resolve());

        return Inertia::render('Dashboard', [
            'generations' => $generations,
            ...$options->toArray(),
            'creditBalance' => $creditBalances->forUser($request->user())->toArray(),
            'creditPack' => $creditBalances->pack(),
        ]);
    }
}
