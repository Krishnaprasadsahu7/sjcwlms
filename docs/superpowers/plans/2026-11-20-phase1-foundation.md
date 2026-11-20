# Phase 1: Foundation Implementation Plan

> **For agentic workers:** REQUIRED SUB-SKILL: Use superpowers:subagent-driven-development (recommended) or superpowers:executing-plans to implement this plan task-by-task. Steps use checkbox (`- [ ]`) syntax for tracking.

**Goal:** A running Laravel app with login, the four roles, departments, staff
and student account management (bulk import plus self sign-up with approval),
global settings and an audit log. Every later phase builds on this.

**Architecture:** A server-rendered Laravel 12 monolith (Blade + Livewire 3 +
Alpine + Tailwind). Access rules live in middleware (role, active status) and
policies (department scoping). Cross-cutting helpers `Audit` and `Settings`
live in `app/Support`. MySQL 8. No queue worker, Redis or Node at runtime.

**Tech Stack:** PHP 8.3, Laravel 12, Laravel Breeze (Blade), Livewire 3,
Tailwind, Pest, maatwebsite/excel, MySQL 8, Laravel Herd or Laragon on Windows.

**Spec:** `C:\Users\EASEE\Desktop\college-lms\docs\2026-11-20-college-lms-design.md`
(sections 3, 5, 10, 13, 14, 15 apply to this phase)

**Later plans (one per phase, written when the phase starts):** 2 Courses and
watch tracking · 3 Quiz · 4 Certificates · 5 Reports, appearance and emails ·
6 Hardening and launch.

## Global Constraints

- PHP 8.3, Laravel 12, MySQL 8. The app must also run on shared hosting: no runtime dependency on queue workers, Redis, headless Chrome or Node.
- Roles exactly: `super_admin`, `dept_admin`, `faculty`, `student`. One role per user.
- Department admins and faculty belong to exactly one department. Super admin has `department_id = null`. Students may have an optional home department.
- User status exactly: `pending`, `active`, `disabled`. Only `active` users may use the app.
- Department code: unique, uppercase letters/digits, 2–10 characters (used later in `PHAR-2026-000123`).
- Defaults: department `default_watch_percent = 80`, `default_pass_percent = 50`.
- Roll number unique when present. Email unique and stored lowercase.
- Every access check is server-side (middleware/policies), never only hidden UI.
- Audit-logged actions in this phase: role changes, department create/update/deactivate, user create/disable/enable, bulk uploads, sign-up approvals/rejections, settings changes.
- Bulk upload and student approval: super admin only.
- All environment-specific values in `.env`.

## Review Focus

1. **Department admin edits the URL ID** to open another department's staff or settings → 403, never data. Tested in Tasks 5 and 6.
2. **Messy import file** (duplicate roll numbers or emails inside the file or already in the DB, blank rows, a UTF-8 BOM, mixed-case headers) → valid rows are created, bad rows are reported with row number and reason, and nothing crashes. Tested in Task 7.
3. **Sign-up email in odd case** (`Asha@College.EDU`) → domain check is case-insensitive and email stored lowercase. Tested in Task 8.
4. **User disabled while logged in** → the next request logs them out with a message. Tested in Task 4.
5. **Last active super admin disabled or demoted** → refused with a validation error, so the college can't lock itself out. Tested in Task 6.

---

## File Structure

```
college-lms/
  app/Enums/Role.php                         role enum + label()
  app/Enums/UserStatus.php                   status enum
  app/Models/Department.php
  app/Models/User.php                        (modify Breeze model)
  app/Models/Setting.php
  app/Models/AuditLog.php
  app/Support/Audit.php                      Audit::log()
  app/Support/Settings.php                   Settings::get()/set()
  app/Http/Middleware/EnsureRole.php         alias "role"
  app/Http/Middleware/EnsureActiveUser.php   appended to "web" group
  app/Policies/DepartmentPolicy.php
  app/Policies/UserPolicy.php
  app/Http/Controllers/Admin/DepartmentController.php
  app/Http/Controllers/Admin/StaffController.php
  app/Http/Controllers/Admin/StudentController.php
  app/Http/Controllers/Admin/StudentImportController.php
  app/Http/Controllers/Admin/ApprovalController.php
  app/Http/Controllers/Admin/SettingsController.php
  app/Http/Controllers/Admin/AuditLogController.php
  app/Http/Controllers/Auth/RegisteredUserController.php   (modify Breeze)
  app/Services/StudentImporter.php + app/Services/ImportResult.php
  database/migrations/*                      departments, users columns, settings, audit_logs
  database/factories/DepartmentFactory.php, UserFactory.php (modify)
  database/seeders/DatabaseSeeder.php        super admin + 2 depts + sample staff/students
  resources/views/admin/**                   Blade screens
  routes/web.php                             admin route groups
  tests/Feature/**                           Pest feature tests
```

