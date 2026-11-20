<?php

use App\Models\Department;
use App\Models\User;
use App\Services\StudentImporter;
use App\Support\Settings;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Notification;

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
    $s = User::where('roll_number', 'R001')->first();
    expect($s->role->value)->toBe('student')->and($s->status->value)->toBe('active')
        ->and($s->department->code)->toBe('PHAR');
});

it('does not let a student change their own name via the profile page', function () {
    $s = User::factory()->student()->create(['name' => 'Asha Rao']);
    $this->actingAs($s)->patch('/profile', ['name' => 'Someone Else', 'email' => $s->email]);
    expect($s->fresh()->name)->toBe('Asha Rao');
});

it('lets staff still edit their own name', function () {
    $u = User::factory()->superAdmin()->create(['name' => 'Old']);
    $this->actingAs($u)->patch('/profile', ['name' => 'New', 'email' => $u->email]);
    expect($u->fresh()->name)->toBe('New');
});

it('restricts import to super admin and respects the setting', function () {
    $d = Department::factory()->create();
    $file = UploadedFile::fake()->createWithContent('s.csv', "name,roll_number,email\nA,R1,a@c.edu\n");
    $this->actingAs(User::factory()->deptAdmin($d)->create())->post(route('admin.students.import'), ['file' => $file])->assertForbidden();
    Settings::set('bulk_upload_enabled', false);
    $this->actingAs(User::factory()->superAdmin()->create())->post(route('admin.students.import'), ['file' => $file])->assertForbidden();
});

it('imports through the upload route and audits it', function () {
    Notification::fake();
    $file = UploadedFile::fake()->createWithContent('s.csv', "name,roll_number,email\nA,R1,a@c.edu\n");
    $this->actingAs(User::factory()->superAdmin()->create())->post(route('admin.students.import'), ['file' => $file])->assertOk()->assertSee('Created: 1');
    expect(User::where('roll_number', 'R1')->exists())->toBeTrue();
    $this->assertDatabaseHas('audit_logs', ['action' => 'students.imported']);
});

it('limits student edit and update to super admin, and lists read-only for staff', function () {
    $d = Department::factory()->create();
    $s = User::factory()->student()->create(['department_id' => $d->id]);
    foreach ([User::factory()->deptAdmin($d)->create(), User::factory()->faculty($d)->create()] as $u) {
        $this->actingAs($u)->get(route('admin.students.index'))->assertOk();
        $this->actingAs($u)->get(route('admin.students.edit', $s))->assertForbidden();
        $this->actingAs($u)->put(route('admin.students.update', $s), ['name' => 'X'])->assertForbidden();
    }
    $admin = User::factory()->superAdmin()->create();
    $this->actingAs($admin)->put(route('admin.students.update', $s), [
        'name' => 'New Name', 'roll_number' => 'ZZ9', 'email' => 'new@c.edu', 'phone' => '123', 'department_id' => $d->id, 'status' => 'disabled',
    ])->assertRedirect(route('admin.students.index'));
    expect($s->fresh()->name)->toBe('New Name')->and($s->fresh()->status->value)->toBe('disabled');
});

it('imports an xlsx file with numeric roll numbers and serves the template', function () {
    Notification::fake();
    $book = new PhpOffice\PhpSpreadsheet\Spreadsheet;
    $book->getActiveSheet()->fromArray([['name', 'roll_number', 'email'], ['Xl Student', 12345, 'xl@c.edu']]);
    $path = tempnam(sys_get_temp_dir(), 'xl').'.xlsx';
    (new PhpOffice\PhpSpreadsheet\Writer\Xlsx($book))->save($path);
    $result = app(StudentImporter::class)->import($path);
    expect($result->created)->toBe(1)->and(User::where('roll_number', '12345')->exists())->toBeTrue();
    $this->actingAs(User::factory()->superAdmin()->create())->get(route('admin.students.import.template'))->assertOk();
});
