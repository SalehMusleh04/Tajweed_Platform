<?php

namespace App\Http\Controllers\Api\Admin;

use App\Http\Controllers\Controller;
use App\Models\User;
use App\Services\EarningsService;

class EarningsController extends Controller
{
    private EarningsService $earningsService;

    public function __construct(EarningsService $earningsService)
    {
        $this->earningsService = $earningsService;
    }

    public function index()
    {
        $earnings = $this->earningsService->calculate();

        return response()->json([
            'data' => $earnings,
        ], 200);
    }

    public function show(User $teacher)
    {
        abort_unless(
            $teacher->role === 'teacher',
            404,
            'Teacher not found'
        );

        $earnings = $this->earningsService->calculate(
            $teacher->id
        );

        return response()->json([
            'teacher' => [
                'id' => $teacher->id,
                'first_name' => $teacher->first_name,
                'last_name' => $teacher->last_name,
            ],
            'data' => $earnings,
        ], 200);
    }
}
