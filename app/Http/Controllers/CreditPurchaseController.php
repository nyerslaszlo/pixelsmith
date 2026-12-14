<?php

namespace App\Http\Controllers;

use App\Credits\CreditBalanceService;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Inertia\Inertia;

class CreditPurchaseController extends Controller
{
    public function store(Request $request, CreditBalanceService $creditBalances): RedirectResponse
    {
        /** @var array{idempotency_uuid: string} $input */
        $input = $request->validate([
            'idempotency_uuid' => ['required', 'uuid'],
        ]);
        $purchase = $creditBalances->purchase($request->user(), $input['idempotency_uuid']);
        $entry = $purchase['entry'];

        Inertia::flash([
            'creditPurchase' => [
                'id' => $entry->id,
                'idempotency_uuid' => $entry->idempotency_uuid,
                'amount' => $entry->amount,
                'purchased_at' => $entry->created_at->toISOString(),
                'duplicate' => $purchase['duplicate'],
            ],
            'toast' => [
                'type' => 'success',
                'message' => $purchase['duplicate']
                    ? __('This credit purchase was already added to your balance.')
                    : __('Your credits are ready to use.'),
            ],
        ]);

        return back();
    }
}
