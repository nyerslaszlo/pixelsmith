<?php

namespace App\Http\Controllers;

use App\Http\Requests\StoreCreditPurchaseRequest;
use App\Services\Credits\CreditBalanceService;
use Illuminate\Http\RedirectResponse;
use Inertia\Inertia;

class CreditPurchaseController extends Controller
{
    public function store(StoreCreditPurchaseRequest $request, CreditBalanceService $creditBalances): RedirectResponse
    {
        /** @var array{idempotency_uuid: string} $input */
        $input = $request->validated();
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
