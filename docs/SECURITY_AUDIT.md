# StudyPilot — Security Audit (Phase 7)

## 1. Automated & Static Findings
- **Composer dependencies (`composer audit`):** `No security vulnerability advisories found.`
- **NPM production dependencies (`npm audit --omit=dev`):** `0` vulnerabilities (`info:0, low:0, moderate:0, high:0, critical:0`).
- **Frontend XSS/debug scan (`resources/js/**`):** `0` occurrences of `v-html`, `innerHTML`, `outerHTML`, `document.write`, `eval(`, or `console.log`.
- **Git hygiene:** `.env`, `.sqlite`, `.sql`, and `.log` files are ignored and untracked.

## 2. Hardening Implemented in Phase 7
| Area | Control Implemented | Verification |
| --- | --- | --- |
| Security Headers | `SecurityHeaders` global middleware (`X-Content-Type-Options`, `Referrer-Policy`, `X-Frame-Options`, `Permissions-Policy`, `Content-Security-Policy-Report-Only`, HTTPS-only `HSTS`) | `SecurityHardeningPhase7Test` |
| Public Demo Isolation | Replaced hardcoded frontend demo credentials (`demo@studypilot.test` / `password123`) with `POST /api/demo/start` (`throttle:5,1`) creating isolated `demo-<uuid>@studypilot.local` workspaces + hourly `demo:prune` command | `SecurityHardeningPhase7Test` |
| Account Export & Deletion | `GET /api/account/export` (excludes password hashes, `remember_token`, Sanctum tokens, and `attachment_path`) + `DELETE /api/account` (requires `current_password` for non-demo accounts, revokes tokens, cascades deletion inside `DB::transaction()`) | `SecurityHardeningPhase7Test` |
| Auth & Authorization | Throttling on `/login` (`10,1`), `/register` (`10,1`), `/demo/start` (`5,1`), planner/scenario/review routes; `abort_if($model->user_id !== $user->id, 404)` & `Rule::exists(...)->where('user_id', $userId)` across API | `StudyPilotApiTest`, `PlanningPhase6ATest`, `LearningPhase6BTest`, `DecisionSupportPhase6CTest` |

## 3. Residual Risks & Compensating Controls
- **Sanctum Bearer Tokens in `localStorage`:** Kept intact during feature freeze. Compensated by 7-day token expiration (`SANCTUM_EXPIRATION=10080`), token revocation on logout, other-token revocation on password change, and zero `v-html` sinks. Recommended Phase 8 upgrade before high-sensitivity deployment: HttpOnly cookie-based Sanctum SPA auth + enforced nonce CSP.
- **Password Reset Email Delivery:** Not configured locally (requires production SMTP transport); documented as a Phase 8 pre-launch step.
- **CSP Mode:** Currently `Content-Security-Policy-Report-Only` so the pre-paint anti-flash script, Google Fonts, and Chart.js remain verified safe before enforcing.
