<?php

namespace App\Services;

use App\Models\ExamPreparation;
use App\Models\Flashcard;
use App\Models\FlashcardDeck;
use App\Models\LearningEvidenceEvent;
use App\Models\Reviewer;
use App\Models\StudyBlock;
use App\Models\StudySession;
use App\Models\Subject;
use App\Models\SubjectTopic;
use App\Models\Task;
use App\Models\TopicMasterySnapshot;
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

        $netTask = Task::create([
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
            'name' => 'Normalization & Relational Keys',
            'description' => 'Core 1NF–BCNF dependencies, candidate keys, and referential integrity rules.',
        ]);

        $c1 = Flashcard::create([
            'user_id' => $user->id,
            'deck_id' => $deck->id,
            'reviewer_id' => $rev->id,
            'front' => 'What defines 3NF?',
            'back' => 'Table is in 2NF and has no transitive dependencies on non-key columns.',
            'topic' => '3NF & BCNF',
            'state' => 'review',
            'interval_days' => 14,
            'due_at' => $today->addDays(4),
            'last_reviewed_at' => $today->subDay(),
        ]);
        $c2 = Flashcard::create([
            'user_id' => $user->id,
            'deck_id' => $deck->id,
            'front' => 'What is a foreign key?',
            'back' => 'A column referencing the primary key of another table to enforce referential integrity.',
            'topic' => 'Keys',
            'state' => 'review',
            'interval_days' => 14,
            'due_at' => $today->addDays(6),
            'last_reviewed_at' => $today->subDays(2),
        ]);

        // Structured Topic Hierarchy + Learning Evidence (Phase 11)
        $dbRoot = SubjectTopic::create([
            'user_id' => $user->id,
            'subject_id' => $dbms->id,
            'name' => 'Relational Design',
            'description' => 'Keys, functional dependencies, and normal forms.',
        ]);
        $dbNorm = SubjectTopic::create([
            'user_id' => $user->id,
            'subject_id' => $dbms->id,
            'parent_id' => $dbRoot->id,
            'name' => '3NF & BCNF',
        ]);
        $dbKeys = SubjectTopic::create([
            'user_id' => $user->id,
            'subject_id' => $dbms->id,
            'parent_id' => $dbRoot->id,
            'name' => 'Primary & Foreign Keys',
        ]);
        $dbNorm->flashcards()->sync([$c1->id, $c2->id]);
        $dbNorm->reviewers()->sync([$rev->id]);
        $dbKeys->flashcards()->sync([$c2->id]);

        $netRoot = SubjectTopic::create([
            'user_id' => $user->id,
            'subject_id' => $net->id,
            'name' => 'Networking Fundamentals',
            'description' => 'Addressing, subnetting, and OSI layers.',
        ]);
        $netSub = SubjectTopic::create([
            'user_id' => $user->id,
            'subject_id' => $net->id,
            'parent_id' => $netRoot->id,
            'name' => 'VLSM & Subnetting',
        ]);
        $netOsi = SubjectTopic::create([
            'user_id' => $user->id,
            'subject_id' => $net->id,
            'parent_id' => $netRoot->id,
            'name' => 'OSI Model',
        ]);

        $netRev = Reviewer::create([
            'user_id' => $user->id,
            'subject_id' => $net->id,
            'title' => 'Subnetting Quick Sheet',
            'topic' => 'VLSM & Subnetting',
            'content' => 'Match host counts to smallest power-of-two subnet block.',
            'confidence_level' => 'ready',
        ]);
        $netDeck = FlashcardDeck::create([
            'user_id' => $user->id,
            'subject_id' => $net->id,
            'name' => 'Subnetting Drills',
        ]);
        $nc1 = Flashcard::create([
            'user_id' => $user->id,
            'deck_id' => $netDeck->id,
            'reviewer_id' => $netRev->id,
            'front' => 'How many usable host addresses are in a /26 subnet?',
            'back' => '62 usable hosts (64 total minus network and broadcast).',
            'state' => 'relearning',
            'interval_days' => 0,
            'lapse_count' => 2,
            'due_at' => $today->subDay(),
        ]);
        $nc2 = Flashcard::create([
            'user_id' => $user->id,
            'deck_id' => $netDeck->id,
            'reviewer_id' => $netRev->id,
            'front' => 'What is the subnet mask for /28?',
            'back' => '255.255.255.240',
            'state' => 'relearning',
            'interval_days' => 0,
            'lapse_count' => 2,
            'due_at' => $today->subDay(),
        ]);
        $netSub->flashcards()->sync([$nc1->id, $nc2->id]);
        $netSub->reviewers()->sync([$netRev->id]);

        // Seed realistic multi-day evidence so demo visitors see Strong Retention, Repeated Difficulty + overconfidence, and Insufficient Data
        $seedEvents = [
            [$dbms->id, $dbNorm->id, $c1->id, 0.85, true, 'good', 6],
            [$dbms->id, $dbNorm->id, $c2->id, 1.00, true, 'easy', 4],
            [$dbms->id, $dbNorm->id, $c1->id, 1.00, true, 'easy', 2],
            [$dbms->id, $dbNorm->id, $c2->id, 1.00, true, 'easy', 1],
            [$net->id, $netSub->id, $nc1->id, 0.45, false, 'hard', 4],
            [$net->id, $netSub->id, $nc2->id, 0.00, false, 'again', 3],
            [$net->id, $netSub->id, $nc1->id, 0.00, false, 'again', 1],
            [$net->id, $netSub->id, $nc2->id, 0.00, false, 'again', 0],
        ];
        foreach ($seedEvents as $idx => [$sid, $tid, $cid, $sc, $pos, $rating, $daysAgo]) {
            LearningEvidenceEvent::create([
                'user_id' => $user->id,
                'subject_id' => $sid,
                'subject_topic_id' => $tid,
                'source_module' => 'flashcard',
                'source_type' => LearningEvidenceEvent::SOURCE_FLASHCARD_SCHEDULED,
                'source_id' => 9000 + $idx,
                'result_score' => $sc,
                'is_positive' => $pos,
                'is_scheduled' => true,
                'rating' => $rating,
                'occurred_at' => $today->subDays($daysAgo)->addHours(10),
                'metadata' => ['flashcard_id' => $cid],
            ]);
        }

        // Seed prior snapshots so 30-day trend & improvement delta render cleanly
        TopicMasterySnapshot::create([
            'user_id' => $user->id,
            'subject_topic_id' => $dbNorm->id,
            'captured_date' => $today->subDays(6)->toDateString(),
            'algorithm_version' => TopicMasteryService::ALGORITHM_VERSION,
            'score' => 68,
            'status' => 'developing',
            'evidence_count' => 3,
        ]);
        TopicMasterySnapshot::create([
            'user_id' => $user->id,
            'subject_topic_id' => $netSub->id,
            'captured_date' => $today->subDays(4)->toDateString(),
            'algorithm_version' => TopicMasteryService::ALGORITHM_VERSION,
            'score' => 42,
            'status' => 'needs_attention',
            'evidence_count' => 3,
        ]);
        app(TopicMasteryService::class)->captureSnapshotsForTopics($user, [$dbNorm->id, $netSub->id]);

        $prep = ExamPreparation::create([
            'user_id' => $user->id,
            'task_id' => $examTask->id,
            'notes' => 'Closed-notes practical covering ERD-to-schema mapping, 3NF/BCNF decomposition, and foreign-key constraints.',
            'target_recall_percent' => 80,
        ]);
        $prep->topics()->create([
            'title' => '3NF & BCNF',
            'reviewer_id' => $rev->id,
            'deck_id' => $deck->id,
            'subject_topic_id' => $dbNorm->id,
            'is_reviewed' => false,
        ]);

        StudySession::create([
            'user_id' => $user->id,
            'subject_id' => $dbms->id,
            'task_id' => $examTask->id,
            'duration_minutes' => 50,
            'session_date' => $today->toDateString(),
            'notes' => 'Decomposed clinic appointment schema into 3NF and verified transitive dependencies.',
            'focus_rating' => 4,
        ]);

        // Phase 12 realistic missed block + locked upcoming block for isolated demo visitors
        StudyBlock::create([
            'user_id' => $user->id,
            'subject_id' => $net->id,
            'task_id' => $netTask->id,
            'scheduled_start' => $today->subDay()->setTime(19, 0),
            'scheduled_end' => $today->subDay()->setTime(20, 0),
            'planned_minutes' => 60,
            'block_type' => 'planned',
            'status' => 'scheduled',
            'is_locked' => false,
            'reason' => 'Complete remaining VLSM host allocation calculations.',
        ]);

        StudyBlock::create([
            'user_id' => $user->id,
            'subject_id' => $dbms->id,
            'task_id' => $examTask->id,
            'scheduled_start' => $today->addDay()->setTime(19, 0),
            'scheduled_end' => $today->addDay()->setTime(20, 0),
            'planned_minutes' => 60,
            'block_type' => 'manual',
            'status' => 'scheduled',
            'is_locked' => true,
            'reason' => 'Locked exam review block.',
        ]);

        return $user;
    }
}
