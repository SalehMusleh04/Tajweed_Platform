<?php


use App\Http\Controllers\Api\Admin\BookingController;
use App\Http\Controllers\Api\Admin\CurriculumLessonController;
use App\Http\Controllers\Api\Admin\DashboardController;
use App\Http\Controllers\Api\Admin\EarningsController;
use App\Http\Controllers\Api\Admin\LessonController;
use App\Http\Controllers\Api\Admin\PaymentController;
use App\Http\Controllers\Api\Admin\ParentVerificationController as AdminParentVerification;
use App\Http\Controllers\Api\Admin\ReviewController;
use App\Http\Controllers\Api\Admin\StudentController;
use App\Http\Controllers\Api\Admin\SubscriptionController;
use App\Http\Controllers\Api\Admin\SubscriptionPlanController;
use App\Http\Controllers\Api\Admin\TeacherController;
use App\Http\Controllers\Api\Admin\TopicController;
use App\Http\Controllers\Api\Admin\UserController;
use App\Http\Controllers\Api\Auth\AdminAuthController;
use App\Http\Controllers\Api\Auth\PublicAccountController;
use App\Http\Controllers\Api\Auth\AccountRecoveryController;
use App\Http\Controllers\Api\Auth\PaidBookingController;
use App\Http\Controllers\Api\Auth\MyLearningController;
use App\Http\Controllers\Api\Auth\StudentBookingController;
use App\Http\Controllers\Api\Auth\StudentFinanceController;
use App\Http\Controllers\Api\Auth\StudentProfileController;
use App\Http\Controllers\Api\Auth\StudentSessionController;
use App\Http\Controllers\Api\Auth\SubscriptionPurchaseController;
use App\Http\Controllers\Api\Auth\ParentVerificationController;
use App\Http\Controllers\Api\Auth\BookingFeedbackController;
use App\Http\Controllers\Api\Auth\NotificationController;
use App\Http\Controllers\Api\Auth\ManagedChildController;
use App\Http\Controllers\Api\Auth\FamilyModeController;
use App\Http\Controllers\Api\Auth\FamilyBookingController;
use App\Http\Controllers\Api\Auth\AccountDashboardController;
use App\Http\Controllers\Api\Auth\AccountPasswordController;
use App\Http\Controllers\Api\Auth\LearningProgressController;
use App\Http\Controllers\Api\Auth\SafetyReportController;
use App\Http\Controllers\Api\Auth\ChildTransitionController;
use App\Http\Controllers\Api\Teacher\AvailabilityController;
use App\Http\Controllers\Api\Teacher\BookingController as TeacherBookingController;
use App\Http\Controllers\Api\Teacher\DashboardController as TeacherDashboardController;
use App\Http\Controllers\Api\Teacher\EarningsController as TeacherEarningsController;
use App\Http\Controllers\Api\Teacher\LessonController as TeacherLessonController;
use App\Http\Controllers\Api\Teacher\ProfileController as TeacherProfileController;
use App\Http\Controllers\Api\Teacher\ReviewController as TeacherReviewController;
use App\Http\Controllers\Api\Teacher\StudentController as TeacherStudentController;
use App\Http\Controllers\Api\TeacherDiscoveryController;
use App\Http\Controllers\Api\CurriculumController;
use App\Http\Middleware\EnsureTeacher;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Route;

