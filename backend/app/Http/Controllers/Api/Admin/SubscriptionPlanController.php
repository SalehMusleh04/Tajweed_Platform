<?php

namespace App\Http\Controllers\Api\Admin;

use App\Http\Controllers\Controller;
use App\Http\Requests\Api\Admin\SubscriptionPlan\StoreSubscriptionPlanRequest;
use App\Http\Requests\Api\Admin\SubscriptionPlan\UpdateSubscriptionPlanRequest;
use App\Models\SubscriptionPlan;
use Illuminate\Http\Request;

class SubscriptionPlanController extends Controller
{
    /**
     * Display a listing of the resource.
     */
    public function index(Request $request)
    {
        $request->validate([
            'is_active' => 'sometimes|required|boolean',
            'duration_months' => 'sometimes|required|integer|in:1,3,6,12',
        ]);

        $query = SubscriptionPlan::withCount('subscriptions');

        if ($request->filled('is_active')) {
            $query->where('is_active', $request->boolean('is_active'));
        }

        if ($request->filled('duration_months')) {
            $query->where('duration_months', $request->duration_months);
        }

        $plans = $query->orderByDesc('id')->get();

        return response()->json([
            'data' => $plans,
        ], 200);
    }


    /**
     * Store a newly created resource in storage.
     */
    public function store(StoreSubscriptionPlanRequest $request)
    {
        $attributes = $request->validated();
        $attributes['name'] = SubscriptionPlan::canonicalNameForDuration((int) $attributes['duration_months']);
        $plan = SubscriptionPlan::create($attributes);

        return response()->json([
            'message' => 'Subscription plan created successfully',
            'data' => $plan,
        ], 201);
    }

    /**
     * Display the specified resource.
     */
    public function show(SubscriptionPlan $plan)
    {
        $plan->loadCount([
            'subscriptions',
            'payments',
        ]);

        return response()->json([
            'data' => $plan,
        ], 200);
    }

    /**
     * Update the specified resource in storage.
     */
    public function update(
    UpdateSubscriptionPlanRequest $request,
    SubscriptionPlan $plan
) {
    $attributes = $request->validated();
    $duration = (int) ($attributes['duration_months'] ?? $plan->duration_months);
    if (($attributes['is_active'] ?? false) && ! in_array($duration, [1, 3, 6], true)) {
        return response()->json([
            'message' => 'The given data was invalid.',
            'errors' => ['duration_months' => ['Only 1, 3, or 6 month plans are available.']],
        ], 422);
    }

    $attributes['name'] = SubscriptionPlan::canonicalNameForDuration($duration) ?? $plan->name;

    $plan->update($attributes);

    return response()->json([
        'message' => 'Subscription plan updated successfully',
        'data' => $plan,
    ], 200);
}

    /**
     * Remove the specified resource from storage.
     */
    public function destroy(SubscriptionPlan $plan)
    {
        if (
            $plan->subscriptions()->exists()
            || $plan->payments()->exists()
        ) {
            return response()->json([
                'message' => 'Cannot delete a plan associated with subscriptions or payments',
            ], 409);
        }

        $plan->delete();

        return response()->noContent();
    }

}
