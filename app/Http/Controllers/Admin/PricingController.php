<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Http\Requests\Admin\UpdateMarkupRequest;
use App\Models\ApplicationSetting;
use Illuminate\Http\RedirectResponse;
use Inertia\Inertia;
use Inertia\Response;

class PricingController extends Controller
{
    public function edit(): Response
    {
        $setting = ApplicationSetting::current();

        return Inertia::render('admin/Pricing', [
            'markupPercentage' => $setting->markup_percentage,
            'updatedAt' => $setting->updated_at?->toISOString(),
            'updatedBy' => $setting->updater?->name,
        ]);
    }

    public function update(UpdateMarkupRequest $request): RedirectResponse
    {
        ApplicationSetting::current()->update([
            'markup_percentage' => $request->safe()->string('markup_percentage')->toString(),
            'updated_by' => $request->user()->id,
        ]);

        Inertia::flash('toast', ['type' => 'success', 'message' => __('Global markup updated.')]);

        return to_route('admin.pricing.edit');
    }
}
