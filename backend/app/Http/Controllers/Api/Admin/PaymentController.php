<?php

namespace App\Http\Controllers\Api\Admin;

use App\Http\Controllers\Controller;
use App\Http\Requests\Api\Admin\Payment\IndexPaymentRequest;
use App\Models\Payment;
use App\Services\PaymentService;
use App\Models\RefundRequest;
use Illuminate\Support\Facades\DB;
use Illuminate\Http\Request;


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
            ->orderByDesc('id')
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

    public function refundRequests()
    {
        return response()->json(['data' => RefundRequest::query()->latest('id')->get()]);
    }

    public function showRefundRequest(RefundRequest $refundRequest)
    {
        return response()->json(['data' => $refundRequest]);
    }

    public function updateRefundRequest(Request $request, RefundRequest $refundRequest)
    {
        $data = $request->validate(['status' => 'required|in:approved,rejected', 'decision_reason' => 'nullable|string|max:2000']);
        return response()->json(['data' => DB::transaction(function () use ($request, $refundRequest, $data) {
            $record = RefundRequest::query()->lockForUpdate()->findOrFail($refundRequest->id);
            abort_unless($record->status === 'pending', 409);
            $record->status = $data['status'];
            $record->processed_by = $request->user()->id;
            if (array_key_exists('decision_reason', $data)) {
                $record->decision_reason = $data['decision_reason'];
            }
            $record->save();
            return $record;
        })]);
    }


}
