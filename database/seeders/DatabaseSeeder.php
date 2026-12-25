<?php

namespace Database\Seeders;

use App\Models\ExamPreparation;
use App\Models\Flashcard;
use App\Models\FlashcardDeck;
use App\Models\FlashcardReview;
use App\Models\FlashcardReviewSession;
use App\Models\LearningEvidenceEvent;
use App\Models\Reviewer;
use App\Models\StudyBlock;
use App\Models\StudySession;
use App\Models\Subject;
use App\Models\SubjectTopic;
use App\Models\Task;
use App\Models\TopicMasterySnapshot;
use App\Models\User;
use App\Models\WeeklyReflection;
use App\Services\NotificationService;
use App\Services\TopicMasteryService;
use Carbon\CarbonImmutable;
use Illuminate\Database\Seeder;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Hash;

class DatabaseSeeder extends Seeder
{
    public function run(): void
    {
        $today = CarbonImmutable::today();
        $semester = '1st Semester 2026-2027';

        $student = User::firstOrCreate(
            ['email' => 'demo@studypilot.test'],
            [
                'name' => 'Maya Santos',
                'email_verified_at' => now(),
                'password' => Hash::make('password123'),
                'program' => 'BS Information Technology',
                'semester' => $semester,
                'weekly_study_goal_hours' => 16,
            ]
        );

        // Keep seeding idempotent so re-running db:seed never destroys existing demo changes
        if ($student->studyAvailabilities()->doesntExist()) {
            foreach ([1, 2, 3, 4, 5] as $dow) {
                $student->studyAvailabilities()->create([
                    'day_of_week' => $dow,
                    'start_time' => '19:00:00',
                    'end_time' => '21:30:00',
                ]);
            }
            $student->studyAvailabilities()->create([
                'day_of_week' => 6,
                'start_time' => '10:00:00',
                'end_time' => '13:00:00',
            ]);
        }

        if ($student->subjects()->exists()) {
            if ($student->flashcardDecks()->doesntExist()) {
                $this->seedLearningDemoData($student, $today);
            }
            $this->seedPhase11LearningIntelligenceData($student, $today);
            $this->seedPhase12RecoveryDemoData($student, $today);
            app(NotificationService::class)->syncForUser($student);
            $this->command?->info('Demo student data verified and enriched idempotently.');

            return;
        }

        $subjectsData = [
            [
                'name' => 'Database Management Systems',
                'code' => 'IT 301',
                'instructor' => 'Prof. Ricardo Mendoza',
                'schedule' => 'Mon / Wed · 9:00 AM – 10:30 AM',
                'difficulty_level' => 'Hard',
                'color' => '#0F6E5C',
                'semester' => $semester,
                'description' => 'Relational modeling, normalization, SQL query optimization, transactions, and indexing.',
            ],
            [
                'name' => 'Computer Networking',
                'code' => 'IT 304',
                'instructor' => 'Engr. Clarissa Reyes',
                'schedule' => 'Tue / Thu · 10:30 AM – 12:00 PM',
                'difficulty_level' => 'Hard',
                'color' => '#B91C1C',
                'semester' => $semester,
                'description' => 'OSI & TCP/IP layers, IPv4 subnetting, routing protocols, VLANs, and packet troubleshooting.',
            ],
            [
                'name' => 'Web Development',
                'code' => 'IT 307',
                'instructor' => 'Prof. Daniel Villanueva',
                'schedule' => 'Mon / Wed · 1:30 PM – 3:00 PM',
                'difficulty_level' => 'Moderate',
                'color' => '#1D4ED8',
                'semester' => $semester,
                'description' => 'Full-stack architecture with REST APIs, reactive frontends, authentication, and deployment.',
            ],
            [
                'name' => 'Information Assurance & Security',
                'code' => 'IT 310',
                'instructor' => 'Dr. Elena Cruz',
                'schedule' => 'Fri · 8:00 AM – 11:00 AM',
                'difficulty_level' => 'Moderate',
                'color' => '#6D28D9',
                'semester' => $semester,
                'description' => 'Security governance, CIA Triad, risk management, cryptography, and secure SDLC.',
            ],
            [
                'name' => 'Human-Computer Interaction',
                'code' => 'IT 312',
                'instructor' => 'Prof. Paolo Aquino',
                'schedule' => 'Tue / Thu · 2:00 PM – 3:30 PM',
                'difficulty_level' => 'Easy',
                'color' => '#C2410C',
                'semester' => $semester,
                'description' => 'User research, wireframing, usability heuristics, accessibility, and interactive prototyping.',
            ],
        ];

        $subjects = [];
        foreach ($subjectsData as $item) {
            $subjects[$item['code']] = Subject::create([...$item, 'user_id' => $student->id]);
        }

        // Tasks (mix of overdue, critical, needs attention, safe, and completed)
        $tasksData = [
            // Overdue task
            [
                'code' => 'IT 304',
                'title' => 'VLSM Subnetting Lab Worksheet',
                'description' => 'Calculate host ranges, broadcast addresses, and subnet masks for 4 campus departments.',
                'task_type' => 'Assignment',
                'priority' => 'High',
                'difficulty' => 'Hard',
                'due_date' => $today->subDays(2)->toDateString(),
                'estimated_hours' => 2.5,
                'progress' => 35,
                'status' => 'In Progress',
                'notes' => 'Completed Building A and B; still need to double-check Building C wildcard mask.',
                'subtasks' => [
                    ['Verify total host requirements', true],
                    ['Design VLSM table for Buildings A & B', true],
                    ['Complete Buildings C & D allocations', false],
                    ['Export PDF and upload to LMS', false],
                ],
            ],
            // Critical (due tomorrow, hard, low progress)
            [
                'code' => 'IT 301',
                'title' => 'Finish Database ERD & Schema',
                'description' => 'Normalized 3NF Entity-Relationship Diagram for the university clinic reservation case study.',
                'task_type' => 'Project',
                'priority' => 'High',
                'difficulty' => 'Hard',
                'due_date' => $today->addDay()->toDateString(),
                'estimated_hours' => 4.0,
                'progress' => 20,
                'status' => 'In Progress',
                'notes' => 'Need to resolve many-to-many relation between appointments and lab tests.',
                'subtasks' => [
                    ['List core entities & attributes', true],
                    ['Normalize tables to 3NF', false],
                    ['Draw crow’s foot ERD in draw.io', false],
                    ['Write CREATE TABLE SQL script', false],
                ],
            ],
            // Needs attention (quiz in 2 days)
            [
                'code' => 'IT 304',
                'title' => 'Networking Midterm Quiz Preparation',
                'description' => 'Timed quiz covering OSI layer encapsulation, TCP vs UDP, and CIDR notation.',
                'task_type' => 'Quiz',
                'priority' => 'High',
                'difficulty' => 'Hard',
                'due_date' => $today->addDays(2)->toDateString(),
                'estimated_hours' => 3.0,
                'progress' => 40,
                'status' => 'In Progress',
                'notes' => 'Focus heavily on fast binary-to-decimal subnetting drills.',
                'subtasks' => [
                    ['Review OSI 7-layer functions', true],
                    ['Practice 10 CIDR drills', false],
                    ['Complete sample quiz set', false],
                ],
            ],
            // Needs attention (due in 3 days)
            [
                'code' => 'IT 307',
                'title' => 'REST API Authentication Module',
                'description' => 'Implement Sanctum login, register, token logout, and protected routes with validation.',
                'task_type' => 'Project',
                'priority' => 'Medium',
                'difficulty' => 'Moderate',
                'due_date' => $today->addDays(3)->toDateString(),
                'estimated_hours' => 3.5,
                'progress' => 45,
                'status' => 'In Progress',
                'notes' => 'Backend endpoints done; finish Vue route guard and validation errors.',
                'subtasks' => [
                    ['Configure Sanctum routes', true],
                    ['Build Pinia auth store', true],
                    ['Test unauthorized redirect', false],
                ],
            ],
            // Upcoming within week (Moderate)
            [
                'code' => 'IT 310',
                'title' => 'CIA Triad & Threat Modeling Report',
                'description' => '3-page analysis applying Confidentiality, Integrity, and Availability to an e-commerce app.',
                'task_type' => 'Report',
                'priority' => 'Medium',
                'difficulty' => 'Moderate',
                'due_date' => $today->addDays(5)->toDateString(),
                'estimated_hours' => 2.0,
                'progress' => 30,
                'status' => 'Pending',
                'notes' => 'Include STRIDE table and remediation priorities.',
                'subtasks' => [
                    ['Outline attack surface', true],
                    ['Draft CIA impact matrix', false],
                    ['Proofread citations', false],
                ],
            ],
            // Safe (far deadline)
            [
                'code' => 'IT 312',
                'title' => 'Heuristic Evaluation Slide Deck',
                'description' => 'Present Nielsen’s 10 usability heuristics applied to a campus mobile portal.',
                'task_type' => 'Presentation',
                'priority' => 'Low',
                'difficulty' => 'Easy',
                'due_date' => $today->addDays(9)->toDateString(),
                'estimated_hours' => 2.0,
                'progress' => 60,
                'status' => 'In Progress',
                'notes' => 'Already annotated screenshots; just polish summary slide.',
                'subtasks' => [
                    ['Capture 6 key app screens', true],
                    ['Score severity ratings', true],
                    ['Rehearse 5-minute script', false],
                ],
            ],
            [
                'code' => 'IT 301',
                'title' => 'SQL Indexing & Query Plan Study',
                'description' => 'Compare EXPLAIN ANALYZE output before and after adding composite indexes.',
                'task_type' => 'Research',
                'priority' => 'Medium',
                'difficulty' => 'Moderate',
                'due_date' => $today->addDays(11)->toDateString(),
                'estimated_hours' => 2.0,
                'progress' => 15,
                'status' => 'Pending',
                'notes' => null,
                'subtasks' => [],
            ],
            [
                'code' => 'IT 310',
                'title' => 'Cryptography Midterm Exam',
                'description' => 'Comprehensive exam on symmetric vs asymmetric encryption, hashing, and TLS handshakes.',
                'task_type' => 'Exam',
                'priority' => 'High',
                'difficulty' => 'Hard',
                'due_date' => $today->addDays(6)->toDateString(),
                'estimated_hours' => 5.0,
                'progress' => 25,
                'status' => 'Pending',
                'notes' => 'Review RSA key exchange steps and SHA-256 properties.',
                'subtasks' => [],
            ],
            // Completed tasks (for realistic completion rate & analytics!)
            [
                'code' => 'IT 301',
                'title' => 'Relational Algebra Problem Set',
                'description' => 'Selection, projection, join, and division operations on sample student tables.',
                'task_type' => 'Assignment',
                'priority' => 'Medium',
                'difficulty' => 'Moderate',
                'due_date' => $today->subDays(4)->toDateString(),
                'estimated_hours' => 1.5,
                'progress' => 100,
                'status' => 'Completed',
                'completed_at' => $today->subDays(5),
                'notes' => 'Scored 19/20!',
                'subtasks' => [],
            ],
            [
                'code' => 'IT 307',
                'title' => 'Responsive Grid Landing Page',
                'description' => 'Mobile-first Tailwind CSS layout exercise with accessible navigation.',
                'task_type' => 'Assignment',
                'priority' => 'Low',
                'difficulty' => 'Easy',
                'due_date' => $today->subDays(6)->toDateString(),
                'estimated_hours' => 2.0,
                'progress' => 100,
                'status' => 'Completed',
                'completed_at' => $today->subDays(7),
                'notes' => null,
                'subtasks' => [],
            ],
            [
                'code' => 'IT 312',
                'title' => 'User Persona & Journey Map',
                'description' => 'Create two student personas with empathy maps and pain points.',
                'task_type' => 'Report',
                'priority' => 'Medium',
                'difficulty' => 'Easy',
                'due_date' => $today->subDays(3)->toDateString(),
                'estimated_hours' => 1.5,
                'progress' => 100,
                'status' => 'Completed',
                'completed_at' => $today->subDays(3),
                'notes' => null,
                'subtasks' => [],
            ],
            [
                'code' => 'IT 301',
                'title' => 'Week 3 SQL Joins Quiz',
                'description' => 'INNER, LEFT, RIGHT, and self joins.',
                'task_type' => 'Quiz',
                'priority' => 'Medium',
                'difficulty' => 'Easy',
                'due_date' => $today->subDays(8)->toDateString(),
                'estimated_hours' => 1.0,
                'progress' => 100,
                'status' => 'Completed',
                'completed_at' => $today->subDays(9),
                'notes' => null,
                'subtasks' => [],
            ],
        ];

        $tasks = [];
        foreach ($tasksData as $td) {
            $subtasks = $td['subtasks'] ?? [];
            $code = $td['code'];
            unset($td['subtasks'], $td['code']);

            $task = Task::create([
                ...$td,
                'user_id' => $student->id,
                'subject_id' => $subjects[$code]->id,
            ]);

            foreach ($subtasks as [$stTitle, $stDone]) {
                $task->subtasks()->create([
                    'title' => $stTitle,
                    'is_completed' => $stDone,
                ]);
            }

            $tasks[$task->title] = $task;
        }

        // Reviewers (including weak topics for Weak Topic Detection)
        $reviewersData = [
            [
                'code' => 'IT 301',
                'title' => 'Normal Forms Cheat Sheet',
                'topic' => 'Database Normalization (1NF–BCNF)',
                'content' => "1NF: Atomic column values, no repeating groups.\n2NF: 1NF + no partial dependencies on composite primary keys.\n3NF: 2NF + no transitive dependencies (non-key -> non-key).\nBCNF: Every determinant must be a candidate key.",
                'tags' => ['normalization', 'erd', 'midterms'],
                'confidence_level' => 'little',
                'last_reviewed_at' => $today->subDays(2),
            ],
            [
                'code' => 'IT 304',
                'title' => 'IPv4 Subnetting & CIDR Notes',
                'topic' => 'VLSM & Subnetting Calculations',
                'content' => "Magic number = 256 - subnet octet.\n/24 = 254 usable hosts\n/25 = 126 usable hosts\n/26 = 62 usable hosts\n/27 = 30 usable hosts\nAlways allocate largest subnet requirements first!",
                'tags' => ['subnetting', 'cidr', 'quiz'],
                'confidence_level' => 'not_understood',
                'last_reviewed_at' => null,
            ],
            [
                'code' => 'IT 310',
                'title' => 'Core Security Principles',
                'topic' => 'CIA Triad & Threat Modeling',
                'content' => "Confidentiality: Prevent unauthorized disclosure (encryption, RBAC).\nIntegrity: Prevent unauthorized modification (hashing, signatures).\nAvailability: Ensure reliable access (redundancy, DDoS protection).",
                'tags' => ['security', 'cia-triad', 'exam'],
                'confidence_level' => 'little',
                'last_reviewed_at' => $today->subDays(4),
            ],
            [
                'code' => 'IT 301',
                'title' => 'ACID Transactions Guide',
                'topic' => 'Atomicity, Consistency, Isolation, Durability',
                'content' => "Atomicity: All or nothing.\nConsistency: Valid state transitions.\nIsolation: Concurrent transactions do not interfere.\nDurability: Committed changes survive crashes.",
                'tags' => ['sql', 'transactions'],
                'confidence_level' => 'can_explain',
                'last_reviewed_at' => $today->subDay(),
            ],
            [
                'code' => 'IT 307',
                'title' => 'HTTP Status Codes & REST Verbs',
                'topic' => 'REST API Design Standards',
                'content' => "200 OK, 201 Created, 204 No Content, 400 Bad Request, 401 Unauthenticated, 403 Forbidden, 404 Not Found, 422 Validation Error.\nKeep resources plural and stateless.",
                'tags' => ['api', 'rest', 'backend'],
                'confidence_level' => 'ready',
                'last_reviewed_at' => $today->subDay(),
            ],
            [
                'code' => 'IT 312',
                'title' => 'Nielsen’s 10 Heuristics',
                'topic' => 'Usability Evaluation Principles',
                'content' => 'Visibility of system status, match with real world, user control & freedom, consistency & standards, error prevention, recognition rather than recall, flexibility, minimalist design.',
                'tags' => ['ux', 'heuristics', 'presentation'],
                'confidence_level' => 'ready',
                'last_reviewed_at' => $today->subDays(2),
            ],
            [
                'code' => 'IT 304',
                'title' => 'OSI 7-Layer Summary',
                'topic' => 'OSI vs TCP/IP Reference Models',
                'content' => 'Physical, Data Link (Frames/MAC), Network (Packets/IP), Transport (Segments/TCP-UDP), Session, Presentation, Application.',
                'tags' => ['osi', 'protocols'],
                'confidence_level' => 'can_explain',
                'last_reviewed_at' => $today->subDays(3),
            ],
        ];

        $reviewers = [];
        foreach ($reviewersData as $rd) {
            $code = $rd['code'];
            unset($rd['code']);

            $rev = Reviewer::create([
                ...$rd,
                'user_id' => $student->id,
                'subject_id' => $subjects[$code]->id,
            ]);
            $reviewers[$rev->topic] = $rev;
        }

        // Study sessions — intentionally NO session for IT 304 this week so Study Time Balance highlights it!
        $weekStart = $today->startOfWeek();
        $sessionsData = [
            // This week
            ['IT 301', 'Finish Database ERD & Schema', null, 75, $weekStart->toDateString(), 'Drafted initial entities and foreign keys.', 5],
            ['IT 307', 'REST API Authentication Module', null, 90, $weekStart->toDateString(), 'Completed Sanctum auth API endpoints and tests.', 4],
            ['IT 312', 'Heuristic Evaluation Slide Deck', null, 45, $weekStart->addDays(1)->toDateString(), 'Annotated mobile screenshots.', 4],
            ['IT 301', null, 'Atomicity, Consistency, Isolation, Durability', 60, $weekStart->addDays(1)->toDateString(), 'Practiced isolation level examples.', 5],
            ['IT 310', null, 'CIA Triad & Threat Modeling', 40, $weekStart->addDays(2)->toDateString(), 'Outlined STRIDE threats for case study.', 3],
            ['IT 307', 'REST API Authentication Module', 'REST API Design Standards', 50, $today->toDateString(), 'Polished error handling on Axios interceptor.', 4],
            // Past 5 weeks for realistic trend chart
            ['IT 301', null, null, 110, $today->subDays(8)->toDateString(), 'SQL joins practice.', 4],
            ['IT 304', null, null, 85, $today->subDays(9)->toDateString(), 'OSI model lecture recap.', 3],
            ['IT 307', null, null, 120, $today->subDays(11)->toDateString(), 'Built responsive dashboard layout.', 5],
            ['IT 310', null, null, 60, $today->subDays(15)->toDateString(), 'Reviewed security policies.', 4],
            ['IT 301', null, null, 95, $today->subDays(17)->toDateString(), 'Relational algebra exercises.', 4],
            ['IT 312', null, null, 70, $today->subDays(22)->toDateString(), 'User interview synthesis.', 5],
            ['IT 307', null, null, 140, $today->subDays(24)->toDateString(), 'Vue composition API deep dive.', 5],
            ['IT 304', null, null, 65, $today->subDays(29)->toDateString(), 'Binary conversion warmup.', 3],
            ['IT 301', null, null, 100, $today->subDays(31)->toDateString(), 'Chapter 1-2 textbook notes.', 4],
            ['IT 310', null, null, 55, $today->subDays(35)->toDateString(), 'Intro to infosec definitions.', 4],
        ];

        foreach ($sessionsData as [$code, $taskTitle, $reviewerTopic, $mins, $date, $notes, $rating]) {
            StudySession::create([
                'user_id' => $student->id,
                'subject_id' => $subjects[$code]->id,
                'task_id' => $taskTitle && isset($tasks[$taskTitle]) ? $tasks[$taskTitle]->id : null,
                'reviewer_id' => $reviewerTopic && isset($reviewers[$reviewerTopic]) ? $reviewers[$reviewerTopic]->id : null,
                'duration_minutes' => $mins,
                'session_date' => $date > $today->toDateString() ? $today->toDateString() : $date,
                'notes' => $notes,
                'focus_rating' => $rating,
            ]);
        }

        // Seed Phase 6B learning fixtures, Phase 11 Learning Intelligence, and Phase 12 recovery blocks
        $this->seedLearningDemoData($student, $today);
        $this->seedPhase11LearningIntelligenceData($student, $today);
        $this->seedPhase12RecoveryDemoData($student, $today);

        // Generate smart notifications and achievements immediately
        app(NotificationService::class)->syncForUser($student);
    }

