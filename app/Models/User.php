<?php

namespace App\Models;

use App\Notifications\ResetPasswordNotification;
use App\Notifications\VerifyEmailNotification;
use Database\Factories\UserFactory;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Attributes\Hidden;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\Relations\HasOne;
use Illuminate\Foundation\Auth\User as Authenticatable;
use Illuminate\Notifications\Notifiable;
use Laravel\Sanctum\HasApiTokens;

#[Fillable(['name', 'email', 'email_verified_at', 'password', 'program', 'semester', 'weekly_study_goal_hours', 'milestone_celebrations', 'onboarding_dismissed', 'study_reminders', 'weekly_progress_summaries'])]
#[Hidden(['password', 'remember_token', 'two_factor_secret', 'two_factor_recovery_codes'])]
class User extends Authenticatable
{
    /** @use HasFactory<UserFactory> */
    use HasApiTokens, HasFactory, Notifiable;

    protected function casts(): array
    {
        return [
            'email_verified_at' => 'datetime',
            'password' => 'hashed',
            'weekly_study_goal_hours' => 'integer',
            'milestone_celebrations' => 'boolean',
            'onboarding_dismissed' => 'boolean',
            'study_reminders' => 'boolean',
            'weekly_progress_summaries' => 'boolean',
            'two_factor_secret' => 'encrypted',
            'two_factor_recovery_codes' => 'encrypted:array',
            'two_factor_confirmed_at' => 'datetime',
        ];
    }

    public function saveSecurityChanges(array $attributes, bool $keepCurrent = true): void
    {
        $this->getConnection()->transaction(function () use ($attributes, $keepCurrent): void {
            $this->forceFill($attributes)->save();
            $current = $keepCurrent ? $this->currentAccessToken()?->id : null;
            $this->tokens()->when($current, fn ($query) => $query->whereKeyNot($current))->delete();
        });
    }

    public function hasTwoFactorEnabled(): bool
    {
        return $this->two_factor_confirmed_at !== null
            && is_string($this->two_factor_secret)
            && $this->two_factor_secret !== '';
    }

    public function isEphemeralDemo(): bool
    {
        return str_starts_with((string) $this->email, 'demo-')
            && str_ends_with((string) $this->email, '@studypilot.local');
    }

    public function sendPasswordResetNotification(#[\SensitiveParameter] $token): void
    {
        if ($this->isEphemeralDemo()) {
            return;
        }

        $this->notify(new ResetPasswordNotification((string) $token));
    }

    public function sendEmailVerificationNotification(): void
    {
        if ($this->isEphemeralDemo()) {
            return;
        }

        $this->notify(new VerifyEmailNotification);
    }

    public function subjects(): HasMany
    {
        return $this->hasMany(Subject::class);
    }

    public function tasks(): HasMany
    {
        return $this->hasMany(Task::class);
    }

    public function reviewers(): HasMany
    {
        return $this->hasMany(Reviewer::class);
    }

    public function studySessions(): HasMany
    {
        return $this->hasMany(StudySession::class);
    }

    public function appNotifications(): HasMany
    {
        return $this->hasMany(AppNotification::class);
    }

    public function achievements(): HasMany
    {
        return $this->hasMany(Achievement::class);
    }

    public function studyAvailabilities(): HasMany
    {
        return $this->hasMany(StudyAvailability::class);
    }

    public function availabilityExceptions(): HasMany
    {
        return $this->hasMany(AvailabilityException::class);
    }

    public function studyPreference(): HasOne
    {
        return $this->hasOne(StudyPreference::class);
    }

    public function studyPlans(): HasMany
    {
        return $this->hasMany(StudyPlan::class);
    }

    public function studyBlocks(): HasMany
    {
        return $this->hasMany(StudyBlock::class);
    }

    public function recoveryPlans(): HasMany
    {
        return $this->hasMany(RecoveryPlan::class);
    }

    public function flashcardDecks(): HasMany
    {
        return $this->hasMany(FlashcardDeck::class);
    }

    public function flashcards(): HasMany
    {
        return $this->hasMany(Flashcard::class);
    }

    public function flashcardReviewSessions(): HasMany
    {
        return $this->hasMany(FlashcardReviewSession::class);
    }

    public function flashcardReviews(): HasMany
    {
        return $this->hasMany(FlashcardReview::class);
    }

    public function examPreparations(): HasMany
    {
        return $this->hasMany(ExamPreparation::class);
    }

    public function weeklyReflections(): HasMany
    {
        return $this->hasMany(WeeklyReflection::class);
    }

    public function subjectTopics(): HasMany
    {
        return $this->hasMany(SubjectTopic::class);
    }

    public function learningEvidenceEvents(): HasMany
    {
        return $this->hasMany(LearningEvidenceEvent::class);
    }

    public function topicMasterySnapshots(): HasMany
    {
        return $this->hasMany(TopicMasterySnapshot::class);
    }

    public function learningRecommendationStates(): HasMany
    {
        return $this->hasMany(LearningRecommendationState::class);
    }
}
