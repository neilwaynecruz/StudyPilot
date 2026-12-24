# StudyPilot — Privacy & Data Handling

## 1. Data Collected
- **Account:** Name, email, hashed password (bcrypt), optional program, semester, weekly study goal.
- **Academic & Study Records:** Subjects, tasks, subtasks, reviewers (+ optional attachments), study sessions, availability windows/exceptions, preferences, study plans/blocks.
- **Learning & Reflection Records:** Flashcard decks/cards, append-only review events, exam preparation topics, optional private weekly reflections.

## 2. Isolation, Retention & Demo Accounts
- Every authenticated API query scopes strictly to `auth()->id()`.
- **Private reflections** are visible only on `/api/weekly-review` and `/api/account/export` for the owning account — excluded from logs and other users.
- **Public Demo:** `POST /api/demo/start` creates an isolated `demo-<uuid>@studypilot.local` workspace purged automatically after 24 hours by `php artisan demo:prune`.

## 3. Self-Service Export & Deletion
- **Export:** `Settings -> Privacy & data -> Export JSON` (`GET /api/account/export`). Excludes password hashes, `remember_token`, Sanctum tokens, and internal file paths.
- **Deletion:** `Settings -> Privacy & data -> Delete account permanently` (`DELETE /api/account`). Requires `current_password` (for non-demo accounts), revokes all tokens, and cascades deletion of all user records inside a DB transaction.