Route::pattern('child', '[0-9]+');
Route::pattern('student', '[0-9]+');
Route::prefix('curriculum')->middleware('throttle:120,1')->controller(CurriculumController::class)->group(function () {
    Route::get('/', 'index');
    Route::get('/levels/{level}', 'level');
    Route::get('/levels/{level}/topics/{topic}', 'topic')->whereNumber('topic');
    Route::get('/progress', 'progress')->middleware(['auth:web', 'account_active', 'auth.session']);
});
Route::prefix('teacher-discovery')->middleware('throttle:120,1')->group(function () {
    Route::get('/', [TeacherDiscoveryController::class, 'index']);
    Route::get('/filters', [TeacherDiscoveryController::class, 'filters']);
    Route::get('/{teacher}', [TeacherDiscoveryController::class, 'show'])->whereNumber('teacher');
    Route::get('/{teacher}/lessons', [TeacherDiscoveryController::class, 'lessons'])->whereNumber('teacher');
    Route::get('/{teacher}/reviews', [TeacherDiscoveryController::class, 'reviews'])->whereNumber('teacher');
    Route::get('/{teacher}/lessons/{lesson}/slots', [TeacherDiscoveryController::class, 'lessonSlots'])->whereNumber(['teacher', 'lesson']);
    Route::get('/{teacher}/lessons/{lesson}/eligibility', [TeacherDiscoveryController::class, 'eligibility'])->whereNumber(['teacher', 'lesson']);
    Route::get('/{teacher}/slots', [TeacherDiscoveryController::class, 'slots'])->whereNumber('teacher');
    Route::get('/{teacher}/avatar', [TeacherDiscoveryController::class, 'avatar'])->whereNumber('teacher')->name('teacher-discovery.avatar');
});
Route::post('stripe/checkout-webhook', [FamilyBookingController::class, 'webhook']);
Route::prefix('student')->middleware(['auth:web', 'account_active', 'auth.session', 'throttle:60,1'])
    ->controller(StudentFinanceController::class)->group(function () {
        Route::get('subscriptions', 'subscriptions');
        Route::get('payments', 'payments');
        Route::get('payments/{payment}', 'paymentDetails')->whereNumber('payment');
    });
Route::prefix('student/my-learning')->middleware(['auth:web', 'account_active', 'auth.session', 'throttle:60,1'])
    ->controller(MyLearningController::class)->group(function () {
        Route::get('/', 'overview');
        Route::get('progress', 'progress');
        Route::get('bookings/{booking}', 'booking')->whereNumber('booking');
    });
Route::get('student/reviews', [StudentBookingController::class, 'reviews'])
    ->middleware(['auth:web', 'account_active', 'auth.session', 'throttle:60,1']);
Route::prefix('student/bookings')->middleware(['auth:web', 'account_active', 'auth.session', 'throttle:60,1'])
    ->controller(StudentBookingController::class)->group(function () {
        Route::get('/', 'index');
        Route::get('{booking}', 'show')->whereNumber('booking');
        Route::get('{booking}/reschedule-options', 'slots')->whereNumber('booking');
        Route::patch('{booking}/reschedule', 'reschedule')->whereNumber('booking')->middleware('throttle:15,1');
        Route::patch('{booking}/cancel', 'cancel')->whereNumber('booking')->middleware('throttle:15,1');
        Route::patch('{booking}/dispute', 'dispute')->whereNumber('booking')->middleware('throttle:15,1');
    });
Route::prefix('subscription-purchase')->controller(SubscriptionPurchaseController::class)->group(function () {
    Route::get('plans', 'plans')->middleware('throttle:120,1');
    Route::middleware(['auth:web', 'account_active', 'auth.session'])->group(function () {
        Route::get('plans/{plan}', 'review')->whereNumber('plan')->middleware('throttle:60,1');
        Route::post('checkout', 'checkout')->middleware('throttle:6,1,subscription-purchase');
        Route::get('payments/{payment}', 'result')->whereNumber('payment')->middleware('throttle:60,1');
    });
});

Route::get('/user', function (Request $request) {
    return $request->user();
})->middleware('auth:sanctum');

Route::prefix('notifications')->middleware(['auth:web', 'account_active', 'auth.session'])->group(function () {
    Route::get('/', [NotificationController::class, 'index']);
    Route::get('/unread-count', [NotificationController::class, 'unreadCount']);
    Route::patch('/read-all', [NotificationController::class, 'readAll']);
    Route::patch('/{notification}/read', [NotificationController::class, 'read'])->whereUuid('notification');
});

