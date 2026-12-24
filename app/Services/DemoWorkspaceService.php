<?php

namespace App\Services;

use App\Models\ExamPreparation;
use App\Models\Flashcard;
use App\Models\FlashcardDeck;
use App\Models\Reviewer;
use App\Models\StudySession;
use App\Models\Subject;
use App\Models\Task;
use App\Models\User;
use Carbon\CarbonImmutable;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Str;

/**
 * Creates an isolated, ephemeral demo workspace per visitor so public demos never share mutable state.
 */
final class DemoWorkspaceService
{
    public function createEphemeralDemoUser(): User
    {
        $uuid = Str::lower((string) Str::uuid());
        $today = CarbonImmutable::today();
        $semester = '1st Semester 2026-2027';

        $user = User::create([
            'name' => 'Guest Demo',
            'email' => "demo-{$uuid}@studypilot.local",
            'password' => Hash::make(Str::random(32)),
            'program' => 'BS Information Technology',
            'semester' => $semester,
            'weekly_study_goal_hours' => 14,
        ]);

        foreach ([1, 2, 3, 4, 5] as $dow) {
            $user->studyAvailabilities()->create([
                'day_of_week' => $dow,
                'start_time' => '19:00:00',
                'end_time' => '21:00:00',
            ]);
        }

        $dbms = Subject::create([
            'user_id' => $user->id,
            'name' => 'Database Management Systems',
            'code' => 'IT 301',
            'difficulty_level' => 'Hard',
            'color' => '#176A58',
            'semester' => $semester,
        ]);
        $net = Subject::create([
            'user_id' => $user->id,
            'name' => 'Computer Networking',
            'code' => 'IT 304',
            'difficulty_level' => 'Hard',
            'color' => '#B91C1C',
            'semester' => $semester,
        ]);

        Task::create([
            'user_id' => $user->id,
            'subject_id' => $net->id,
            'title' => 'VLSM Subnetting Lab',
            'task_type' => 'Assignment',
            'priority' => 'High',
            'difficulty' => 'Hard',
            'due_date' => $today->subDay()->toDateString(),
            'estimated_hours' => 2.0,
            'progress' => 30,
            'status' => 'In Progress',
        ]);
        $examTask = Task::create([
            'user_id' => $user->id,
            'subject_id' => $dbms->id,
            'title' => 'SQL Normalization Exam',
            'task_type' => 'Exam',
            'priority' => 'High',
            'difficulty' => 'Hard',
            'due_date' => $today->addDays(4)->toDateString(),
            'estimated_hours' => 3.5,
            'progress' => 25,
            'status' => 'In Progress',
        ]);

        $rev = Reviewer::create([
            'user_id' => $user->id,
            'subject_id' => $dbms->id,
            'title' => 'Normal Forms Summary',
            'topic' => '3NF & BCNF',
            'content' => 'Remove partial and transitive dependencies to avoid update anomalies.',
            'confidence_level' => 'little',
        ]);

        $deck = FlashcardDeck::create([
            'user_id' => $user->id,
            'subject_id' => $dbms->id,
            'name' => 'Normalization Recall',
            'description' => 'Sample demo deck (isolated to your session).',
        ]);

        Flashcard::create([
            'user_id' => $user->id,
            'deck_id' => $deck->id,
            'reviewer_id' => $rev->id,
            'front' => 'What defines 3NF?',
            'back' => 'Table is in 2NF and has no transitive dependencies on non-key columns.',
            'topic' => '3NF & BCNF',
            'state' => 'review',
            'interval_days' => 1,
            'due_at' => $today->subDay(),
        ]);
        Flashcard::create([
            'user_id' => $user->id,
            'deck_id' => $deck->id,
            'front' => 'What is a foreign key?',
            'back' => 'A column referencing the primary key of another table to enforce referential integrity.',
            'topic' => 'Keys',
            'state' => 'new',
        ]);

        $prep = ExamPreparation::create([
            'user_id' => $user->id,
            'task_id' => $examTask->id,
            'notes' => 'Sample isolated exam workspace.',
            'target_recall_percent' => 80,
        ]);
        $prep->topics()->create([
            'title' => '3NF & BCNF',
            'reviewer_id' => $rev->id,
            'deck_id' => $deck->id,
            'is_reviewed' => false,
        ]);

        StudySession::create([
            'user_id' => $user->id,
            'subject_id' => $dbms->id,
            'task_id' => $examTask->id,
            'duration_minutes' => 50,
            'session_date' => $today->toDateString(),
            'notes' => 'Sample demo study session.',
            'focus_rating' => 4,
        ]);

        return $user;
    }
}
