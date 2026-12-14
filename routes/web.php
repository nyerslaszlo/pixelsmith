<?php

use App\Http\Controllers\Admin\FinancialReportController;
use App\Credits\CreditBalanceService;
use App\Http\Controllers\Admin\PricingController;
use App\Http\Controllers\CreditPurchaseController;
use App\Http\Controllers\GenerationController;
use App\Http\Controllers\GenerationQuoteController;
use App\Http\Controllers\GenerationRetryController;
use App\Http\Controllers\PixelforgeWebhookController;
use App\Http\Resources\GenerationResource;
use App\Models\Generation;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Route;
use Inertia\Inertia;

Route::inertia('/', 'Welcome')->name('home');
Route::post('webhooks/pixelforge', PixelforgeWebhookController::class)->name('webhooks.pixelforge');

Route::middleware(['auth', 'verified'])->group(function () {
    Route::get('dashboard', function (Request $request, CreditBalanceService $creditBalances) {
        $recentGenerations = Generation::query()
            ->whereBelongsTo($request->user())
            ->with(['latestBackgroundJob', 'retryOf', 'creditReservation'])
            ->orderByDesc('created_at')
            ->orderByDesc('id')
            ->limit(5)
            ->get()
            ->map(fn (Generation $generation): array => GenerationResource::make($generation)->resolve())
            ->all();

        return Inertia::render('Dashboard', [
            'recentGenerations' => $recentGenerations,
            'creditBalance' => $creditBalances->forUser($request->user())->toArray(),
            'creditPack' => $creditBalances->pack(),
        ]);
    })->name('dashboard');
    Route::post('credit-purchases', [CreditPurchaseController::class, 'store'])->name('credit-purchases.store');
    Route::get('generate', [GenerationController::class, 'create'])->name('generations.create');
    Route::post('generations', [GenerationController::class, 'store'])->name('generations.store');
    Route::get('generations', [GenerationController::class, 'index'])->name('generations.index');
    Route::get('generations/{generation}/retry', [GenerationRetryController::class, 'create'])->name('generations.retry.create');
    Route::post('generations/{generation}/retry', [GenerationRetryController::class, 'store'])->name('generations.retry.store');
    Route::get('generations/{generation}', [GenerationController::class, 'show'])->name('generations.show');
    Route::post('generations/quote', GenerationQuoteController::class)
        ->name('generations.quote')
        ->middleware('throttle:generation-quotes');
});

Route::middleware(['auth', 'verified', 'can:admin'])->prefix('admin')->name('admin.')->group(function () {
    Route::get('financial-report', [FinancialReportController::class, 'index'])->name('financial-report.index');
    Route::get('pricing', [PricingController::class, 'edit'])->name('pricing.edit');
    Route::patch('pricing', [PricingController::class, 'update'])->name('pricing.update');
});

require __DIR__.'/settings.php';
