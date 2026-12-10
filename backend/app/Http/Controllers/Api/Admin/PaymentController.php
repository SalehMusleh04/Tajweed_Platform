<?php

namespace App\Http\Controllers\Api\Admin;

use App\Http\Controllers\Controller;
use App\Http\Requests\Api\Admin\Payment\IndexPaymentRequest;
use App\Models\Payment;
use App\Services\PaymentService;


class PaymentController extends Controller
{
    private PaymentService $paymentService;

    public function __construct(PaymentService $paymentService)
    {
        $this->paymentService = $paymentService;
    }

     public function index(IndexPaymentRequest $request)
    {
        $query = Payment::with([
            'payer:id,first_name,last_name,email',
            'plan:id,name',
            'subscription:id,status,credits_total,credits_reserved,credits_used',
        ]);

        if ($request->filled('status')) {
            $query->where('status', $request->status);
        }

        if ($request->filled('payer_id')) {
            $query->where('payer_id', $request->payer_id);
        }

        if ($request->filled('plan_id')) {
            $query->where('plan_id', $request->plan_id);
        }

        if ($request->filled('payment_provider')) {
            $query->where(
                'payment_provider',
                $request->payment_provider
            );
        }

        if ($request->filled('date_from')) {
            $query->whereDate(
                'created_at',
                '>=',
                $request->date_from
            );
        }

        if ($request->filled('date_to')) {
            $query->whereDate(
                'created_at',
                '<=',
                $request->date_to
            );
        }

        if ($request->filled('search')) {
            $search = $request->search;

            $query->where(function ($q) use ($search) {
                $q->where(
                    'transaction_reference',
                    'like',
                    "%{$search}%"
                )->orWhereHas('payer', function ($q) use ($search) {
                    $q->where(
                        'first_name',
                        'like',
                        "%{$search}%"
                    )->orWhere(
                        'last_name',
                        'like',
                        "%{$search}%"
                    )->orWhere(
                        'email',
                        'like',
                        "%{$search}%"
                    );
                });
            });
        }

        $payments = $query
            ->orderByDesc('created_at')
            ->get();

        return response()->json([
            'data' => $payments,
        ], 200);
    }

    public function show(Payment $payment)
    {
        $payment->load([
            'payer:id,first_name,last_name,email',
            'plan',
            'subscription',
        ]);

        return response()->json([
            'data' => $payment,
        ], 200);
    }

    public function refundEligibility(Payment $payment)
    {
        $result = $this->paymentService
            ->refundEligibility($payment);

        return response()->json([
            'data' => $result,
        ], 200);
    }


}
