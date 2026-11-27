# SkillSwap Connect — Full Code Review (Error List)

> **Note:** this review was done on the original MySQL version. The project has since moved to **MongoDB** (see README): the `sql_query` schema and the MySQL migration script no longer exist, but every security and functional fix listed here was carried over and re-tested on MongoDB.

Reviewed every file line by line on 2026-11-28. Severity: **CRITICAL** = page crashes or core feature broken; **HIGH** = security hole or data corruption; **MEDIUM** = wrong behaviour; **LOW** = cosmetic / cleanup.

Status column: ✅ fixed in this pass.

## A. Database (`sql_query`)

| # | Sev | Where | Problem | Status |
|---|-----|-------|---------|--------|
| A1 | CRITICAL | `skill_requests` | Columns `progress_percent` and `is_completed` are used by `learner.php`, `mentor.php`, `certificate.php` but never created. On PHP 8.1+ mysqli throws an exception → learner dashboard, progress update, certificate and "Join Mentor" all crash with *Unknown column*. | ✅ |
| A2 | CRITICAL | `mentor_profiles.rate` | Mentor signup with method **Free** inserts `rate=''` into a `DECIMAL` column. MariaDB/MySQL strict mode rejects it (*Incorrect decimal value*) → free mentors cannot sign up. | ✅ (rate stored as `NULL`) |
| A3 | HIGH | `mentor_skills.is_approved` | Added **5 times** with conflicting defaults (`NULL`, `1`, `1`, `1`, `0`). Line 62 has no `IF NOT EXISTS`, so re-running the script fails. | ✅ |
| A4 | HIGH | whole script | `ALTER TABLE … ADD COLUMN IF NOT EXISTS` is MariaDB-only; MySQL 8 throws a syntax error. | ✅ (schema rewritten without ALTERs) |
| A5 | MEDIUM | `admin_activity_log` | Created 3 times with different definitions. | ✅ |
| A6 | MEDIUM | line 108 | Stray debug `SELECT … WHERE sr.learner_id = 1` inside the schema file. | ✅ |
| A7 | HIGH | `learner_demands`, `learner_custom_requests` | FK to `users` without `ON DELETE CASCADE` → admin "Delete user" fails with FK error for any learner who posted a demand. | ✅ |
| A8 | HIGH | seed admin | Admin seeded with **plain-text** password. | ✅ (bcrypt hash) |
| A9 | LOW | whole script | No `CREATE DATABASE` / `USE`, no charset (emoji/Bengali names break). | ✅ (`utf8mb4`) |
| A10 | LOW | `learner_custom_requests` | Table never used by the app. | kept (harmless) |
| A11 | MEDIUM | `db.php` | No `mysqli_set_charset`; error mode depends on PHP version. | ✅ |
| A12 | MEDIUM | existing installs | Databases already created from the old script stay broken. | ✅ `database/migrate.php` |

## B. Security

| # | Sev | Where | Problem | Status |
|---|-----|-------|---------|--------|
| B1 | HIGH | `signup.php`, `login.php`, `forgot_password.php` | Passwords stored and compared in **plain text**. | ✅ `password_hash` / `password_verify`, old plain passwords auto-upgraded on login |
| B2 | HIGH | `forgot_password.php` | Anyone who knows an email (e.g. `admin@gmail.com`) can set a new password → full account takeover. | ✅ now also requires the registered phone number |
| B3 | HIGH | `mentor.php` update_progress | No ownership check: any mentor can set any request to 100 % and unlock certificates for anyone. | ✅ |
| B4 | HIGH | `mentor.php` reply, `learner.php` send_msg | `receiver_id`/`request_id` taken from POST without checks → message anyone, inject into others' chats. | ✅ receiver derived from DB, participation verified |
| B5 | HIGH | all admin pages | Destructive actions (delete user, delete skill, approve, role change) are plain **GET links** → CSRF / link-prefetch can trigger them. | ✅ POST + CSRF token |
| B6 | HIGH | all forms | No CSRF protection on any POST form. | ✅ |
| B7 | MEDIUM | `admin_users.php` | approve/deactivate/make_mentor/make_learner have no `role!='admin'` guard → admin can be demoted/deactivated via URL. | ✅ |
| B8 | MEDIUM | all dashboards | Deactivated / deleted / role-changed users stay logged in (session never re-checked). | ✅ `auth.php` re-validates each request |
| B9 | MEDIUM | `login.php`, `signup.php` | No `session_regenerate_id()` → session fixation. | ✅ |
| B10 | MEDIUM | `learner.php:444` | Skill name echoed into `value=""` unescaped → stored XSS by a mentor. | ✅ |
| B11 | LOW | `mentor.php:170,230,243,285` | Name, status, level echoed unescaped. | ✅ |
| B12 | MEDIUM | `learner.php` request_skill | `skill_name` trusted from hidden field; `mentor_skill_id` not validated (bad id → FK exception). | ✅ |
| B13 | MEDIUM | `signup.php` | `gender`, `preferred_time`, `method` not whitelisted (enum errors in strict mode). | ✅ |

