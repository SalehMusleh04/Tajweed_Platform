<?php

namespace App\Providers;

use App\Models\Booking;
use App\Models\CurriculumLesson;
use App\Models\Lesson;
use App\Models\Payment;
use App\Models\Review;
use App\Models\Subscription;
use App\Models\TeacherProfile;
use App\Models\Topic;
use App\Models\User;
use App\Observers\WorkflowObserver;
use Illuminate\Support\ServiceProvider;

class AppServiceProvider extends ServiceProvider
{
    /**
     * Register any application services.
     */
    public function register(): void
    {
        //
    }

    /**
     * Bootstrap any application services.
     */
    public function boot(): void
    {
        foreach ([User::class, TeacherProfile::class, Lesson::class, Topic::class, CurriculumLesson::class,
            Booking::class, Review::class, Payment::class, Subscription::class] as $model) {
            $model::observe(WorkflowObserver::class);
        }
    }
}
