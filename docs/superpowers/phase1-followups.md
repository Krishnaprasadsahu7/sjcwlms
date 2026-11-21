# Phase 1 follow-ups

Phase 1 (Foundation) shipped on `feat/phase1-foundation` with 91 tests passing.
Below are the decisions made during the build and the minor findings that were
deliberately deferred. Review these before or during Phase 2.

## Decisions made during the build

- **Settings defaults:** `Settings` keeps a defaults list: college_name "College LMS", signup off, bulk upload on, no email domains.
- **Settings cache:** the settings cache is per request, held in a container singleton.
- **Excel package:** maatwebsite/excel **4.x** is installed. The student importer reads files with PhpSpreadsheet directly, and both .xlsx and .csv are tested.
- **Student list for department staff:** department admins and faculty see only students whose home department is theirs. Course-level results in later phases come through enrolments.
- **Seed data:** the seeder runs in any environment. Never run `db:seed` in production.
- **Account deletion:** Breeze's "delete my account" was removed. Only admins can disable accounts.
- **Email failures:** if a set-password email fails, the account is still created, and the screen says the email wasn't sent.
- **Student status:** the student edit form can only switch between active and disabled. Pending sign-ups go through Approvals.

## Deferred minor findings (fine to defer, per final review)

**Settings and audit**
- An explicit `null` default is treated as "no default".
- Empty audit details are stored as null.
- `settings.updated` is logged even when nothing changed.

**Access**
- The test for a user disabled mid-session doesn't check the message text.
- The unused `dashboard.blade.php` view is still in the project.
- The Login event fires before a pending or disabled user is rejected.

**Departments**
- The logo is stored before the record is saved, and isn't re-encoded. Spec §15 requires re-encoding, so do this before certificates use logos.
- Activating or deactivating a department that is already in that state still writes an audit entry.
- The department list isn't paginated.
- Missing tests: logo upload, percentage limits, and that a new department defaults to active.
- `active: null` deactivates a department (super admin only).

**Staff**
- The last-super-admin guard isn't locked against two admins acting at the same moment.
- Creating staff isn't wrapped in a database transaction.
- Staff can be assigned to an inactive department.
- No test sends staff actions at a student account.
- Staff creation by a department admin who has no department isn't guarded in the controller.

**Students and import**
- The importer detects file type from content, and a missing header column isn't reported clearly.
- Roll number is required on the student edit form.
- The Bulk import link shows even when bulk upload is switched off. The server still returns 403.
- The importer doesn't check roll number and phone length, and it accepts codes of inactive departments.
- A student update saves twice: the field changes and the status change are separate audit entries, outside one transaction.

**Sign-up**
- Unique email depends on MySQL's case-insensitive collation.
- Clicking Approve twice quickly could send two approval emails.
- Changing the email on the profile page has no domain check and no audit entry.

**Seed data**
- All 10 seeded students are in the PHAR department.

## Phase 2 decisions

- Lesson notes are Markdown (`notes_text`); an optional PDF can also be attached.
- Lessons are reordered with up/down buttons rather than drag and drop.
- The scheduled job that re-checks that YouTube videos are still available is deferred to Phase 5.
- Changing a lesson's video resets unfinished watch progress for that lesson; completed progress is kept.
- Text-only lessons are completed with a "Mark as read" button.
- The YouTube IFrame player must be reachable from the editor's browser to save video lessons, unless `YOUTUBE_API_KEY` is set (the server then reads the length). Students need it reachable to watch.
- The watch heartbeat interval is configurable through `WATCH_HEARTBEAT_SECONDS`.
- Sample courses are seeded by `DatabaseSeeder` (idempotent, no network calls). Re-save a seeded video lesson in the editor to refresh its title, thumbnail and length.
