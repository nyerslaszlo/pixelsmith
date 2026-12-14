<?php

namespace App\Http\Controllers;

use App\Events\GenerationUpdatedEvent;
use App\Http\Resources\GenerationResource;
use App\Models\Generation;
use App\Services\Credits\CreditBalanceService;
use App\Services\Generations\GenerationFormOptions;
use Illuminate\Broadcasting\PrivateChannel;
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
        $user = $request->user();
        $generationsChannel = new PrivateChannel('users.'.$user->id.'.generations');

        return Inertia::render('Dashboard', [
            'generations' => Inertia::live(
                fn () => Generation::query()
                    ->whereBelongsTo($user)
                    ->with(['latestBackgroundJob', 'retryOf', 'creditReservation'])
                    ->orderByDesc('created_at')
                    ->orderByDesc('id')
                    ->paginate(self::GENERATIONS_PER_PAGE)
                    ->through(fn (Generation $generation): array => GenerationResource::make($generation)->resolve()),
                on: GenerationUpdatedEvent::class,
                channel: $generationsChannel,
            ),
            ...$options->toArray(),
            'creditBalance' => Inertia::live(
                fn () => $creditBalances->forUser($user)->toArray(),
                on: GenerationUpdatedEvent::class,
                channel: $generationsChannel,
            ),
            'creditPack' => $creditBalances->pack(),
        ]);
    }
}
