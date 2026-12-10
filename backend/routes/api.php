<?php


use App\Http\Controllers\Api\Admin\BookingController;
use App\Http\Controllers\Api\Admin\DashboardController;
use App\Http\Controllers\Api\Admin\EarningsController;
use App\Http\Controllers\Api\Admin\LessonController;
use App\Http\Controllers\Api\Admin\PaymentController;
use App\Http\Controllers\Api\Admin\ReviewController;
use App\Http\Controllers\Api\Admin\StudentController;
use App\Http\Controllers\Api\Admin\SubscriptionController;
use App\Http\Controllers\Api\Admin\SubscriptionPlanController;
use App\Http\Controllers\Api\Admin\TeacherController;
use App\Http\Controllers\Api\Admin\TopicController;
use App\Http\Controllers\Api\Admin\UserController;
use App\Http\Controllers\Api\Auth\AdminAuthController;
use App\Http\Controllers\Api\Auth\PublicAccountController;
use App\Http\Controllers\Api\Teacher\AvailabilityController;
use App\Http\Controllers\Api\Teacher\BookingController as TeacherBookingController;
use App\Http\Controllers\Api\Teacher\DashboardController as TeacherDashboardController;
use App\Http\Controllers\Api\Teacher\LessonController as TeacherLessonController;
use App\Http\Middleware\EnsureTeacher;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Route;

Route::get('/user', function (Request $request) {
    return $request->user();
})->middleware('auth:sanctum');

Route::prefix('account')->group(function () {
    Route::post('register', [PublicAccountController::class, 'register'])->middleware('throttle:5,1,account-register');
    Route::post('login', [PublicAccountController::class, 'login'])->middleware('throttle:5,1,account-login');
    Route::middleware(['auth:web', 'account_active'])->group(function () {
        Route::get('me', [PublicAccountController::class, 'me']);
        Route::post('logout', [AdminAuthController::class, 'logout']);
        Route::get('children', [PublicAccountController::class, 'children']);
        Route::post('children', [PublicAccountController::class, 'storeChild'])->middleware('throttle:5,1,account-children');
        Route::post('qualifications', [PublicAccountController::class, 'submitQualifications'])->middleware('throttle:5,1,account-qualifications');
    });
});

Route::prefix('teacher')->middleware(['auth:web', 'account_active', EnsureTeacher::class])->group(function () {
    Route::get('me', [TeacherDashboardController::class, 'me']);
    Route::get('dashboard', [TeacherDashboardController::class, 'index']);
    Route::get('dashboard/financial', [TeacherDashboardController::class, 'financial']);
    Route::get('dashboard/calendar', [TeacherDashboardController::class, 'calendar']);
    Route::get('topics', [TeacherLessonController::class, 'topics']);
    Route::get('lessons', [TeacherLessonController::class, 'index']);
    Route::post('lessons', [TeacherLessonController::class, 'store']);
    Route::get('lessons/{lesson}', [TeacherLessonController::class, 'show'])->whereNumber('lesson');
    Route::patch('lessons/{lesson}', [TeacherLessonController::class, 'update'])->whereNumber('lesson');
    Route::patch('lessons/{lesson}/activation', [TeacherLessonController::class, 'activation'])->whereNumber('lesson');
    Route::post('lessons/{lesson}/resubmit', [TeacherLessonController::class, 'resubmit'])->whereNumber('lesson');
    Route::get('availability', [AvailabilityController::class, 'index']);
    Route::post('availability', [AvailabilityController::class, 'store']);
    Route::patch('availability/{period}', [AvailabilityController::class, 'update'])->whereNumber('period');
    Route::delete('availability/{period}', [AvailabilityController::class, 'destroy'])->whereNumber('period');
    Route::get('bookings', [TeacherBookingController::class, 'index']);
    Route::get('bookings/{booking}', [TeacherBookingController::class, 'show'])->whereNumber('booking');
    Route::patch('bookings/{booking}/meeting', [TeacherBookingController::class, 'meeting'])->whereNumber('booking');
    Route::patch('bookings/{booking}/cancel', [TeacherBookingController::class, 'cancel'])->whereNumber('booking');
    Route::patch('bookings/{booking}/finish', [TeacherBookingController::class, 'finish'])->whereNumber('booking');
    Route::patch('bookings/{booking}/no-show', [TeacherBookingController::class, 'noShow'])->whereNumber('booking');
});