## C. Functional bugs

| # | Sev | Where | Problem | Status |
|---|-----|-------|---------|--------|
| C1 | HIGH | `learner.php:1` | Blank line before `<?php` → "headers already sent"; login redirect fails when output buffering is off. | ✅ |
| C2 | HIGH | `learner.php` suggestions | `NOT IN (SELECT mentor_skill_id …)` returns **nothing** once any request has `mentor_skill_id NULL` → recommendations vanish forever. | ✅ |
| C3 | MEDIUM | `learner.php` My Learning Path | `INNER JOIN mentor_skills` hides requests whose course was deleted (code expected LEFT JOIN — uses `?? 'Unknown'`). | ✅ |
| C4 | MEDIUM | `learner.php`, `mentor.php` | No redirect after POST → refresh re-sends messages / requests. | ✅ PRG + flash messages |
| C5 | LOW | `learner.php` | Rejected requests shown with yellow "pending" style. | ✅ |
| C6 | MEDIUM | `browser.php` | Rejected requests display "Already Enrolled". | ✅ |
| C7 | MEDIUM | `browser.php`, `learner.php` | Unapproved/rejected skills and inactive mentors still listed; admin approval had no effect. | ✅ only approved skills of active mentors shown |
| C8 | MEDIUM | `browser.php` post_demand | No length limit → `VARCHAR(100)` overflow error in strict mode. | ✅ |
| C9 | HIGH | `index.php` | "See Our Platform" links go to `/PHP/learner.php` and `/HTML/mentor_dashboard.html` → 404. | ✅ |
| C10 | LOW | `index.php` | Commented-out dropdown leaves stray `</div>` (broken markup); dead `showLoginMessage()`. | ✅ |
| C11 | MEDIUM | `admin_users.php` | Two sidebars rendered on top of each other; link to non-existent `admin_skills.php` (404). | ✅ |
| C12 | MEDIUM | `admin_manage_skills.php` | Reads `$row['level']` (column is `skill_level`) → always "N/A". | ✅ |
| C13 | MEDIUM | `admin.php` | Global announcement is saved but never shown anywhere. | ✅ shown on learner/mentor dashboards |
| C14 | MEDIUM | `login.php` | Trims password (signup doesn't) → passwords with spaces never match; min length 6 vs signup 8. | ✅ |
| C15 | MEDIUM | `forgot_password.php` | Allows 6-char passwords while signup requires 8. | ✅ |
| C16 | MEDIUM | `signup.php` | User row inserted, profile insert fails → orphan user (no transaction). | ✅ |
| C17 | LOW | `signup.php` | After a mentor-form error the page reopens the learner tab and clears all fields. | ✅ |
| C18 | LOW | `mentor.php` | `$errorMsg` never displayed; "Skill deleted" shown even if nothing deleted. | ✅ |
| C19 | LOW | `mentor.php` | Mentor can't see whether a course is pending admin approval. | ✅ |
| C20 | LOW | `admin_requests.php` | Assign action via GET, no check that the mentor skill exists. | ✅ |
| C21 | LOW | `logout.php` | Session cookie not cleared. | ✅ |
| C22 | LOW | `README.md` | Setup steps don't match the fixed schema / no migration note / default admin login undocumented. | ✅ |
