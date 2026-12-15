<?php

namespace App\Http\Controllers\Api\Auth;

use App\Http\Controllers\Controller;
use App\Models\Booking;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\RateLimiter;

class SafetyReportController extends Controller
{
    public function store(Request $request)
    {
        $student = $request->attributes->get('effective_child') ?? $request->user();
        abort_unless($student->role === 'student', 403);
        $fields = $request->validate([
            'category' => 'required|in:conduct,lesson,safety',
            'description' => 'required|string|max:4000',
            'booking_id' => 'nullable|integer|min:1',
        ]);
        if (!empty($fields['booking_id'])) {
            abort_unless(Booking::where('student_id', $student->id)->whereKey($fields['booking_id'])->exists(), 404);
        }

        $id = RateLimiter::attempt('safety-report:'.$student->id, 8, fn () => DB::table('safety_reports')->insertGetId([
            ...$fields, 'student_id' => $student->id, 'created_at' => now(),
        ]), 600);
        abort_if($id === false, 429, 'جرّب إرسال البلاغ بعد قليل.');
        return response()->json(['data' => ['reference' => $id]], 201);
    }

    public function index(Request $request)
    {
        $this->authorizeSupport($request);
        return response()->json(DB::table('safety_reports')->select('id', 'category', 'created_at')->latest('id')->paginate(20))
            ->header('Cache-Control', 'private, no-store');
    }

    public function show(Request $request, int $report)
    {
        $this->authorizeSupport($request);
        $record = DB::table('safety_reports')->find($report);
        abort_unless($record, 404);
        return response()->json(['data' => $record])->header('Cache-Control', 'private, no-store');
    }

    private function authorizeSupport(Request $request): void
    {
        abort_unless($request->user()->canReviewSafetyReports(), 403);
    }
}
