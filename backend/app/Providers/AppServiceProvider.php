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
use App\Services\AiAssistant\Contracts\LanguageModelProvider;
use App\Services\AiAssistant\Providers\GroqLanguageModelProvider;
use App\Services\AiAssistant\Providers\MockLanguageModelProvider;
use App\Services\AiAssistant\Providers\OllamaLanguageModelProvider;
use App\Services\AiKnowledge\KnowledgeSnapshot;
use Illuminate\Support\ServiceProvider;

class AppServiceProvider extends ServiceProvider
{
    /**
     * Register any application services.
     */
    public function register(): void
    {
        // Share one integrity-validated Quran/Pilot/catalog snapshot for the current request.
        // Laravel's scoped lifetime is cleared between requests by long-running workers.
        $this->app->scoped(KnowledgeSnapshot::class);

        $this->app->bind(LanguageModelProvider::class, static function (): LanguageModelProvider {
            return match (config('ai_assistant.provider', 'mock')) {
                'ollama' => new OllamaLanguageModelProvider,
                'groq' => new GroqLanguageModelProvider,
                default => new MockLanguageModelProvider,
            };
        });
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