Route::prefix('admin')->group(function () {
    Route::post('/login', [AdminAuthController::class, 'login'])->middleware('throttle:5,1');
    Route::middleware(['auth:sanctum', 'account_active', 'admin'])->group(function () {
        Route::get('/me', [AdminAuthController::class, 'me']);
        Route::post('/logout', [AdminAuthController::class, 'logout']);
        // Route::get('/topics', [TopicController::class, 'index']);
        // Route::post('/topics', [TopicController::class, 'store']);
        // Route::get('/topics/{topic}', [TopicController::class, 'show']);
        // Route::patch('/topics/{topic}', [TopicController::class, 'update']);
        // Route::delete('/topics/{topic}', [TopicController::class, 'destroy']);
        Route::apiResource('topics', TopicController::class);

        Route::get('/teachers', [TeacherController::class, 'index']);
        Route::get('/teachers/{teacher}', [TeacherController::class, 'show']);
        Route::patch('/teachers/{teacher}/approve', [TeacherController::class, 'approve']);
        Route::patch('/teachers/{teacher}/reject', [TeacherController::class, 'reject']);

        Route::get('/users', [UserController::class, 'index']);
        Route::get('/users/{user}', [UserController::class, 'show']);
        Route::patch('/users/{user}/status', [UserController::class, 'updateStatus']);
        Route::delete('/users/{user}', [UserController::class, 'destroy']);

        Route::apiResource('lessons', LessonController::class)
            ->only(['index', 'show']);
        Route::patch('/lessons/{lesson}/approve', [LessonController::class, 'approve']);
        Route::patch('/lessons/{lesson}/reject', [LessonController::class, 'reject']);

        Route::apiResource('students', StudentController::class)
            ->only(['index', 'show']);

        Route::patch('students/{student}/suspend', [
            StudentController::class,
            'suspend'
        ]);

        Route::patch('students/{student}/activate', [
            StudentController::class,
            'activate'
        ]);

        Route::apiResource(
            'subscription-plans',
            SubscriptionPlanController::class
        )->parameters([
                    'subscription-plans' => 'plan',
                ]);

        Route::apiResource(
            'subscriptions',
            SubscriptionController::class
        )->only(['index', 'show']);

        Route::get('bookings/calendar', [BookingController::class, 'calendar']);

        Route::apiResource(
            'bookings',
            BookingController::class
        )->only(['index', 'show']);

        Route::patch(
            'bookings/{booking}/cancel',
            [BookingController::class, 'cancel']
        );

        Route::patch(
            'bookings/{booking}/complete',
            [BookingController::class, 'complete']
        );

        Route::patch(
            'bookings/{booking}/no-show',
            [BookingController::class, 'noShow']
        );

        Route::patch(
            'bookings/{booking}/resolve-dispute',
            [BookingController::class, 'resolveDispute']
        );

        Route::apiResource('payments', PaymentController::class)
            ->only(['index', 'show']);

        Route::get(
            'payments/{payment}/refund-eligibility',
            [PaymentController::class, 'refundEligibility']
        );

        Route::get(
            'earnings',
            [EarningsController::class, 'index']
        );

        Route::get(
            'earnings/{teacher}',
            [EarningsController::class, 'show']
        );

        Route::apiResource('reviews', ReviewController::class)
        ->only(['index', 'show', 'destroy']);

        Route::get('dashboard', [DashboardController::class, 'index']);
        Route::get('dashboard/financial', [DashboardController::class, 'financial']);
    });
});