    private function seedLearningDemoData(User $student, CarbonImmutable $today): void
    {
        $subjectsByCode = $student->subjects()->get()->keyBy('code');
        $reviewersByTopic = $student->reviewers()->get()->keyBy('topic');
        if ($subjectsByCode->isEmpty()) {
            return;
        }

        $deckSpecs = [
            ['IT 301', 'Database Normalization & SQL', 'Core normalization rules, keys, and indexing flashcards.'],
            ['IT 304', 'VLSM & OSI Networking', 'Subnetting math, OSI layers, and transport protocols.'],
            ['IT 310', 'CIA Triad & Cryptography', 'Midterm security governance and cryptography recall cards.'],
        ];

        $decks = [];
        foreach ($deckSpecs as [$code, $name, $desc]) {
            if (! isset($subjectsByCode[$code])) {
                continue;
            }
            $decks[$code] = FlashcardDeck::create([
                'user_id' => $student->id,
                'subject_id' => $subjectsByCode[$code]->id,
                'name' => $name,
                'description' => $desc,
            ]);
        }

        $cardRows = [
            ['IT 301', 'Normalization', 'What condition must a table satisfy to be in 2NF?', 'It must be in 1NF and have no partial dependencies on a composite primary key.', 'Think about composite keys.', 'review', 7, 1, 2, 0, $today->addDays(2)],
            ['IT 301', 'Normalization', 'What distinguishes 3NF from 2NF?', 'No non-key attribute depends transitively on the primary key.', null, 'review', 3, 0, 1, 0, $today->subDay()],
            ['IT 301', 'SQL Indexing', 'When can a composite B-tree index on (a, b) be used for lookup?', 'When the query filters on column a alone, or both a and b (leftmost prefix rule).', 'Leftmost prefix.', 'new', 0, 0, 0, 0, null],
            ['IT 304', 'IPv4 Subnetting', 'How many usable host addresses exist in a /26 subnet?', '62 usable hosts (2^6 - 2 = 64 - 2).', 'Subtract network and broadcast.', 'relearning', 0, 0, 4, 2, $today->subHour()],
            ['IT 304', 'IPv4 Subnetting', 'What is the subnet mask for CIDR /28?', '255.255.255.240', null, 'review', 1, 0, 2, 1, $today->subDays(2)],
            ['IT 304', 'OSI Model', 'Which OSI layer handles logical addressing and routing?', 'Layer 3 — Network Layer (e.g., IPv4, IPv6).', null, 'learning', 0, 1, 1, 0, $today->subMinutes(5)],
            ['IT 310', 'CIA Triad', 'What are the three pillars of the CIA Triad?', 'Confidentiality, Integrity, and Availability.', null, 'review', 3, 0, 2, 0, $today->subDay()],
            ['IT 310', 'Cryptography', 'How does asymmetric encryption differ from symmetric encryption?', 'Asymmetric uses a public/private key pair; symmetric uses one shared secret key.', null, 'review', 1, 0, 1, 0, $today],
            ['IT 310', 'Cryptography', 'What property ensures a message hash cannot feasibly match two different inputs?', 'Collision resistance.', null, 'new', 0, 0, 0, 0, null],
        ];

        $seededCards = [];
        foreach ($cardRows as [$code, $topic, $front, $back, $hint, $state, $interval, $step, $reps, $lapses, $due]) {
            if (! isset($decks[$code])) {
                continue;
            }
            $reviewer = $reviewersByTopic->first(fn ($r) => str_contains(strtolower($r->topic), strtolower(explode(' ', $topic)[0])));
            $seededCards[] = Flashcard::create([
                'user_id' => $student->id,
                'deck_id' => $decks[$code]->id,
                'reviewer_id' => $reviewer && $reviewer->subject_id === $decks[$code]->subject_id ? $reviewer->id : null,
                'front' => $front,
                'back' => $back,
                'hint' => $hint,
                'topic' => $topic,
                'state' => $state,
                'interval_days' => $interval,
                'learning_step' => $step,
                'repetition_count' => $reps,
                'lapse_count' => $lapses,
                'due_at' => $due,
                'last_reviewed_at' => $reps > 0 ? $today->subDays(2) : null,
                'version' => max(1, $reps + 1),
            ]);
        }

        // One completed historical review session with 6 scheduled reviews so Retention tab shows real data
        if (isset($decks['IT 310']) && count($seededCards) >= 6) {
            $session = FlashcardReviewSession::create([
                'user_id' => $student->id,
                'deck_id' => $decks['IT 310']->id,
                'mode' => 'scheduled',
                'status' => 'completed',
                'started_at' => $today->subDays(2)->setTime(19, 30),
                'completed_at' => $today->subDays(2)->setTime(19, 39),
                'duration_seconds' => 540,
                'cards_reviewed' => 6,
            ]);
            $sampleRatings = ['good', 'easy', 'again', 'hard', 'good', 'good'];
            foreach (array_slice($seededCards, 0, 6) as $i => $c) {
                FlashcardReview::create([
                    'user_id' => $student->id,
                    'flashcard_id' => $c->id,
                    'review_session_id' => $session->id,
                    'idempotency_key' => "demo-seed-{$c->id}-{$i}",
                    'is_scheduled' => true,
                    'rating' => $sampleRatings[$i],
                    'prev_state' => 'learning',
                    'next_state' => $c->state,
                    'prev_interval_days' => 0,
                    'next_interval_days' => $c->interval_days,
                    'prev_due_at' => $today->subDays(3),
                    'next_due_at' => $c->due_at,
                    'reviewed_at' => $today->subDays(2)->setTime(19, 30 + $i),
                    'algorithm_version' => 'interval-v1',
                ]);
            }
        }

        // Attach ExamPreparation workspace to the seeded Cryptography Midterm Exam task
        $examTask = $student->tasks()->where('task_type', 'Exam')->first();
        if ($examTask && isset($decks['IT 310'])) {
            $prep = ExamPreparation::firstOrCreate(
                ['task_id' => $examTask->id],
                ['user_id' => $student->id, 'notes' => 'Closed-notes exam covering CIA Triad, symmetric vs asymmetric crypto, and hashing.', 'target_recall_percent' => 80]
            );
            if ($prep->topics()->doesntExist()) {
                $prep->topics()->createMany([
                    ['title' => 'CIA Triad & Threat Modeling', 'is_reviewed' => true, 'reviewed_at' => $today->subDay(), 'deck_id' => $decks['IT 310']->id],
                    ['title' => 'Symmetric vs Asymmetric Encryption', 'is_reviewed' => false, 'deck_id' => $decks['IT 310']->id],
                    ['title' => 'Hash Functions & Collision Resistance', 'is_reviewed' => false, 'deck_id' => $decks['IT 310']->id],
                ]);
            }
        }
    }