Route::prefix('booking')->middleware(['auth:web', 'account_active', 'auth.session'])
    ->controller(PaidBookingController::class)->group(function () {
        Route::get('review', 'review')->middleware('throttle:60,1,paid-booking-review');
        Route::post('confirm', 'confirm')->middleware('throttle:15,1,paid-booking-confirm');
        Route::get('trial/review', 'reviewTrial')->middleware('throttle:60,1,trial-booking-review');
        Route::post('trial/confirm', 'confirmTrial')->middleware('throttle:15,1,trial-booking-confirm');
        Route::get('{booking}', 'show')->whereNumber('booking')->middleware('throttle:60,1,paid-booking-show');
    });

Route::prefix('account')->group(function () {
    Route::post('forgot-password', [AccountRecoveryController::class, 'forgot'])->middleware('throttle:5,1,forgot-password');
    Route::post('reset-password', [AccountRecoveryController::class, 'reset'])->middleware('throttle:5,1,reset-password');
    Route::post('register', [PublicAccountController::class, 'register'])->middleware('throttle:5,1,account-register');
    Route::post('login', [PublicAccountController::class, 'login'])->middleware('throttle:5,1,account-login');
    Route::middleware(['auth:web', 'account_active', 'auth.session'])->group(function () {
        Route::post('email/resend', [AccountRecoveryController::class, 'resend'])->middleware('throttle:6,1,public-email-resend');
        Route::get('me', [PublicAccountController::class, 'me']);
        Route::patch('password', AccountPasswordController::class)->middleware('throttle:5,1,account-password');
        Route::get('profile', [StudentProfileController::class, 'show']);
        Route::patch('profile', [StudentProfileController::class, 'update'])->middleware('throttle:15,1');
        Route::get('profile-image', [StudentProfileController::class, 'avatar'])->name('account.student-avatar');
        Route::post('profile-image', [StudentProfileController::class, 'upload'])->middleware('throttle:8,1');
        Route::delete('profile-image', [StudentProfileController::class, 'remove'])->middleware('throttle:8,1');
        Route::get('sessions', [StudentSessionController::class, 'index'])->middleware('throttle:30,1');
        Route::delete('sessions/others', [StudentSessionController::class, 'revoke'])->middleware('throttle:8,1');
        Route::delete('sessions/{handle}', [StudentSessionController::class, 'revoke'])->where('handle', '[a-f0-9]{64}')->middleware('throttle:8,1');
        Route::get('dashboard', AccountDashboardController::class)->name('account.dashboard');
        Route::get('lessons', [FamilyModeController::class, 'lessons']);
        Route::get('parent-verification', [ParentVerificationController::class, 'show']);
        Route::post('parent-verification', [ParentVerificationController::class, 'submit'])->middleware('throttle:6,1,parent-verification');
        Route::get('parent-verification/document', [ParentVerificationController::class, 'document']);
        Route::post('parent-verification/email', [ParentVerificationController::class, 'resend'])->middleware('throttle:3,1,parent-email');
        Route::post('logout', [AdminAuthController::class, 'logout'])->name('family.mode.logout');
        Route::apiResource('children', ManagedChildController::class)->parameters(['children' => 'child']);
        Route::get('children/{child}/avatar', [ManagedChildController::class, 'avatar'])->whereNumber('child');
        Route::post('children/{child}/transition', [ChildTransitionController::class, 'start'])
            ->whereNumber('child')->middleware('throttle:4,1,child-transition');
        Route::get('family-mode', [FamilyModeController::class, 'show'])->name('family.mode.show');
        Route::put('family-mode/pin', [FamilyModeController::class, 'pin'])->middleware('throttle:5,1,parent-pin-management');
        Route::post('family-mode/children/{child}', [FamilyModeController::class, 'enter'])->whereNumber('child');
        Route::post('family-mode/exit', [FamilyModeController::class, 'exit'])->name('family.mode.exit');
        Route::get('family-mode/lessons', [FamilyModeController::class, 'lessons'])->name('family.mode.lessons');
        Route::get('family-mode/notifications', [FamilyModeController::class, 'notifications'])->name('family.mode.notifications');
        Route::prefix('progress')->controller(LearningProgressController::class)->group(function () {
            Route::get('/', 'overview')->name('student.progress.overview');
            Route::get('history', 'history')->name('student.progress.history');
            Route::get('recommendations', 'recommendations')->name('student.progress.recommendations');
            Route::get('reports/{report}', 'report')->whereNumber('report')->name('student.progress.report');
        });
        Route::prefix('students/{student}/progress')->controller(LearningProgressController::class)->group(function () {
            Route::get('/', 'overview');
            Route::get('history', 'history');
            Route::get('recommendations', 'recommendations');
            Route::get('reports/{report}', 'childReport')->whereNumber('report');
        });
        Route::post('safety-reports', [SafetyReportController::class, 'store'])->name('student.safety-report');
        Route::get('family-mode/notifications/feed', [NotificationController::class, 'index'])->name('family.mode.notifications.feed');
        Route::get('family-mode/notifications/unread-count', [NotificationController::class, 'unreadCount'])->name('family.mode.notifications.count');
        Route::get('family-mode/notifications/{notification}', [NotificationController::class, 'show'])
            ->whereUuid('notification')->name('family.mode.notification.show');
        Route::patch('family-mode/notifications/{notification}/read', [NotificationController::class, 'read'])
            ->whereUuid('notification')->name('family.mode.notification.read');
        Route::patch('family-mode/notifications/read-all', [NotificationController::class, 'readAll'])
            ->name('family.mode.notifications.read-all');
        Route::get('family-mode/avatar', [ManagedChildController::class, 'avatar'])->name('family.mode.avatar');
        Route::prefix('students/{student}')->controller(FamilyBookingController::class)->group(function () {
            Route::get('subscriptions','subscriptions');
            Route::post('checkout','checkout')->middleware('throttle:6,1,student-checkout');
            Route::get('payments','payments');
            Route::get('offerings','offerings');
            Route::get('offerings/{lesson}/slots','slots')->whereNumber('lesson');
            Route::get('bookings','index');
            Route::post('bookings','reserve');
            Route::patch('bookings/{booking}/reschedule','reschedule')->whereNumber('booking');
            Route::patch('bookings/{booking}/cancel','cancel')->whereNumber('booking');
            Route::patch('bookings/{booking}/dispute','dispute')->whereNumber('booking');
            Route::post('bookings/{booking}/review','review')->whereNumber('booking')->middleware('throttle:15,1');
        });
        Route::post('qualifications', [PublicAccountController::class, 'submitQualifications'])->middleware('throttle:5,1,account-qualifications');
        Route::get('bookings/{booking}/feedback', [BookingFeedbackController::class, 'show'])->whereNumber('booking');
    });
});

