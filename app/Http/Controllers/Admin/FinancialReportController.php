<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Http\Requests\Admin\FinancialReportRequest;
use App\Models\User;
use App\Services\Generations\FinancialReport;
use App\Services\Pixelforge\UsageReportRepository;
use App\Services\Pixelforge\UsageReportUnavailable;
use Inertia\Inertia;
use Inertia\Response;

class FinancialReportController extends Controller
{
    public function index(FinancialReportRequest $request, UsageReportRepository $usageReports, FinancialReport $report): Response
    {
        $endDate = $request->safe()->string('end_date')->toString();
        $startDate = $request->safe()->string('start_date')->toString();
        $userId = $request->integer('user_id') ?: null;
        $usage = [
            'available' => true,
            'warning' => null,
            'environment' => config('app.env'),
        ];
        $usagePayload = null;

        try {
            $usagePayload = $usageReports->forRange($startDate, $endDate);
        } catch (UsageReportUnavailable $exception) {
            $usage['available'] = false;
            $usage['warning'] = $exception->getMessage();
        }

        return Inertia::render('admin/FinancialReport', [
            ...$report->build($startDate, $endDate, $userId, $usagePayload),
            'filters' => [
                'start_date' => $startDate,
                'end_date' => $endDate,
                'user_id' => $userId,
            ],
            'users' => User::query()
                ->orderBy('name')
                ->orderBy('id')
                ->get(['id', 'name', 'email'])
                ->map(fn (User $user): array => [
                    'id' => $user->id,
                    'name' => $user->name,
                    'email' => $user->email,
                ])
                ->all(),
            'usage' => $usage,
        ]);
    }
}
