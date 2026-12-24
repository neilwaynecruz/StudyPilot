# StudyPilot — Production Readiness Checklist (Phase 7)

## Overall Status: **Conditionally Ready for Portfolio / Demo Launch**
Feature freeze is complete. All core, planning, learning, and decision-support modules pass automated MySQL tests, Pint, production build, and live Chromium checks.

### Verified Ready
- **Tests:** Full MySQL 8.4 PHPUnit suite (including Phase 7 security, privacy, and isolated demo tests).
- **Formatting & Build:** `php vendor/bin/pint --test` & `npm run build` clean; route-level lazy loading + loop-safe `router.onError` stale-chunk reload guard.
- **Dependencies:** `composer audit` clean; `npm audit --omit=dev` `0` vulnerabilities.
- **Security Headers & Demo Isolation:** Global `SecurityHeaders` middleware + per-visitor ephemeral `@studypilot.local` demo workspaces (`demo:prune` scheduled hourly).
- **Privacy Controls:** Self-service JSON export (`GET /api/account/export`) and password-confirmed account deletion (`DELETE /api/account`).
- **CI Workflow:** `.github/workflows/ci.yml` prepared (not yet executed on GitHub-hosted runners).
- **Database Backup/Restore:** Verified on disposable MySQL DB (see [BACKUP_AND_RECOVERY.md](BACKUP_AND_RECOVERY.md)).

### Remaining Blockers Before Public Production
1. Set `APP_ENV=production`, `APP_DEBUG=false`, HTTPS `APP_URL`, strong DB credentials, and run `php artisan optimize` on the host.
2. Run Laravel's scheduler cron (`* * * * * php artisan schedule:run`) so `demo:prune` clears expired ephemeral demo accounts hourly.
3. Configure production SMTP mail if adding email-based password recovery.
4. Switch `Content-Security-Policy-Report-Only` to enforced CSP after reviewing violation reports on your real domain.
5. (Recommended Phase 8) Migrate SPA auth from Bearer `localStorage` to HttpOnly Sanctum session cookies.

### Phase 7.5 release assessment

See [the Phase 7.5 report](PHASE_75_REPORT.md) for current evidence and verification limits. Apply the additive migrations as part of deployment. The Phase 7 host configuration and scheduler prerequisites still apply.
