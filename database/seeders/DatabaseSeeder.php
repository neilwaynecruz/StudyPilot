<?php

namespace Database\Seeders;

use App\Models\Reviewer;
use App\Models\StudySession;
use App\Models\Subject;
use App\Models\Task;
use App\Models\User;
use App\Services\NotificationService;
use Carbon\CarbonImmutable;
use Illuminate\Database\Seeder;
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
            $this->command?->info('Demo student data already exists — skipping reset.');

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

        // Generate smart notifications and achievements immediately
        app(NotificationService::class)->syncForUser($student);
    }
}