---

### Task 1: Project scaffold

**Files:**
- Create: the Laravel project at `C:\Users\EASEE\Desktop\college-lms\` (keep the existing `docs/` folder)
- Test: `tests/Feature/SmokeTest.php`

**Interfaces:**
- Produces: a working Laravel 12 app with Breeze (Blade) auth, Pest, Livewire 3, MySQL `college_lms` database plus a `college_lms_test` database for tests, and a git repo.

**Local environment (already installed, do not install anything else):**
- PHP 8.3: `C:\Users\EASEE\AppData\Local\Microsoft\WinGet\Packages\PHP.PHP.8.3_Microsoft.Winget.Source_8wekyb3d8bbwe\php.exe` (`composer.phar` and `composer.bat` in the same folder). A new shell has `php` on PATH. Otherwise call it by full path.
- MySQL 8.4 at `127.0.0.1:3307`, user `root`, empty password. Databases `college_lms` and `college_lms_test` already exist. Port 3306 is a *different* XAMPP MariaDB that belongs to another project, so **never connect to 3306**. If MySQL isn't running, start it with `C:\Users\EASEE\dev\mysql-8.4.9-winx64\bin\mysqld.exe --defaults-file=C:\Users\EASEE\dev\my.ini` (background).
- Node 24 and Git are on PATH.

- [ ] **Step 1:** In a scratch folder run `composer create-project laravel/laravel:^12.0 app`, then move its contents into `C:\Users\EASEE\Desktop\college-lms\` alongside the existing `docs/` (do not overwrite `docs/`). In the project, run `composer require laravel/breeze --dev`, `php artisan breeze:install blade --pest`, `composer require livewire/livewire maatwebsite/excel`, `npm install` and `npm run build`.
- [ ] **Step 2:** Configure `.env` (`APP_NAME="College LMS"`, `DB_CONNECTION=mysql`, `DB_HOST=127.0.0.1`, `DB_PORT=3307`, `DB_DATABASE=college_lms`, `DB_USERNAME=root`, `DB_PASSWORD=`, `QUEUE_CONNECTION=database`, `MAIL_MAILER=log`) and `phpunit.xml` (`DB_CONNECTION=mysql`, `DB_HOST=127.0.0.1`, `DB_PORT=3307`, `DB_DATABASE=college_lms_test`, removing the sqlite lines). Mirror the DB keys in `.env.example` without secrets.
- [ ] **Step 3: Write the smoke test**

```php
it('shows the login page', function () {
    $this->get('/login')->assertOk()->assertSee('Log in');
});
it('redirects guests from the dashboard', function () {
    $this->get('/dashboard')->assertRedirect('/login');
});
```

- [ ] **Step 4:** Run `php artisan migrate` then `php artisan test`. Expected: all Breeze tests and the smoke tests PASS.
- [ ] **Step 5:** `git init`, add a `.gitignore` (Laravel default, which keeps `.env` out), then commit: `chore: scaffold Laravel 12 app with Breeze, Pest, Livewire`.

---

### Task 2: Roles, statuses, departments and user columns

**Files:**
- Create: `app/Enums/Role.php`, `app/Enums/UserStatus.php`, `app/Models/Department.php`, `database/migrations/xxxx_create_departments_table.php`, `database/migrations/xxxx_add_lms_columns_to_users_table.php`, `database/factories/DepartmentFactory.php`
- Modify: `app/Models/User.php`, `database/factories/UserFactory.php`
- Test: `tests/Feature/Models/UserAndDepartmentTest.php`

**Interfaces:**
- Produces:
  - `enum Role: string { case SuperAdmin='super_admin'; case DeptAdmin='dept_admin'; case Faculty='faculty'; case Student='student'; public function label(): string }`
  - `enum UserStatus: string { case Pending='pending'; case Active='active'; case Disabled='disabled'; }`
  - `departments`: id, name, code (unique), logo_path (nullable), active (bool, default true), default_watch_percent (tinyint, default 80), default_pass_percent (tinyint, default 50), default_template_id (nullable unsigned bigint, no FK yet; Phase 4 adds it), timestamps.
  - `users` new columns: role (string, default `student`), department_id (nullable FK → departments, restrict on delete), roll_number (nullable, unique), phone (nullable), status (string, default `active`).
  - `User` casts `role` → `Role`, `status` → `UserStatus`. Methods: `department(): BelongsTo`, `isSuperAdmin(): bool`, `isStaffOf(Department $d): bool` (true for dept_admin/faculty whose department_id matches), `isActive(): bool`. A mutator lowercases and trims `email`.
  - `Department`: `users(): HasMany`. A mutator uppercases and trims `code`. Scope `active()`.
  - Factory states: `UserFactory::superAdmin()`, `deptAdmin(Department $d)`, `faculty(Department $d)`, `student()`, `pending()`, `disabled()`.

- [ ] **Step 1: Write failing tests**

```php
it('casts role and status to enums', function () {
    $u = User::factory()->superAdmin()->create();
    expect($u->role)->toBe(Role::SuperAdmin)->and($u->status)->toBe(UserStatus::Active);
});
it('stores email lowercase', function () {
    expect(User::factory()->create(['email' => ' Asha@College.EDU '])->email)->toBe('asha@college.edu');
});
it('uppercases department code and applies defaults', function () {
    $d = Department::create(['name' => 'Pharmacology', 'code' => 'phar']);
    expect($d->code)->toBe('PHAR')
        ->and($d->fresh()->default_watch_percent)->toBe(80)
        ->and($d->fresh()->default_pass_percent)->toBe(50);
});
it('knows staff membership', function () {
    [$a, $b] = Department::factory()->count(2)->create();
    $admin = User::factory()->deptAdmin($a)->create();
    expect($admin->isStaffOf($a))->toBeTrue()->and($admin->isStaffOf($b))->toBeFalse();
});
```

- [ ] **Step 2:** Run `php artisan test --filter=UserAndDepartmentTest`. Expected: FAIL (classes missing).
- [ ] **Step 3:** Implement the enums, migrations, models, mutators and factory states as specified in Interfaces.
- [ ] **Step 4:** Run the same filter. Expected: PASS. Run the full `php artisan test`. Expected: PASS.
- [ ] **Step 5:** Commit: `feat: roles, statuses, departments and user LMS columns`.

---

### Task 3: Audit log and settings helpers

**Files:**
- Create: `app/Models/AuditLog.php`, `app/Models/Setting.php`, `app/Support/Audit.php`, `app/Support/Settings.php`, migrations for `audit_logs` and `settings`
- Test: `tests/Feature/Support/AuditAndSettingsTest.php`

**Interfaces:**
- Produces:
  - `audit_logs`: id, user_id (nullable FK), action (string, indexed), subject_type (nullable), subject_id (nullable), details (JSON nullable), ip (nullable), created_at only.
  - `Audit::log(string $action, ?Model $subject = null, array $details = []): AuditLog`. Uses `auth()->id()` and `request()->ip()`. Action names are dotted: `department.created`, `department.updated`, `department.deactivated`, `user.created`, `user.role_changed`, `user.disabled`, `user.enabled`, `students.imported`, `signup.approved`, `signup.rejected`, `settings.updated`.
  - `settings`: key (string PK), value (JSON nullable), timestamps.
  - `Settings::get(string $key, mixed $default = null): mixed`, `Settings::set(string $key, mixed $value): void`. Cached per request (static array) and cleared on set.
  - Keys used in Phase 1: `college_name` (default `"College LMS"`), `signup_enabled` (default `false`), `bulk_upload_enabled` (default `true`), `allowed_email_domains` (default `[]`, an array of lowercase domains).

- [ ] **Step 1: Write failing tests**

```php
it('records an audit entry with actor, subject and details', function () {
    $admin = User::factory()->superAdmin()->create();
    $this->actingAs($admin);
    $d = Department::factory()->create();
    $log = Audit::log('department.created', $d, ['name' => $d->name]);
    expect($log->user_id)->toBe($admin->id)
        ->and($log->subject_type)->toBe(Department::class)
        ->and($log->subject_id)->toBe($d->id)
        ->and($log->details)->toBe(['name' => $d->name]);
});
it('gets defaults and round-trips values', function () {
    expect(Settings::get('signup_enabled', false))->toBeFalse();
    Settings::set('allowed_email_domains', ['college.edu']);
    expect(Settings::get('allowed_email_domains'))->toBe(['college.edu']);
});
```

- [ ] **Step 2:** Run `php artisan test --filter=AuditAndSettingsTest`. Expected: FAIL.
- [ ] **Step 3:** Implement the migrations, models and helpers per Interfaces.
- [ ] **Step 4:** Run the filter. Expected: PASS.
- [ ] **Step 5:** Commit: `feat: audit log and settings helpers`.

---

### Task 4: Access middleware and role dashboards

**Files:**
- Create: `app/Http/Middleware/EnsureRole.php`, `app/Http/Middleware/EnsureActiveUser.php`, `resources/views/admin/dashboard.blade.php`, `resources/views/student/dashboard.blade.php`
- Modify: `bootstrap/app.php` (register the `role` alias and append `EnsureActiveUser` to the `web` group), `routes/web.php`, Breeze `LoginRequest` (reject non-active users at login)
- Test: `tests/Feature/Access/MiddlewareTest.php`

**Interfaces:**
- Produces:
  - Route middleware `role:super_admin,dept_admin` (comma list of `Role` values). Responds 403 if the user's role isn't listed.
  - `EnsureActiveUser`: if the authenticated user's status isn't `active`, log out, invalidate the session and redirect to `/login` with error `"Your account is not active. Contact the administrator."`
  - Login of a `pending` user fails with `"Your account is awaiting approval."`. Login of a `disabled` user fails with the message above.
  - Routes: `/dashboard` redirects by role: super_admin/dept_admin/faculty → `/admin`, student → `/student`. Route groups: `/admin` (`auth`, `role:super_admin,dept_admin,faculty`), named `admin.*`. `/student` (`auth`, `role:student`), named `student.*`.

- [ ] **Step 1: Write failing tests**

```php
it('sends each role to its dashboard', function () {
    $this->actingAs(User::factory()->superAdmin()->create())->get('/dashboard')->assertRedirect('/admin');
    $this->actingAs(User::factory()->student()->create())->get('/dashboard')->assertRedirect('/student');
});
it('forbids students from admin area', function () {
    $this->actingAs(User::factory()->student()->create())->get('/admin')->assertForbidden();
});
it('logs out a user disabled mid-session', function () {
    $u = User::factory()->student()->create();
    $this->actingAs($u)->get('/student')->assertOk();
    $u->update(['status' => UserStatus::Disabled]);
    $this->get('/student')->assertRedirect('/login');
    $this->assertGuest();
});
it('refuses login for pending users', function () {
    $u = User::factory()->student()->pending()->create(['password' => bcrypt('secret-pass')]);
    $this->post('/login', ['email' => $u->email, 'password' => 'secret-pass'])
        ->assertSessionHasErrors(['email' => 'Your account is awaiting approval.']);
    $this->assertGuest();
});
```

- [ ] **Step 2:** Run `php artisan test --filter=MiddlewareTest`. Expected: FAIL.
- [ ] **Step 3:** Implement the middleware, the login check, the routes and placeholder dashboards (headings only).
- [ ] **Step 4:** Run the filter, then the full suite. Expected: PASS.
- [ ] **Step 5:** Commit: `feat: role and active-status access control`.

---

### Task 5: Department management (super admin)

**Files:**
- Create: `app/Policies/DepartmentPolicy.php`, `app/Http/Controllers/Admin/DepartmentController.php`, `app/Http/Requests/Admin/DepartmentRequest.php`, `resources/views/admin/departments/{index,create,edit}.blade.php`
- Modify: `routes/web.php`
- Test: `tests/Feature/Admin/DepartmentTest.php`

**Interfaces:**
- Consumes: `Role`, `Department`, `Audit::log()`.
- Produces:
  - `DepartmentPolicy`: `viewAny`/`create`/`deactivate` → super admin only. `view`/`update` → super admin, or a dept_admin of that department (a dept admin may edit only `logo`, `default_watch_percent`, `default_pass_percent`. Name, code and active are super admin only).
  - Routes (`admin.departments.*`): index, create, store, edit, update, and `POST /admin/departments/{department}/deactivate` and `/activate`. No hard delete.
  - Validation: name required ≤120. Code required, regex `/^[A-Za-z0-9]{2,10}$/`, unique (case-insensitive because it's stored uppercase). Watch % integer 0–100. Pass % integer 1–100. Logo image (png/jpg/webp) ≤2 MB, stored on the `public` disk under `departments/`.
  - Audit: `department.created`, `department.updated` (details: changed fields), `department.deactivated`/`department.activated`.

- [ ] **Step 1: Write failing tests**

```php
it('lets super admin create a department and audits it', function () {
    $this->actingAs(User::factory()->superAdmin()->create())
        ->post(route('admin.departments.store'), ['name' => 'Pharmacology', 'code' => 'phar'])
        ->assertRedirect(route('admin.departments.index'));
    expect(Department::where('code', 'PHAR')->exists())->toBeTrue()
        ->and(AuditLog::where('action', 'department.created')->exists())->toBeTrue();
});
it('rejects duplicate codes regardless of case', function () {
    Department::factory()->create(['code' => 'PHAR']);
    $this->actingAs(User::factory()->superAdmin()->create())
        ->post(route('admin.departments.store'), ['name' => 'X', 'code' => 'phar'])
        ->assertSessionHasErrors('code');
});
it('lets a dept admin edit only own department defaults', function () {
    [$own, $other] = Department::factory()->count(2)->create();
    $admin = User::factory()->deptAdmin($own)->create();
    $this->actingAs($admin)->put(route('admin.departments.update', $own), ['default_watch_percent' => 90, 'name' => 'Hacked'])->assertRedirect();
    expect($own->fresh()->default_watch_percent)->toBe(90)->and($own->fresh()->name)->not->toBe('Hacked');
    $this->actingAs($admin)->get(route('admin.departments.edit', $other))->assertForbidden();
    $this->actingAs($admin)->put(route('admin.departments.update', $other), ['default_watch_percent' => 10])->assertForbidden();
});
it('forbids dept admins and faculty from creating or deactivating', function () {
    $d = Department::factory()->create();
    $this->actingAs(User::factory()->deptAdmin($d)->create())->post(route('admin.departments.store'), ['name' => 'N', 'code' => 'NN'])->assertForbidden();
    $this->actingAs(User::factory()->faculty($d)->create())->post(route('admin.departments.deactivate', $d))->assertForbidden();
});
```

- [ ] **Step 2:** Run `php artisan test --filter=DepartmentTest`. Expected: FAIL.
- [ ] **Step 3:** Implement the policy, form request (strip super-admin-only fields for dept admins), controller, routes and views.
- [ ] **Step 4:** Run the filter. Expected: PASS.
- [ ] **Step 5:** Commit: `feat: department management with department-scoped policy`.

---

### Task 6: Staff management (department admins and faculty)

**Files:**
- Create: `app/Policies/UserPolicy.php`, `app/Http/Controllers/Admin/StaffController.php`, `app/Http/Requests/Admin/StaffRequest.php`, `resources/views/admin/staff/{index,create,edit}.blade.php`
- Test: `tests/Feature/Admin/StaffTest.php`

**Interfaces:**
- Consumes: `Role`, `UserStatus`, `Audit::log()`, `DepartmentPolicy`.
- Produces:
  - `UserPolicy::manageStaff(User $actor, User $target)` and `createStaff(User $actor, Role $role, ?Department $d)`: super admin can manage anyone. A dept_admin can create, edit, disable or enable only `faculty` in their own department. Faculty and students: never.
  - Routes (`admin.staff.*`): index (super admin sees all staff, filterable by department. Dept admin sees only own department), create, store, edit, update, and `POST /admin/staff/{user}/disable` and `/enable`.
  - Store creates the user with a random password, then sends a Laravel password-reset link (`Password::sendResetLink`) as the "set your password" email.
  - Guard: refuse to disable or change the role of the last active `super_admin` (validation error on `status`/`role`: `"At least one active super admin is required."`).
  - Audit: `user.created`, `user.role_changed` (details: from/to), `user.disabled`, `user.enabled`.

- [ ] **Step 1: Write failing tests**

```php
it('lets super admin appoint a department admin and sends set-password email', function () {
    Notification::fake();
    $d = Department::factory()->create();
    $this->actingAs(User::factory()->superAdmin()->create())
        ->post(route('admin.staff.store'), ['name' => 'Dr Rao', 'email' => 'rao@college.edu', 'role' => 'dept_admin', 'department_id' => $d->id])
        ->assertRedirect();
    $u = User::where('email', 'rao@college.edu')->first();
    expect($u->role)->toBe(Role::DeptAdmin)->and($u->department_id)->toBe($d->id);
    Notification::assertSentTo($u, ResetPassword::class);
});
it('lets dept admin add faculty only to own department', function () {
    [$own, $other] = Department::factory()->count(2)->create();
    $admin = User::factory()->deptAdmin($own)->create();
    $this->actingAs($admin)->post(route('admin.staff.store'), ['name' => 'F', 'email' => 'f@c.edu', 'role' => 'faculty', 'department_id' => $other->id])->assertForbidden();
    $this->actingAs($admin)->post(route('admin.staff.store'), ['name' => 'F', 'email' => 'f2@c.edu', 'role' => 'dept_admin', 'department_id' => $own->id])->assertForbidden();
    $this->actingAs($admin)->post(route('admin.staff.store'), ['name' => 'F', 'email' => 'f3@c.edu', 'role' => 'faculty', 'department_id' => $own->id])->assertRedirect();
});
it('hides other departments staff from a dept admin', function () {
    [$own, $other] = Department::factory()->count(2)->create();
    $stranger = User::factory()->faculty($other)->create();
    $admin = User::factory()->deptAdmin($own)->create();
    $this->actingAs($admin)->get(route('admin.staff.index'))->assertDontSee($stranger->email);
    $this->actingAs($admin)->get(route('admin.staff.edit', $stranger))->assertForbidden();
});
it('refuses to disable the last active super admin', function () {
    $only = User::factory()->superAdmin()->create();
    $this->actingAs($only)->post(route('admin.staff.disable', $only))->assertSessionHasErrors('status');
    expect($only->fresh()->status)->toBe(UserStatus::Active);
});
```

- [ ] **Step 2:** Run `php artisan test --filter=StaffTest`. Expected: FAIL.
- [ ] **Step 3:** Implement the policy, request, controller, guard, routes and views.
- [ ] **Step 4:** Run the filter. Expected: PASS.
- [ ] **Step 5:** Commit: `feat: staff management for department admins and faculty`.

---

### Task 7: Student list and bulk import (super admin)

**Files:**
- Create: `app/Services/StudentImporter.php`, `app/Services/ImportResult.php`, `app/Http/Controllers/Admin/StudentController.php`, `app/Http/Controllers/Admin/StudentImportController.php`, `resources/views/admin/students/{index,edit,import}.blade.php`, `resources/templates/students-import-template.xlsx` (header row only)
- Test: `tests/Feature/Admin/StudentImportTest.php`, `tests/fixtures/students-messy.csv`

**Interfaces:**
- Consumes: `Settings::get('bulk_upload_enabled')`, `Audit::log()`, `Password::sendResetLink`.
- Produces:
  - `StudentImporter::import(string $path): ImportResult`. Reads .xlsx/.csv via maatwebsite/excel. Headers are matched case-insensitively after trimming and BOM-stripping: `name` (required), `roll_number` (required), `email` (required), `phone` (optional), `department_code` (optional, must match an existing department).
  - `final class ImportResult { public int $created; /** @var list<array{row:int, reason:string}> */ public array $skipped; }`. Row numbers are 1-based spreadsheet rows (header = row 1).
  - Skip reasons (exact text): `"Missing name"`, `"Missing roll number"`, `"Invalid email"`, `"Duplicate roll number"`, `"Duplicate email"` (applies to duplicates within the file and in the DB), `"Unknown department code"`. Fully blank rows are ignored silently.
  - Created students: role student, status active, random password, set-password email sent.
  - Routes: `admin.students.index` (super admin all students. Dept admin and faculty may view a read-only list, used later for results), `admin.students.edit`/`update` (super admin only: name, roll number, email, phone, home department, status), `admin.students.import.form` GET and `admin.students.import` POST (super admin only, 403 if `bulk_upload_enabled` is false), `admin.students.import.template` GET (download the template).
  - Audit `students.imported` with details `{created, skipped_count, filename}`.

- [ ] **Step 1:** Create `tests/fixtures/students-messy.csv`. It starts with a UTF-8 BOM, has headers ` Name ,ROLL_NUMBER,Email,department_code`, and these rows: (2) a valid student with dept `PHAR`, (3) a blank row, (4) the same roll number as row 2, (5) an email `bad-email`, (6) an unknown dept `ZZZ`, (7) an existing DB user's email, (8) a valid student with no dept.
- [ ] **Step 2: Write failing tests**

```php
it('imports valid rows and reports bad ones without crashing', function () {
    Notification::fake();
    Department::factory()->create(['code' => 'PHAR']);
    User::factory()->student()->create(['email' => 'taken@college.edu']); // matches row 7
    $result = app(StudentImporter::class)->import(base_path('tests/fixtures/students-messy.csv'));
    expect($result->created)->toBe(2)
        ->and($result->skipped)->toEqual([
            ['row' => 4, 'reason' => 'Duplicate roll number'],
            ['row' => 5, 'reason' => 'Invalid email'],
            ['row' => 6, 'reason' => 'Unknown department code'],
            ['row' => 7, 'reason' => 'Duplicate email'],
        ]);
});
it('does not let a student change their own name via the profile page', function () {
    $s = User::factory()->student()->create(['name' => 'Asha Rao']);
    $this->actingAs($s)->patch('/profile', ['name' => 'Someone Else', 'email' => $s->email]);
    expect($s->fresh()->name)->toBe('Asha Rao');
});
it('restricts import to super admin and respects the setting', function () {
    $d = Department::factory()->create();
    $file = UploadedFile::fake()->createWithContent('s.csv', "name,roll_number,email\nA,R1,a@c.edu\n");
    $this->actingAs(User::factory()->deptAdmin($d)->create())->post(route('admin.students.import'), ['file' => $file])->assertForbidden();
    Settings::set('bulk_upload_enabled', false);
    $this->actingAs(User::factory()->superAdmin()->create())->post(route('admin.students.import'), ['file' => $file])->assertForbidden();
});
```

- [ ] **Step 3:** Run `php artisan test --filter=StudentImportTest`. Expected: FAIL.
- [ ] **Step 4:** Implement the importer, result DTO, controllers, routes and views. The import screen shows the created count and a table of skipped rows. Modify Breeze's `ProfileUpdateRequest`/`ProfileController` so students' `name` (and roll number) is read-only: shown but ignored on update. Staff may still edit their own name.
- [ ] **Step 5:** Run the filter. Expected: PASS.
- [ ] **Step 6:** Commit: `feat: student list and bulk import with row-level error report`.

---

### Task 8: Self sign-up with approval

**Files:**
- Modify: `app/Http/Controllers/Auth/RegisteredUserController.php`, `resources/views/auth/register.blade.php`, `routes/auth.php`
- Create: `app/Http/Controllers/Admin/ApprovalController.php`, `resources/views/admin/approvals/index.blade.php`, `app/Notifications/AccountApproved.php`
- Test: `tests/Feature/Auth/SignupApprovalTest.php`

**Interfaces:**
- Consumes: `Settings::get('signup_enabled')`, `Settings::get('allowed_email_domains')`, `Audit::log()`.
- Produces:
  - `/register` returns 404 when `signup_enabled` is false. The form fields are name, roll number, email, password (confirmed), and optional home department.
  - Email domain (the part after `@`, lowercased) must be in `allowed_email_domains`. If the list is empty, any domain is allowed. Error text: `"Please use your college email address."`
  - The new user is a student with status `pending` and is **not** logged in. They are redirected to `/login` with status `"Thanks! Your account is awaiting approval."`
  - Routes (super admin only): `admin.approvals.index`, `POST admin.approvals.approve/{user}` (status → active, sends `AccountApproved`, audit `signup.approved`), `POST admin.approvals.reject/{user}` (deletes the pending user, audit `signup.rejected` with their email). Only `pending` users can be approved or rejected, otherwise 404.

- [ ] **Step 1: Write failing tests**

```php
beforeEach(fn () => Settings::set('signup_enabled', true));

