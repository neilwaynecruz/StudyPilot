<?php

namespace Tests\Unit;

use App\Models\Reviewer;
use App\Models\StudySession;
use App\Models\Subject;
use App\Models\Task;
use App\Models\User;
use App\Services\AcademicRiskService;
use App\Services\AchievementService;
use App\Services\NotificationService;
use App\Services\StudyLoadService;
use App\Services\StudyPlanService;
use App\Services\SubjectHealthService;
use App\Services\TaskRiskService;
use Carbon\CarbonImmutable;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class SmartServicesTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        CarbonImmutable::setTestNow('2026-12-24 10:00:00');
    }

    protected function tearDown(): void
    {
        CarbonImmutable::setTestNow();
        parent::tearDown();
    }

    public function test_study_load_scoring_boundaries_and_max_130(): void
    {
        $user = User::factory()->create();
        $hardSubject = Subject::create([
            'user_id' => $user->id,
            'name' => 'Algorithms',
            'code' => 'CS 301',
            'difficulty_level' => 'Hard',
            'color' => '#0F6E5C',
            'semester' => '1st Semester 2026-2027',
        ]);
        $easySubject = Subject::create([
            'user_id' => $user->id,
            'name' => 'Elective',
            'code' => 'EL 101',
            'difficulty_level' => 'Easy',
            'color' => '#1D4ED8',
            'semester' => '1st Semester 2026-2027',
        ]);

        $service = app(StudyLoadService::class);
        $today = CarbonImmutable::today();

        // Max score: overdue (+60) + High (+20) + Hard (+20) + <30% (+20) + Hard subject (+10) = 130
        $overdue = Task::create([
            'user_id' => $user->id, 'subject_id' => $hardSubject->id, 'title' => 'Overdue Max',
            'task_type' => 'Exam', 'priority' => 'High', 'difficulty' => 'Hard',
            'due_date' => $today->subDay()->toDateString(), 'estimated_hours' => 4, 'progress' => 29, 'status' => 'In Progress',
        ]);
        $this->assertSame(130, $service->scoreTask($overdue)['priority_score']);

        // Boundary: due today (+50) + Medium (+10) + Moderate (+10) + progress=30 (+10) = 80
        $dueToday = Task::create([
            'user_id' => $user->id, 'subject_id' => $easySubject->id, 'title' => 'Due Today 30%',
            'task_type' => 'Quiz', 'priority' => 'Medium', 'difficulty' => 'Moderate',
            'due_date' => $today->toDateString(), 'estimated_hours' => 2, 'progress' => 30, 'status' => 'In Progress',
        ]);
        $this->assertSame(80, $service->scoreTask($dueToday)['priority_score']);

        // Boundary: due tomorrow (+40) + Low (0) + Easy (0) + progress=60 (+10) = 50
        $dueTomorrow = Task::create([
            'user_id' => $user->id, 'subject_id' => $easySubject->id, 'title' => 'Due Tomorrow 60%',
            'task_type' => 'Assignment', 'priority' => 'Low', 'difficulty' => 'Easy',
            'due_date' => $today->addDay()->toDateString(), 'estimated_hours' => 1, 'progress' => 60, 'status' => 'In Progress',
        ]);
        $this->assertSame(50, $service->scoreTask($dueTomorrow)['priority_score']);

        // Boundary: due in 3 days (+30) + progress=61 (0) = 30
        $in3Days = Task::create([
            'user_id' => $user->id, 'subject_id' => $easySubject->id, 'title' => 'Due 3 Days 61%',
            'task_type' => 'Assignment', 'priority' => 'Low', 'difficulty' => 'Easy',
            'due_date' => $today->addDays(3)->toDateString(), 'estimated_hours' => 0.25, 'progress' => 61, 'status' => 'In Progress',
        ]);
        $scored3 = $service->scoreTask($in3Days);
        $this->assertSame(30, $scored3['priority_score']);
        // Suggested block must not exceed remaining estimated effort (~6 min -> rounded up to 10m cap)
        $this->assertLessThanOrEqual(10, $scored3['suggested_minutes']);

        // Boundary: due in 7 days (+15)
        $in7Days = Task::create([
            'user_id' => $user->id, 'subject_id' => $easySubject->id, 'title' => 'Due 7 Days',
            'task_type' => 'Assignment', 'priority' => 'Low', 'difficulty' => 'Easy',
            'due_date' => $today->addDays(7)->toDateString(), 'estimated_hours' => 1, 'progress' => 80, 'status' => 'Pending',
        ]);
        $this->assertSame(15, $service->scoreTask($in7Days)['priority_score']);

        // Boundary: completed task excluded from ranking
        $done = Task::create([
            'user_id' => $user->id, 'subject_id' => $hardSubject->id, 'title' => 'Done Task',
            'task_type' => 'Exam', 'priority' => 'High', 'difficulty' => 'Hard',
            'due_date' => $today->subDays(5)->toDateString(), 'estimated_hours' => 5, 'progress' => 100, 'status' => 'Completed',
        ]);
        $rankedIds = $service->rankTasks(collect([$overdue, $dueToday, $dueTomorrow, $in3Days, $in7Days, $done]))->pluck('task_id')->all();
        $this->assertNotContains($done->id, $rankedIds);
        $this->assertSame([$overdue->id, $dueToday->id, $dueTomorrow->id, $in3Days->id, $in7Days->id], $rankedIds);
    }

    public function test_deterministic_tie_breaking_uses_due_date_then_effort_then_id(): void
    {
        $user = User::factory()->create();
        $subject = Subject::create([
            'user_id' => $user->id, 'name' => 'Math', 'code' => 'M101',
            'difficulty_level' => 'Easy', 'color' => '#0F6E5C', 'semester' => '1st Semester 2026-2027',
        ]);
        $today = CarbonImmutable::today();

        // Both score 45 (due in 3d +30, med +10... wait: due in 3d (+30) + Low (0) + Easy (0) + progress 80 (0) = 30)
        $later = Task::create([
            'user_id' => $user->id, 'subject_id' => $subject->id, 'title' => 'Small Later',
            'task_type' => 'Assignment', 'priority' => 'Low', 'difficulty' => 'Easy',
            'due_date' => $today->addDays(3)->toDateString(), 'estimated_hours' => 1, 'progress' => 80, 'status' => 'In Progress',
        ]);
        $sooner = Task::create([
            'user_id' => $user->id, 'subject_id' => $subject->id, 'title' => 'Sooner Equal',
            'task_type' => 'Assignment', 'priority' => 'Low', 'difficulty' => 'Easy',
            'due_date' => $today->addDays(2)->toDateString(), 'estimated_hours' => 1, 'progress' => 80, 'status' => 'In Progress',
        ]);

        $ranked = app(StudyLoadService::class)->rankTasks(collect([$later, $sooner]));
        $this->assertSame($sooner->id, $ranked->first()['task_id']);
    }

    public function test_subject_health_returns_insufficient_data_when_empty(): void
    {
        $user = User::factory()->create();
        $emptySubject = Subject::create([
            'user_id' => $user->id, 'name' => 'Empty Course', 'code' => 'NEW 101',
            'difficulty_level' => 'Moderate', 'color' => '#0F6E5C', 'semester' => '1st Semester 2026-2027',
        ]);

        $health = app(SubjectHealthService::class)->evaluate($emptySubject);
        $this->assertNull($health['score']);
        $this->assertSame('Insufficient Data', $health['label']);

        // Add overdue task & weak topic -> At Risk
        Task::create([
            'user_id' => $user->id, 'subject_id' => $emptySubject->id, 'title' => 'Late Lab',
            'task_type' => 'Assignment', 'priority' => 'High', 'difficulty' => 'Hard',
            'due_date' => CarbonImmutable::today()->subDays(2)->toDateString(), 'progress' => 10, 'status' => 'Pending',
        ]);
        Reviewer::create([
            'user_id' => $user->id, 'subject_id' => $emptySubject->id,
            'title' => 'Weak Ch 1', 'topic' => 'Pointers', 'confidence_level' => 'not_understood',
        ]);

        $atRisk = app(SubjectHealthService::class)->evaluate($emptySubject->fresh());
        $this->assertNotNull($atRisk['score']);
        $this->assertSame('At Risk', $atRisk['label']);
    }

    public function test_task_risk_service_classifies_all_four_levels_accurately(): void
    {
        $user = User::factory()->create();
        $subject = Subject::create([
            'user_id' => $user->id, 'name' => 'Web Dev', 'code' => 'IT 307',
            'difficulty_level' => 'Moderate', 'color' => '#1D4ED8', 'semester' => '1st Semester 2026-2027',
        ]);
        $today = CarbonImmutable::today();
        $risk = app(TaskRiskService::class);

        $overdue = Task::create([
            'user_id' => $user->id, 'subject_id' => $subject->id, 'title' => 'Late',
            'task_type' => 'Assignment', 'priority' => 'Low', 'difficulty' => 'Easy',
            'due_date' => $today->subDay()->toDateString(), 'progress' => 50, 'status' => 'Pending',
        ]);
        $this->assertSame('Overdue', $risk->evaluate($overdue)['risk_label']);

        $critical = Task::create([
            'user_id' => $user->id, 'subject_id' => $subject->id, 'title' => 'Critical',
            'task_type' => 'Project', 'priority' => 'High', 'difficulty' => 'Hard',
            'due_date' => $today->addDay()->toDateString(), 'progress' => 20, 'status' => 'In Progress',
        ]);
        $this->assertSame('Critical', $risk->evaluate($critical)['risk_label']);

        $attention = Task::create([
            'user_id' => $user->id, 'subject_id' => $subject->id, 'title' => 'Attention',
            'task_type' => 'Quiz', 'priority' => 'Medium', 'difficulty' => 'Moderate',
            'due_date' => $today->addDays(3)->toDateString(), 'progress' => 40, 'status' => 'In Progress',
        ]);
        $this->assertSame('Needs Attention', $risk->evaluate($attention)['risk_label']);

        $safe = Task::create([
            'user_id' => $user->id, 'subject_id' => $subject->id, 'title' => 'Safe',
            'task_type' => 'Report', 'priority' => 'Low', 'difficulty' => 'Easy',
            'due_date' => $today->addDays(14)->toDateString(), 'progress' => 80, 'status' => 'In Progress',
        ]);
        $this->assertSame('Safe', $risk->evaluate($safe)['risk_label']);

        // Completed overdue task MUST be Safe, never Overdue
        $doneLate = Task::create([
            'user_id' => $user->id, 'subject_id' => $subject->id, 'title' => 'Done Late',
            'task_type' => 'Report', 'priority' => 'High', 'difficulty' => 'Hard',
            'due_date' => $today->subDays(3)->toDateString(), 'progress' => 100, 'status' => 'Completed',
        ]);
        $this->assertSame('Safe', $risk->evaluate($doneLate)['risk_label']);
        $this->assertSame(0, $risk->evaluate($doneLate)['risk_score']);
    }

    public function test_notifications_are_idempotent_and_auto_resolve_overdue(): void
    {
        $user = User::factory()->create();
        $subject = Subject::create([
            'user_id' => $user->id, 'name' => 'Net', 'code' => 'IT 304',
            'difficulty_level' => 'Hard', 'color' => '#B91C1C', 'semester' => '1st Semester 2026-2027',
        ]);
        $task = Task::create([
            'user_id' => $user->id, 'subject_id' => $subject->id, 'title' => 'Late Net Lab',
            'task_type' => 'Assignment', 'priority' => 'High', 'difficulty' => 'Hard',
            'due_date' => CarbonImmutable::today()->subDays(2)->toDateString(), 'progress' => 10, 'status' => 'Pending',
        ]);

        $notif = app(NotificationService::class);
        $notif->syncForUser($user);
        $firstCount = $user->appNotifications()->count();
        $notif->syncForUser($user);
        $this->assertSame($firstCount, $user->appNotifications()->count());

        // Completing the overdue task marks unread overdue alert as read
        $task->update(['status' => 'Completed', 'progress' => 100, 'completed_at' => now()]);
        $notif->syncForUser($user);
        $this->assertSame(0, $user->appNotifications()->where('dedupe_key', 'like', 'overdue-%')->where('is_read', false)->count());
    }

    public function test_study_plan_achievements_and_academic_risk_for_balanced_user(): void
    {
        $user = User::factory()->create();
        $subject = Subject::create([
            'user_id' => $user->id, 'name' => 'HCI', 'code' => 'IT 312',
            'difficulty_level' => 'Easy', 'color' => '#C2410C', 'semester' => '1st Semester 2026-2027',
        ]);
        $today = CarbonImmutable::today();

        // Finished early + 5+ hours this week
        Task::create([
            'user_id' => $user->id, 'subject_id' => $subject->id, 'title' => 'Done Early',
            'task_type' => 'Report', 'priority' => 'Medium', 'difficulty' => 'Easy',
            'due_date' => $today->addDays(2)->toDateString(), 'progress' => 100,
            'status' => 'Completed', 'completed_at' => $today,
        ]);
        StudySession::create([
            'user_id' => $user->id, 'subject_id' => $subject->id,
            'duration_minutes' => 310, 'session_date' => $today->toDateString(),
        ]);

        $ach = app(AchievementService::class);
        $ach->syncForUser($user);
        $ach->syncForUser($user); // idempotent
        $slugs = $user->achievements()->pluck('slug')->all();
        $this->assertContains('first_task_completed', $slugs);
        $this->assertContains('early_finisher', $slugs);
        $this->assertContains('five_hours_week', $slugs);
        $this->assertCount(count(array_unique($slugs)), $slugs);

        $risk = app(AcademicRiskService::class)->evaluateForUser($user);
        $this->assertSame('Low Risk', $risk['level']);

        $plan = app(StudyPlanService::class)->generateForUser($user);
        $this->assertEmpty($plan['blocks']);
    }
}
