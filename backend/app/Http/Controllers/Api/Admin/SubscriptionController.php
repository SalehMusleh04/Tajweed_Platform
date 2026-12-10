<?php

namespace App\Http\Controllers\Api\Admin;

use App\Http\Controllers\Controller;
use App\Http\Requests\Api\Admin\Subscription\IndexSubscriptionRequest;
use App\Models\Subscription;
use Illuminate\Http\Request;

class SubscriptionController extends Controller
{
    /**
     * Display a listing of the resource.
     */
    public function index(IndexSubscriptionRequest $request)
    {
        $query = Subscription::with([
            'owner:id,first_name,last_name,email',
            'plan:id,name',
        ]);

        if ($request->filled('status')) {
            $query->where('status', $request->status);
        }

        if ($request->filled('plan_id')) {
            $query->where('plan_id', $request->plan_id);
        }

        if ($request->filled('owner_id')) {
            $query->where('owner_id', $request->owner_id);
        }

        if ($request->filled('search')) {
            $search = $request->search;

            $query->whereHas('owner', function ($q) use ($search) {
                $q->where(function ($user) use ($search) {
                    $user->where('first_name', 'like', "%{$search}%")
                        ->orWhere('last_name', 'like', "%{$search}%")
                        ->orWhere('email', 'like', "%{$search}%");
                });
            });
        }

        $subscriptions = $query
            ->orderBy('created_at', 'desc')
            ->get();

        return response()->json([
            'data' => $subscriptions,
        ], 200);
    }


    /**
     * Store a newly created resource in storage.
     */
    public function store(Request $request)
    {
        //
    }

    /**
     * Display the specified resource.
     */
    public function show(Subscription $subscription)
    {
        $subscription->load([
            'owner:id,first_name,last_name,email',
            'plan:id,name',
            'payments:id,subscription_id,amount,currency,status,paid_at',
        ]);

        $subscription->loadCount('bookings');

        return response()->json([
            'data' => $subscription,
        ], 200);
    }

    /**
     * Update the specified resource in storage.
     */
    public function update(Request $request, string $id)
    {
        //
    }

    /**
     * Remove the specified resource from storage.
     */
    public function destroy(string $id)
    {
        //
    }
}