    /**
     * Idempotently enrich the student workspace with realistic BSIT 3rd-year topic hierarchies,
     * authentic university-level flashcards & reviewers, multi-day recall history, mastery snapshots,
     * and weekly reflections. Safe to re-run without duplicating records.
     */
    private function seedPhase11LearningIntelligenceData(User $student, CarbonImmutable $today): void
    {
        $subjects = $student->subjects()->get()->keyBy('code');
        if ($subjects->isEmpty()) {
            return;
        }

        // 1. Additional realistic reviewers for Web Dev, Networking, and HCI (idempotent by subject + title)
        $extraReviewers = [
            [
                'code' => 'IT 307',
                'title' => 'Vue 3 Composition API & Pinia Patterns',
                'topic' => 'Reactive Frontend State & Composables',
                'content' => "Use ref() for primitives and computed() for derived values.\nKeep Pinia stores focused on shared auth/app state rather than duplicating page-local form state.\nAlways clean up window/document listeners in onBeforeUnmount().",
                'tags' => ['vue3', 'pinia', 'frontend'],
                'confidence_level' => 'ready',
                'last_reviewed_at' => $today->subDays(2),
            ],
            [
                'code' => 'IT 304',
                'title' => 'OSPF Link-State & Area 0 Notes',
                'topic' => 'Dynamic Routing with OSPF',
                'content' => "OSPF uses Dijkstra's Shortest Path First (SPF) algorithm with cost = Reference Bandwidth / Interface Bandwidth.\nAll non-backbone areas must connect to Area 0 (Backbone Area).\nHello timer on broadcast links defaults to 10s; Dead timer is 40s.",
                'tags' => ['ospf', 'routing', 'cisco'],
                'confidence_level' => 'little',
                'last_reviewed_at' => $today->subDays(5),
            ],
            [
                'code' => 'IT 312',
                'title' => 'WCAG 2.2 AA Practical Checklist',
                'topic' => 'Web Accessibility & Keyboard Focus',
                'content' => "Normal text contrast >= 4.5:1; large text & UI components >= 3:1.\nNever rely on color alone to convey status—pair with icon + text.\nMinimum interactive target size: 24x24 CSS px (44x44 recommended on touch).\nUse native <button> and preserve visible :focus-visible rings.",
                'tags' => ['wcag', 'a11y', 'ux'],
                'confidence_level' => 'can_explain',
                'last_reviewed_at' => $today->subDays(3),
            ],
            [
                'code' => 'IT 310',
                'title' => 'TLS 1.3 & Public-Key Cryptography Summary',
                'topic' => 'Symmetric vs Asymmetric Encryption & TLS',
                'content' => "AES-256-GCM provides fast authenticated symmetric encryption for bulk payloads.\nRSA / ECDHE handles key exchange and authentication during the TLS handshake.\nSHA-256 is a one-way cryptographic hash; never encrypt passwords when salted password hashing (Argon2id/bcrypt) is required.",
                'tags' => ['tls', 'cryptography', 'midterms'],
                'confidence_level' => 'can_explain',
                'last_reviewed_at' => $today->subDays(4),
            ],
        ];

        foreach ($extraReviewers as $er) {
            if (! isset($subjects[$er['code']])) {
                continue;
            }
            Reviewer::firstOrCreate(
                [
                    'user_id' => $student->id,
                    'subject_id' => $subjects[$er['code']]->id,
                    'title' => $er['title'],
                ],
                [
                    'topic' => $er['topic'],
                    'content' => $er['content'],
                    'tags' => $er['tags'],
                    'confidence_level' => $er['confidence_level'],
                    'last_reviewed_at' => $er['last_reviewed_at'],
                ]
            );
        }

        // 2. Structured subject-topic hierarchy across all 5 BSIT subjects
        $hierarchySpec = [
            'IT 301' => [
                ['Relational Data Modeling', 'Entity modeling, cardinalities, keys, and normal forms.', [
                    ['Entity-Relationship Diagrams (ERD)', 'Crow’s foot notation, weak entities, and associative tables.'],
                    ['Normalization (1NF–BCNF)', 'Eliminating repeating groups, partial dependencies, and transitive dependencies.'],
                ]],
                ['Storage, Queries & Transactions', 'B-tree indexes, execution plans, and concurrency control.', [
                    ['SQL Indexing & Query Plans', 'Composite leftmost prefix rule, selectivity, and EXPLAIN output.'],
                    ['ACID Transactions & Isolation Levels', 'Atomicity, isolation anomalies (dirty/phantom reads), and row locking.'],
                ]],
            ],
            'IT 304' => [
                ['Networking Fundamentals', 'Encapsulation, addressing, and transport protocols.', [
                    ['OSI & TCP/IP Reference Models', 'Layer-by-layer PDUs, protocols, and encapsulation boundaries.'],
                    ['IPv4 VLSM & Subnetting', 'CIDR block sizing, subnet masks, host ranges, and broadcast addresses.'],
                ]],
                ['Enterprise Routing & Switching', 'Interior gateway protocols and layer-2 segmentation.', [
                    ['Dynamic Routing (OSPF & RIP)', 'Link-state advertisements, SPF cost metric, and Area 0 design.'],
                    ['VLANs & 802.1Q Trunking', 'Broadcast domain segmentation and inter-VLAN routing.'],
                ]],
            ],
            'IT 307' => [
                ['Backend API Engineering', 'Stateless HTTP contracts, validation, and authentication.', [
                    ['REST API Design & HTTP Semantics', 'Idempotent methods, status codes, and resource boundaries.'],
                    ['Token & Session Authentication (Sanctum)', 'SPA cookies vs bearer tokens, CSRF protection, and rate limiting.'],
                ]],
                ['Reactive Frontend Architecture', 'Component state flow and client-side routing.', [
                    ['Vue 3 Composition API & Pinia', 'Reactivity primitives, computed caching, and modular stores.'],
                ]],
            ],
            'IT 310' => [
                ['Security Governance & Risk', 'Security principles, risk matrices, and threat modeling.', [
                    ['CIA Triad & STRIDE Threat Modeling', 'Confidentiality, integrity, availability, and threat enumeration.'],
                ]],
                ['Applied Cryptography', 'Ciphers, key exchange, message integrity, and transport security.', [
                    ['Symmetric vs Asymmetric Encryption', 'AES block modes, RSA/ECC key pairs, and hybrid encryption.'],
                    ['Cryptographic Hashing & TLS Handshakes', 'Collision resistance, salted password hashes, and TLS 1.3 handshake.'],
                ]],
            ],
            'IT 312' => [
                ['Usability & Inclusive Design', 'Heuristic inspection and WCAG compliance.', [
                    ['Nielsen’s 10 Usability Heuristics', 'Evaluating system status, error prevention, and recognition over recall.'],
                    ['WCAG 2.2 Web Accessibility', 'Color contrast, keyboard operability, ARIA semantics, and target sizes.'],
                ]],
            ],
        ];

        $topics = [];
        foreach ($hierarchySpec as $code => $roots) {
            if (! isset($subjects[$code])) {
                continue;
            }
            $subject = $subjects[$code];
            foreach ($roots as $rIdx => [$rootName, $rootDesc, $children]) {
                $root = SubjectTopic::firstOrCreate(
                    ['user_id' => $student->id, 'subject_id' => $subject->id, 'name' => $rootName],
                    ['parent_id' => null, 'description' => $rootDesc, 'display_order' => $rIdx + 1]
                );
                $topics[$rootName] = $root;

                foreach ($children as $cIdx => [$childName, $childDesc]) {
                    $child = SubjectTopic::firstOrCreate(
                        ['user_id' => $student->id, 'subject_id' => $subject->id, 'name' => $childName],
                        ['parent_id' => $root->id, 'description' => $childDesc, 'display_order' => $cIdx + 1]
                    );
                    $topics[$childName] = $child;
                }
            }
        }

        // 3. Ensure realistic decks exist across all 5 subjects
        $extraDecks = [
            ['IT 301', 'Database Normalization & SQL', 'Core normalization rules, keys, transactions, and indexing flashcards.'],
            ['IT 304', 'VLSM & OSI Networking', 'Subnetting math, OSI layers, OSPF routing, and VLAN switching.'],
            ['IT 307', 'Full-Stack Laravel & Vue 3', 'REST HTTP contracts, Sanctum authentication, and Vue 3 reactivity.'],
            ['IT 310', 'CIA Triad & Cryptography', 'Midterm security governance, STRIDE, ciphers, and TLS 1.3 recall cards.'],
            ['IT 312', 'Usability Heuristics & WCAG 2.2', 'Nielsen heuristics and practical web accessibility guidelines.'],
        ];

        $decks = [];
        foreach ($extraDecks as [$code, $name, $desc]) {
            if (! isset($subjects[$code])) {
                continue;
            }
            $decks[$code] = FlashcardDeck::firstOrCreate(
                ['user_id' => $student->id, 'subject_id' => $subjects[$code]->id, 'name' => $name],
                ['description' => $desc]
            );
        }

        // Link each subject deck to its primary parent topics (shows topic chips on deck rows & linked decks in drawers)
        $deckTopicLinks = [
            'IT 301' => ['Relational Data Modeling', 'Storage, Queries & Transactions'],
            'IT 304' => ['Networking Fundamentals', 'Enterprise Routing & Switching'],
            'IT 307' => ['Backend API Engineering', 'Reactive Frontend Architecture'],
            'IT 310' => ['Security Governance & Risk', 'Applied Cryptography'],
            'IT 312' => ['Usability & Inclusive Design'],
        ];
        foreach ($deckTopicLinks as $code => $topicNames) {
            if (! isset($decks[$code])) {
                continue;
            }
            $ids = collect($topicNames)->map(fn ($n) => $topics[$n]->id ?? null)->filter()->all();
            if ($ids !== []) {
                $decks[$code]->subjectTopics()->syncWithoutDetaching($ids);
            }
        }

        // 4. Add authentic university-level flashcards across topics (idempotent by deck + front)
        $extraCardsSpec = [
            // IT 301 — Normalization & ACID
            ['IT 301', 'Normalization (1NF–BCNF)', 'What is the difference between 3NF and Boyce-Codd Normal Form (BCNF)?', 'In BCNF, every determinant must be a candidate key—even when a non-prime attribute determines part of a candidate key.', 'Every determinant is a candidate key.', 'review', 14, 4, 0, $today->addDays(5)],
            ['IT 301', 'ACID Transactions & Isolation Levels', 'Which SQL isolation anomaly occurs when a transaction reads uncommitted changes from another transaction?', 'Dirty Read (prevented at Read Committed and higher isolation levels).', 'Uncommitted data.', 'review', 14, 5, 0, $today->addDays(7)],
            ['IT 301', 'ACID Transactions & Isolation Levels', 'What does SELECT ... FOR UPDATE accomplish inside a MySQL InnoDB transaction?', 'It acquires an exclusive row lock on matching rows until the transaction commits or rolls back, preventing race conditions.', 'Row-level locking.', 'review', 14, 4, 0, $today->addDays(6)],
            ['IT 301', 'ACID Transactions & Isolation Levels', 'Why does Durability in ACID rely on a Write-Ahead Log (redo log)?', 'Changes are persisted sequentially to the redo log before confirming COMMIT so committed transactions survive sudden crashes.', 'Redo log on disk.', 'review', 7, 3, 0, $today->addDays(3)],
            ['IT 301', 'SQL Indexing & Query Plans', 'Why can adding too many secondary indexes slow down a write-heavy table?', 'Every INSERT, UPDATE, or DELETE affecting indexed columns must also maintain each B-tree index structure on disk.', 'Write amplification.', 'new', 0, 0, 0, null],

            // IT 304 — Subnetting (struggling!) & OSI & OSPF
            ['IT 304', 'IPv4 VLSM & Subnetting', 'Given 192.168.10.0/24, what is the network address of the third /26 subnet?', '192.168.10.128/26 (subnets increment by 64: .0, .64, .128, .192).', 'Block size = 256 - 192 = 64.', 'relearning', 0, 4, 2, $today->subHours(3)],
            ['IT 304', 'IPv4 VLSM & Subnetting', 'Why should VLSM allocations always start with the department requiring the largest host count?', 'Allocating largest blocks first keeps subnet boundaries aligned on power-of-two blocks and prevents overlapping ranges.', 'Alignment & zero overlap.', 'relearning', 0, 3, 2, $today->subHours(2)],
            ['IT 304', 'OSI & TCP/IP Reference Models', 'What is the Protocol Data Unit (PDU) name at OSI Layer 2 vs Layer 3 vs Layer 4?', 'Layer 2: Frame · Layer 3: Packet · Layer 4: Segment (TCP) / Datagram (UDP).', 'Frame -> Packet -> Segment.', 'review', 7, 3, 0, $today->subDays(3)],
            ['IT 304', 'Dynamic Routing (OSPF & RIP)', 'How does OSPF calculate the default metric (cost) for a router interface?', 'Cost = Reference Bandwidth (default 100 Mbps) / Interface Bandwidth; lower cost paths are preferred.', 'Reference / Interface.', 'review', 3, 2, 1, $today->subDay()],
            ['IT 304', 'VLANs & 802.1Q Trunking', 'What does an IEEE 802.1Q trunk link add to Ethernet frames crossing between switches?', 'A 4-byte VLAN tag carrying the 12-bit VLAN ID so switches keep traffic segmented across shared uplinks.', '4-byte tag.', 'new', 0, 0, 0, null],

            // IT 307 — REST & Sanctum & Vue 3
            ['IT 307', 'REST API Design & HTTP Semantics', 'When should an API return HTTP 409 Conflict instead of 422 Unprocessable Content?', 'Use 409 when a valid request conflicts with current server state (e.g., stale version lock); use 422 for field validation errors.', 'State conflict vs input validation.', 'review', 30, 5, 0, $today->addDays(12)],
            ['IT 307', 'REST API Design & HTTP Semantics', 'Why is HTTP PUT considered idempotent while HTTP POST is not?', 'Repeating the same PUT replaces the target resource to the same state; repeating POST can create duplicate resources unless guarded by an idempotency key.', 'Repeated side effects.', 'review', 14, 4, 0, $today->addDays(8)],
            ['IT 307', 'Token & Session Authentication (Sanctum)', 'Why are HttpOnly cookies safer against XSS than storing auth tokens in localStorage?', 'JavaScript cannot read HttpOnly cookies via document.cookie, limiting token exfiltration if an XSS script executes.', 'Inaccessible to JS.', 'review', 14, 4, 0, $today->addDays(9)],
            ['IT 307', 'Vue 3 Composition API & Pinia', 'When should you prefer computed() over a plain function call inside a Vue template?', 'computed() caches its result based on reactive dependencies and only recalculates when those dependencies change.', 'Dependency caching.', 'review', 7, 3, 0, $today->addDays(4)],

            // IT 310 — CIA & Cryptography
            ['IT 310', 'CIA Triad & STRIDE Threat Modeling', 'In STRIDE threat modeling, what security property does Tampering violate?', 'Integrity — unauthorized alteration of data in transit or at rest.', 'CIA mapping.', 'review', 14, 4, 0, $today->addDays(5)],
            ['IT 310', 'Symmetric vs Asymmetric Encryption', 'Why does TLS 1.3 use asymmetric cryptography only during the handshake and symmetric encryption for the session?', 'Asymmetric operations are computationally expensive; negotiating a symmetric session key (e.g., AES-GCM) makes bulk traffic fast.', 'Performance + key exchange.', 'review', 3, 3, 1, $today->subDay()],
            ['IT 310', 'Cryptographic Hashing & TLS Handshakes', 'Why must password storage combine a unique per-user salt with a slow hash like Argon2id or bcrypt?', 'Unique salts defeat precomputed rainbow tables, and slow work factors throttle offline brute-force cracking.', 'Rainbow tables + brute force.', 'review', 7, 3, 0, $today->addDays(2)],

            // IT 312 — Heuristics & WCAG
            ['IT 312', 'Nielsen’s 10 Usability Heuristics', 'What does the heuristic "Recognition rather than recall" mean in interface design?', 'Keep options, actions, and context visible or easily retrievable so users do not have to memorize details across screens.', 'Minimize memory load.', 'review', 14, 4, 0, $today->addDays(10)],
            ['IT 312', 'WCAG 2.2 Web Accessibility', 'What is the WCAG 2.2 AA minimum contrast ratio for normal body text (< 18px)?', 'At least 4.5:1 against its background (3:1 for large text and UI components).', '4.5:1 vs 3:1.', 'new', 0, 0, 0, null],
        ];

        $cardsByTopic = [];
        foreach ($extraCardsSpec as [$code, $topicName, $front, $back, $hint, $state, $interval, $reps, $lapses, $due]) {
            if (! isset($decks[$code], $topics[$topicName])) {
                continue;
            }
            $card = Flashcard::firstOrCreate(
                ['user_id' => $student->id, 'deck_id' => $decks[$code]->id, 'front' => $front],
                [
                    'back' => $back,
                    'hint' => $hint,
                    'topic' => $topicName,
                    'state' => $state,
                    'interval_days' => $interval,
                    'learning_step' => $state === 'learning' ? 1 : 0,
                    'repetition_count' => $reps,
                    'lapse_count' => $lapses,
                    'due_at' => $due,
                    'last_reviewed_at' => $reps > 0 ? $today->subDays(2) : null,
                    'version' => max(1, $reps + 1),
                ]
            );
            $card->subjectTopics()->syncWithoutDetaching([$topics[$topicName]->id]);
            $cardsByTopic[$topicName][] = $card;
        }

        // Link original Phase 6B seeded flashcards to structured topics too (no duplicates)
        $legacyCardTopicMap = [
            'Normalization' => 'Normalization (1NF–BCNF)',
            'SQL Indexing' => 'SQL Indexing & Query Plans',
            'IPv4 Subnetting' => 'IPv4 VLSM & Subnetting',
            'OSI Model' => 'OSI & TCP/IP Reference Models',
            'CIA Triad' => 'CIA Triad & STRIDE Threat Modeling',
            'Cryptography' => 'Symmetric vs Asymmetric Encryption',
        ];
        foreach ($student->flashcards()->get() as $card) {
            if ($card->topic && isset($legacyCardTopicMap[$card->topic], $topics[$legacyCardTopicMap[$card->topic]])) {
                $targetTopic = $topics[$legacyCardTopicMap[$card->topic]];
                if ($card->deck?->subject_id === $targetTopic->subject_id) {
                    $card->subjectTopics()->syncWithoutDetaching([$targetTopic->id]);
                    $cardsByTopic[$targetTopic->name][] = $card;
                }
            }
        }

        // Link reviewers to structured topics
        $reviewerTopicLinks = [
            'Database Normalization (1NF–BCNF)' => 'Normalization (1NF–BCNF)',
            'Atomicity, Consistency, Isolation, Durability' => 'ACID Transactions & Isolation Levels',
            'VLSM & Subnetting Calculations' => 'IPv4 VLSM & Subnetting',
            'OSI vs TCP/IP Reference Models' => 'OSI & TCP/IP Reference Models',
            'Dynamic Routing with OSPF' => 'Dynamic Routing (OSPF & RIP)',
            'REST API Design Standards' => 'REST API Design & HTTP Semantics',
            'Reactive Frontend State & Composables' => 'Vue 3 Composition API & Pinia',
            'CIA Triad & Threat Modeling' => 'CIA Triad & STRIDE Threat Modeling',
            'Symmetric vs Asymmetric Encryption & TLS' => 'Symmetric vs Asymmetric Encryption',
            'Usability Evaluation Principles' => 'Nielsen’s 10 Usability Heuristics',
            'Web Accessibility & Keyboard Focus' => 'WCAG 2.2 Web Accessibility',
        ];
        $reviewersByTopic = $student->reviewers()->get()->keyBy('topic');
        foreach ($reviewerTopicLinks as $revTopic => $structName) {
            if (isset($reviewersByTopic[$revTopic], $topics[$structName])) {
                $topics[$structName]->reviewers()->syncWithoutDetaching([$reviewersByTopic[$revTopic]->id]);
            }
        }

        // Ensure IPv4 VLSM reviewer also shows a realistic confidence mismatch example? Actually keep OSI or VLSM honest:
        // In DatabaseSeeder, VLSM reviewer is 'not_understood' (aligned with struggle), while OSI reviewer is 'can_explain' (great for realistic review-recommended!).

        // Link ExamPreparation topics to structured subject_topics
        $examTopicLinks = [
            'CIA Triad & Threat Modeling' => 'CIA Triad & STRIDE Threat Modeling',
            'Symmetric vs Asymmetric Encryption' => 'Symmetric vs Asymmetric Encryption',
            'Hash Functions & Collision Resistance' => 'Cryptographic Hashing & TLS Handshakes',
        ];
        foreach ($student->examPreparations()->with('topics')->get() as $prep) {
            foreach ($prep->topics as $et) {
                if (! $et->subject_topic_id && isset($examTopicLinks[$et->title], $topics[$examTopicLinks[$et->title]])) {
                    $et->update(['subject_topic_id' => $topics[$examTopicLinks[$et->title]]->id]);
                }
            }
        }

        // 5. Seed idempotent multi-day LearningEvidenceEvent records so every mastery state is accurately demonstrated
        if ($student->learningEvidenceEvents()->doesntExist()) {
            $evidencePlan = [
                // Strong Retention (IT 307 REST API, IT 301 ACID, IT 312 Heuristics)
                ['REST API Design & HTTP Semantics', ['easy', 'good', 'easy', 'easy', 'good'], [12, 9, 6, 3, 1]],
                ['ACID Transactions & Isolation Levels', ['good', 'good', 'easy', 'easy', 'easy'], [11, 8, 5, 2, 1]],
                ['Nielsen’s 10 Usability Heuristics', ['good', 'easy', 'easy', 'good'], [10, 7, 4, 2]],
                // Proficient & Improving (IT 301 Normalization, IT 310 CIA Triad)
                ['Normalization (1NF–BCNF)', ['hard', 'good', 'good', 'easy', 'good'], [14, 10, 6, 3, 1]],
                ['CIA Triad & STRIDE Threat Modeling', ['hard', 'good', 'good', 'easy'], [9, 6, 3, 1]],
                // Developing / Review Recommended (stale 16+ days on OSI; exam-approaching on Symmetric Crypto)
                ['OSI & TCP/IP Reference Models', ['good', 'hard', 'good', 'hard'], [22, 20, 18, 16]],
                ['Symmetric vs Asymmetric Encryption', ['good', 'hard', 'again', 'good', 'hard'], [10, 7, 5, 3, 1]],
                // Repeated Difficulty / Needs Attention (IT 304 Subnetting — overdue assignment + upcoming quiz!)
                ['IPv4 VLSM & Subnetting', ['hard', 'again', 'hard', 'again', 'again'], [8, 6, 4, 2, 1]],
                // Insufficient Practice (< 3 events on Dynamic Routing; 0 events on VLANs, SQL Indexing, WCAG)
                ['Dynamic Routing (OSPF & RIP)', ['hard', 'good'], [5, 2]],
            ];

            $ratingScores = ['again' => 0.000, 'hard' => 0.450, 'good' => 0.850, 'easy' => 1.000];
            $rows = [];
            $sourceCounter = 50000;
            $nowTs = now();

            foreach ($evidencePlan as [$topicName, $ratings, $daysAgoList]) {
                if (! isset($topics[$topicName])) {
                    continue;
                }
                $topic = $topics[$topicName];
                $topicCards = array_values($cardsByTopic[$topicName] ?? []);

                foreach ($ratings as $i => $rating) {
                    $daysAgo = $daysAgoList[$i] ?? ($i + 1);
                    $cardId = $topicCards !== []
                        ? $topicCards[$i % count($topicCards)]->id
                        : ($sourceCounter + $i);
                    $sourceCounter++;

                    $rows[] = [
                        'user_id' => $student->id,
                        'subject_id' => $topic->subject_id,
                        'subject_topic_id' => $topic->id,
                        'source_module' => 'flashcard',
                        'source_type' => LearningEvidenceEvent::SOURCE_FLASHCARD_SCHEDULED,
                        'source_id' => $sourceCounter,
                        'result_score' => $ratingScores[$rating],
                        'is_positive' => in_array($rating, ['good', 'easy'], true),
                        'is_scheduled' => true,
                        'rating' => $rating,
                        'self_confidence' => null,
                        'occurred_at' => $today->subDays($daysAgo)->setTime(19, 15 + ($i * 4)),
                        'metadata' => json_encode(['flashcard_id' => $cardId]),
                        'created_at' => $nowTs,
                        'updated_at' => $nowTs,
                    ];
                }
            }

            if ($rows !== []) {
                DB::table('learning_evidence_events')->insertOrIgnore($rows);
            }

            // Seed realistic historical snapshots (14d ago, 7d ago, 3d ago) so 30-day mastery trend & Improving deltas are real
            $historicalSnapshots = [
                ['Normalization (1NF–BCNF)', 14, 58, 'developing', 3],
                ['Normalization (1NF–BCNF)', 7, 71, 'proficient', 4],
                ['CIA Triad & STRIDE Threat Modeling', 9, 60, 'developing', 3],
                ['ACID Transactions & Isolation Levels', 11, 76, 'proficient', 3],
                ['ACID Transactions & Isolation Levels', 5, 86, 'strong_retention', 4],
                ['REST API Design & HTTP Semantics', 12, 82, 'proficient', 3],
                ['IPv4 VLSM & Subnetting', 8, 44, 'needs_attention', 3],
                ['IPv4 VLSM & Subnetting', 4, 34, 'needs_attention', 4],
                ['Symmetric vs Asymmetric Encryption', 7, 56, 'developing', 3],
                ['OSI & TCP/IP Reference Models', 16, 67, 'developing', 4],
            ];

            foreach ($historicalSnapshots as [$topicName, $daysAgo, $score, $status, $evCount]) {
                if (! isset($topics[$topicName])) {
                    continue;
                }
                TopicMasterySnapshot::firstOrCreate(
                    [
                        'user_id' => $student->id,
                        'subject_topic_id' => $topics[$topicName]->id,
                        'captured_date' => $today->subDays($daysAgo)->toDateString(),
                        'algorithm_version' => TopicMasteryService::ALGORITHM_VERSION,
                    ],
                    [
                        'score' => $score,
                        'status' => $status,
                        'evidence_count' => $evCount,
                    ]
                );
            }

            // Capture today's live calculated snapshots for all seeded topics & parent rollups
            app(TopicMasteryService::class)->captureSnapshotsForTopics(
                $student,
                collect($topics)->pluck('id')->all(),
                $today->setTime(20, 0)
            );
        }

        // 6. Seed realistic weekly reflection (last week) so /weekly-review feels lived-in
        $lastWeekStart = $today->startOfWeek()->subWeek()->toDateString();
        WeeklyReflection::firstOrCreate(
            ['user_id' => $student->id, 'week_start_date' => $lastWeekStart],
            [
                'went_well' => 'Finished the Relational Algebra problem set a day early and kept evening focus blocks consistent on Monday and Wednesday.',
                'challenges' => 'Underestimated how long VLSM subnetting binary conversions take and left Computer Networking practice until the weekend.',
                'improvements' => 'Break binary-to-CIDR drills into shorter 25-minute practice blocks and review due flashcards before starting new project work.',
                'next_week_priorities' => 'Finish the clinic 3NF ERD, clear overdue VLSM subnetting cards before the quiz, and start Cryptography midterm review.',
            ]
        );
    }

