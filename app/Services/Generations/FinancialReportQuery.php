<?php

namespace App\Services\Generations;

use App\Enums\GenerationStatus;
use App\Models\Generation;
use Carbon\CarbonImmutable;
use Illuminate\Database\Eloquent\Collection;

final class FinancialReportQuery
{
    /**
     * @return Collection<int, Generation>
     */
    public function forRange(CarbonImmutable $rangeStart, CarbonImmutable $rangeEnd): Collection
    {
        return Generation::query()
            ->select([
                'id', 'uuid', 'user_id', 'status', 'usage', 'actual_user_charge',
                'actual_provider_cost', 'provider_completed_at', 'completed_at', 'provider_fingerprint',
            ])
            ->with(['user:id,name,email'])
            ->where('status', GenerationStatus::Succeeded)
            ->where(function ($query) use ($rangeStart, $rangeEnd): void {
                $query
                    ->whereRaw('COALESCE(provider_completed_at, completed_at) >= ? AND COALESCE(provider_completed_at, completed_at) < ?', [
                        $rangeStart,
                        $rangeEnd->addDay(),
                    ])
                    ->orWhere(function ($query): void {
                        $query->whereNull('provider_completed_at')->whereNull('completed_at');
                    });
            })
            ->orderBy('id')
            ->get();
    }
}
