# StudyPilot — Backup & Recovery Guide

## 1. MySQL Backup Command
Store dumps **outside** the repository and web root with restricted permissions (never commit `.sql` dumps to Git):
```bash
mysqldump --single-transaction --routines --triggers -u <user> -p studypilot > /backups/studypilot_$(date +%F).sql
```
On Windows Laragon:
```powershell
& "C:\laragon\bin\mysql\mysql-8.4.3-winx64\bin\mysqldump.exe" --single-transaction -u root studypilot > C:\backups\studypilot_backup.sql
```

## 2. Restore Into an Isolated Verification Database
```bash
mysql -u root -e "CREATE DATABASE IF NOT EXISTS studypilot_restore_test CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci;"
mysql -u root studypilot_restore_test < /backups/studypilot_backup.sql
```
Verify key row counts (`users`, `subjects`, `tasks`, `study_blocks`, `flashcards`, `flashcard_reviews`, `weekly_reflections`) match the source database before switching traffic or dropping the test database.

## 3. Recommended Policy
- Daily automated database dumps retained 14–30 days in encrypted off-host storage.
- Back up `.env` (`APP_KEY`!) separately in a password manager / secrets store.
- Distinguish **application rollback** (`git checkout <prev-tag>` + rebuild + `optimize:clear`) from **database rollback** (prefer forward-fix migrations over destructive `migrate:rollback` in production).