    /**
     * Idempotently seed realistic study blocks (completed, missed, partially completed, and locked upcoming)
     * so Phase 12 Smart Recovery demonstrates genuine missed detection and locked-block preservation.
     */
    private function seedPhase12RecoveryDemoData(User $student, CarbonImmutable $today): void
    {
        if ($student->studyBlocks()->exists()) {
            return;
        }

        $subjects = $student->subjects()->get()->keyBy('code');
        $tasks = $student->tasks()->get()->keyBy('title');

        if (! isset($subjects['IT 304'], $subjects['IT 301'], $subjects['IT 307'])) {
            return;
        }

        $netTask = $tasks['VLSM Subnetting Lab Worksheet'] ?? null;
        $dbTask = $tasks['Finish Database ERD & Schema'] ?? null;
        $webTask = $tasks['REST API Authentication Module'] ?? null;

        // 1. Completed block from 2 days ago (shows real history)
        StudyBlock::create([
            'user_id' => $student->id,
            'subject_id' => $subjects['IT 301']->id,
            'task_id' => $dbTask?->id,
            'scheduled_start' => $today->subDays(2)->setTime(19, 0),
            'scheduled_end' => $today->subDays(2)->setTime(20, 0),
            'planned_minutes' => 60,
            'block_type' => 'planned',
            'status' => 'completed',
            'is_locked' => false,
            'reason' => 'Drafted initial entities and primary keys for clinic ERD.',
        ]);

        // 2. Elapsed missed study block yesterday evening (detected live by MissedBlockDetectionService)
        StudyBlock::create([
            'user_id' => $student->id,
            'subject_id' => $subjects['IT 304']->id,
            'task_id' => $netTask?->id,
            'scheduled_start' => $today->subDay()->setTime(19, 0),
            'scheduled_end' => $today->subDay()->setTime(20, 0),
            'planned_minutes' => 60,
            'block_type' => 'planned',
            'status' => 'scheduled',
            'is_locked' => false,
            'reason' => 'Complete Buildings C & D VLSM subnet ranges.',
        ]);

        // 3. Partially completed block yesterday 20:15-21:15 (25m logged out of 60m)
        $partialBlock = StudyBlock::create([
            'user_id' => $student->id,
            'subject_id' => $subjects['IT 301']->id,
            'task_id' => $dbTask?->id,
            'scheduled_start' => $today->subDay()->setTime(20, 15),
            'scheduled_end' => $today->subDay()->setTime(21, 15),
            'planned_minutes' => 60,
            'block_type' => 'planned',
            'status' => 'scheduled',
            'is_locked' => false,
            'reason' => 'Normalize appointments and lab tests tables to 3NF.',
        ]);

        StudySession::create([
            'user_id' => $student->id,
            'subject_id' => $subjects['IT 301']->id,
            'task_id' => $dbTask?->id,
            'study_block_id' => $partialBlock->id,
            'duration_minutes' => 25,
            'session_date' => $today->subDay()->toDateString(),
            'notes' => 'Resolved composite key for lab tests; ran out of time before drawing final ERD.',
            'focus_rating' => 4,
        ]);

        // 4. Locked upcoming manual study block tomorrow (preserved untouched during recovery!)
        StudyBlock::create([
            'user_id' => $student->id,
            'subject_id' => $subjects['IT 307']->id,
            'task_id' => $webTask?->id,
            'scheduled_start' => $today->addDay()->setTime(19, 0),
            'scheduled_end' => $today->addDay()->setTime(20, 0),
            'planned_minutes' => 60,
            'block_type' => 'manual',
            'status' => 'scheduled',
            'is_locked' => true,
            'reason' => 'Locked pair-coding block for Sanctum route guard tests.',
        ]);
    }
}