it('creates a pending student and does not log them in', function () {
    Settings::set('allowed_email_domains', ['college.edu']);
    $this->post('/register', ['name' => 'Asha', 'roll_number' => 'R100', 'email' => 'Asha@College.EDU',
        'password' => 'long-password-1', 'password_confirmation' => 'long-password-1'])->assertRedirect('/login');
    $this->assertGuest();
    $u = User::where('email', 'asha@college.edu')->first();
    expect($u->status)->toBe(UserStatus::Pending)->and($u->role)->toBe(Role::Student);
});
it('rejects non-college email domains', function () {
    Settings::set('allowed_email_domains', ['college.edu']);
    $this->post('/register', ['name' => 'X', 'roll_number' => 'R1', 'email' => 'x@gmail.com',
        'password' => 'long-password-1', 'password_confirmation' => 'long-password-1'])
        ->assertSessionHasErrors(['email' => 'Please use your college email address.']);
});
it('hides sign-up when disabled', function () {
    Settings::set('signup_enabled', false);
    $this->get('/register')->assertNotFound();
});
it('lets super admin approve, which activates and notifies', function () {
    Notification::fake();
    $p = User::factory()->student()->pending()->create();
    $this->actingAs(User::factory()->superAdmin()->create())->post(route('admin.approvals.approve', $p))->assertRedirect();
    expect($p->fresh()->status)->toBe(UserStatus::Active);
    Notification::assertSentTo($p, AccountApproved::class);
});
it('forbids dept admins from approving', function () {
    $p = User::factory()->student()->pending()->create();
    $this->actingAs(User::factory()->deptAdmin(Department::factory()->create())->create())
        ->post(route('admin.approvals.approve', $p))->assertForbidden();
});
```

- [ ] **Step 2:** Run `php artisan test --filter=SignupApprovalTest`. Expected: FAIL.
- [ ] **Step 3:** Implement the sign-up changes, approvals controller, notification, routes and view.
- [ ] **Step 4:** Run the filter, then the full suite (Breeze's own registration tests must be updated to enable sign-up and expect the pending flow). Expected: PASS.
- [ ] **Step 5:** Commit: `feat: self sign-up with college-domain check and super admin approval`.

---

### Task 9: Global settings, audit log viewer and seed data

**Files:**
- Create: `app/Http/Controllers/Admin/SettingsController.php`, `app/Http/Controllers/Admin/AuditLogController.php`, `resources/views/admin/settings/edit.blade.php`, `resources/views/admin/audit/index.blade.php`, `resources/views/layouts/admin-nav.blade.php`
- Modify: `database/seeders/DatabaseSeeder.php`, `routes/web.php`
- Test: `tests/Feature/Admin/SettingsAndAuditTest.php`

**Interfaces:**
- Consumes: `Settings`, `Audit`, `AuditLog`.
- Produces:
  - `admin.settings.edit`/`update` (super admin only): `college_name` (required ≤150), `signup_enabled` (bool), `bulk_upload_enabled` (bool), `allowed_email_domains` (textarea, one per line, each normalised to lowercase without a leading `@`, validated as a domain). Audit `settings.updated` with changed keys.
  - `admin.audit.index` (super admin only): paginated 50 per page, newest first, filter by action and user.
  - The admin navigation shows only the links the current role may use (this is cosmetic, because policies already enforce access).
  - Seeder (local only): a super admin `admin@college.test` / `password`, departments `PHAR` Pharmacology and `ANAT` Anatomy, a dept admin and a faculty member for each, 10 students, `signup_enabled = true`, `allowed_email_domains = ['college.test']`.

- [ ] **Step 1: Write failing tests**

```php
it('saves settings with normalised domains and audits', function () {
    $this->actingAs(User::factory()->superAdmin()->create())->put(route('admin.settings.update'), [
        'college_name' => 'City College', 'signup_enabled' => '1', 'bulk_upload_enabled' => '1',
        'allowed_email_domains' => "@College.EDU\n student.college.edu \n",
    ])->assertRedirect();
    expect(Settings::get('allowed_email_domains'))->toBe(['college.edu', 'student.college.edu'])
        ->and(AuditLog::where('action', 'settings.updated')->exists())->toBeTrue();
});
it('restricts settings and audit log to super admin', function () {
    $admin = User::factory()->deptAdmin(Department::factory()->create())->create();
    $this->actingAs($admin)->get(route('admin.settings.edit'))->assertForbidden();
    $this->actingAs($admin)->get(route('admin.audit.index'))->assertForbidden();
});
it('seeds a usable local dataset', function () {
    $this->seed();
    expect(User::where('email', 'admin@college.test')->first()->isSuperAdmin())->toBeTrue()
        ->and(Department::count())->toBe(2);
});
```

- [ ] **Step 2:** Run `php artisan test --filter=SettingsAndAuditTest`. Expected: FAIL.
- [ ] **Step 3:** Implement the controllers, views, navigation and seeder.
- [ ] **Step 4:** Run `php artisan test`. Expected: whole suite PASS. Run `php artisan migrate:fresh --seed`, log in as `admin@college.test` and click through departments, staff, students, import, approvals, settings and audit log.
- [ ] **Step 5:** Commit: `feat: global settings, audit log viewer and local seed data`.

---

## Phase 1 done when

- `php artisan test` passes in full.
- A super admin can create departments, appoint department admins, import
  students, approve sign-ups and change settings, and every one of those
  actions appears in the audit log.
- A department admin can manage only their own department's defaults and faculty.
- Disabled and pending users can't use the app.