Route::prefix('teacher')->middleware(['auth:web', 'account_active', EnsureTeacher::class])->group(function () {
    Route::get('me', [TeacherDashboardController::class, 'me']);
    Route::get('dashboard', [TeacherDashboardController::class, 'index']);
    Route::get('dashboard/financial', [TeacherDashboardController::class, 'financial']);
    Route::get('dashboard/calendar', [TeacherDashboardController::class, 'calendar']);
    Route::get('topics', [TeacherLessonController::class, 'topics']);
    Route::get('topics/{topic}/curriculum-lessons', [TeacherLessonController::class, 'curriculumLessons']);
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
    Route::patch('bookings/{booking}/confirm', [TeacherBookingController::class, 'confirm'])->whereNumber('booking');
    Route::patch('bookings/{booking}/cancel', [TeacherBookingController::class, 'cancel'])->whereNumber('booking');
    Route::patch('bookings/{booking}/finish', [TeacherBookingController::class, 'finish'])->whereNumber('booking');
    Route::patch('bookings/{booking}/no-show', [TeacherBookingController::class, 'noShow'])->whereNumber('booking');
    Route::get('bookings/{booking}/progress', [LearningProgressController::class, 'teacherReport'])->whereNumber('booking');
    Route::put('bookings/{booking}/progress', [LearningProgressController::class, 'save'])->whereNumber('booking');
    Route::get('students', [TeacherStudentController::class, 'index']);
    Route::get('students/{student}/bookings', [TeacherStudentController::class, 'history'])->whereNumber('student');
    Route::patch('bookings/{booking}/feedback', [TeacherStudentController::class, 'updateFeedback'])->whereNumber('booking');
    Route::get('reviews', [TeacherReviewController::class, 'index']);
    Route::get('earnings', [TeacherEarningsController::class, 'index']);
    Route::get('earnings/bookings', [TeacherEarningsController::class, 'bookings']);
    Route::get('profile', [TeacherProfileController::class, 'show']);
    Route::patch('profile/personal', [TeacherProfileController::class, 'personal']);
    Route::patch('profile/professional', [TeacherProfileController::class, 'professional']);
    Route::post('profile/avatar', [TeacherProfileController::class, 'uploadAvatar']);
    Route::get('profile/avatar', [TeacherProfileController::class, 'avatar'])->name('teacher.profile.avatar');
    Route::post('profile/documents', [TeacherProfileController::class, 'uploadDocuments']);
    Route::post('profile/documents/submit', [TeacherProfileController::class, 'submitDocuments']);
    Route::get('profile/documents/{kind}/{index}', [TeacherProfileController::class, 'document'])->whereNumber('index');
    Route::get('profile/drafts/{kind}/{index}', [TeacherProfileController::class, 'draftDocument'])->whereNumber('index');
    Route::delete('profile/drafts/{kind}/{draft}', [TeacherProfileController::class, 'removeDraft'])->where('draft', '[a-f0-9]{64}');
    Route::post('profile/resubmit', [TeacherProfileController::class, 'resubmit']);
    Route::patch('profile/password', [TeacherProfileController::class, 'password']);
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
        Route::get('progress-reports', [LearningProgressController::class, 'adminIndex']);
        Route::get('progress-reports/{report}', [LearningProgressController::class, 'adminShow'])->whereNumber('report');
        Route::get('safety-reports', [SafetyReportController::class, 'index']);
        Route::get('safety-reports/{report}', [SafetyReportController::class, 'show'])->whereNumber('report');
        Route::get('parent-verifications', [AdminParentVerification::class, 'index']);
        Route::get('parent-verifications/{parent}', [AdminParentVerification::class, 'show'])->whereNumber('parent');
        Route::get('parent-verifications/{parent}/document', [AdminParentVerification::class, 'document'])->whereNumber('parent');
        Route::patch('parent-verifications/{parent}/approve', [AdminParentVerification::class, 'approve'])->whereNumber('parent');
        Route::patch('parent-verifications/{parent}/reject', [AdminParentVerification::class, 'reject'])->whereNumber('parent');
        Route::apiResource('topics.curriculum-lessons', CurriculumLessonController::class)
            ->parameters(['curriculum-lessons' => 'curriculumLesson'])
            ->scoped(['curriculumLesson' => 'id']);

        Route::get('/teachers', [TeacherController::class, 'index']);
        Route::get('/teachers/{teacher}', [TeacherController::class, 'show']);
        Route::get('/teachers/{teacher}/documents/{kind}/{index}', [TeacherController::class, 'document'])->whereNumber('index');
        Route::patch('/teachers/{teacher}/approve', [TeacherController::class, 'approve']);
        Route::patch('/teachers/{teacher}/reject', [TeacherController::class, 'reject']);

        Route::get('/users', [UserController::class, 'index']);
        Route::get('/users/{user}', [UserController::class, 'show']);
        Route::patch('/children/{child}/restore', [ManagedChildController::class, 'restore'])->whereNumber('child');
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
