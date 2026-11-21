<?php

use App\Models\AuditLog;
use App\Models\Course;
use App\Models\Department;
use App\Models\Enrollment;
use App\Models\Lesson;
use App\Models\LessonProgress;
use App\Models\User;
use PhpOffice\PhpSpreadsheet\IOFactory;

beforeEach(function () {
    $this->pharm = Department::factory()->create(['name' => 'Pharmacology', 'code' => 'PHAR']);
    $this->anat = Department::factory()->create(['name' => 'Anatomy', 'code' => 'ANAT']);
    $this->course = Course::factory()->for($this->pharm)->published()->create(['title' => 'Drug Basics']);
    [$this->l1] = Lesson::factory()->for($this->course)->video(100)->count(2)->sequence(['position' => 1], ['position' => 2])->create();
    $this->admin = User::factory()->deptAdmin($this->pharm)->create();

    // Asha: Anatomy student, 1 of 2 lessons done. Ravi: Pharmacology student, finished. Meena: no home department.
    $this->asha = User::factory()->create(['name' => 'Asha Anatomy', 'department_id' => $this->anat->id, 'roll_number' => 'A-01']);
    $this->ravi = User::factory()->create(['name' => 'Ravi Pharm', 'department_id' => $this->pharm->id, 'roll_number' => 'P-01']);
    $this->meena = User::factory()->create(['name' => 'Meena Free', 'department_id' => null]);
    $e = Enrollment::factory()->for($this->asha)->for($this->course)->create();
    LessonProgress::factory()->for($e)->for($this->l1)->create(['percent_watched' => 100, 'completed_at' => now()]);
    Enrollment::factory()->for($this->ravi)->for($this->course)->create(['completed_lessons_at' => now()]);
    Enrollment::factory()->for($this->meena)->for($this->course)->create();
});

it('shows a department the students from other departments learning its course', function () {
    $this->actingAs($this->admin)->get(route('admin.courses.learners', $this->course))
        ->assertOk()
        ->assertSeeInOrder(['Asha Anatomy', 'ANAT'])
        ->assertSee('Ravi Pharm')->assertSee('Meena Free')
        ->assertSee('1/2')->assertSee('50%')
        ->assertSee('Anatomy')->assertSee('No home department');
});

it('summarises learners by home department', function () {
    $html = $this->actingAs($this->admin)->get(route('admin.courses.learners', $this->course))->getContent();
    expect(preg_match('/>\s*3\s*<\/span>\s*<span[^>]*>\s*Learners\s*</', $html))->toBe(1)
        ->and(preg_match('/>\s*1\s*<\/span>\s*<span[^>]*>\s*Finished all lessons\s*</', $html))->toBe(1)
        ->and(preg_match('/>\s*2\s*<\/span>\s*<span[^>]*>\s*In progress\s*</', $html))->toBe(1)
        ->and(preg_match('/>\s*3\s*<\/span>\s*<span[^>]*>\s*Departments\s*</', $html))->toBe(1);
});

it('filters by home department, status and search', function () {
    $url = fn (array $q) => route('admin.courses.learners', [$this->course] + $q);
    $this->actingAs($this->admin)->get($url(['home_department' => $this->anat->id]))->assertSee('Asha Anatomy')->assertDontSee('Ravi Pharm')->assertDontSee('Meena Free');
    $this->actingAs($this->admin)->get($url(['home_department' => 'none']))->assertSee('Meena Free')->assertDontSee('Asha Anatomy');
    $this->actingAs($this->admin)->get($url(['status' => 'completed']))->assertSee('Ravi Pharm')->assertDontSee('Asha Anatomy');
    $this->actingAs($this->admin)->get($url(['q' => 'A-01']))->assertSee('Asha Anatomy')->assertDontSee('Ravi Pharm');
    $this->actingAs($this->admin)->get($url(['q' => '%']))->assertDontSee('Asha Anatomy');
    $this->actingAs($this->admin)->get($url(['status' => 'bogus']))->assertSessionHasErrors('status');
});

it('limits learners to the course department staff', function () {
    $this->actingAs(User::factory()->deptAdmin($this->anat)->create())->get(route('admin.courses.learners', $this->course))->assertForbidden();
    $faculty = User::factory()->faculty($this->pharm)->create();
    $this->actingAs($faculty)->get(route('admin.courses.learners', $this->course))->assertForbidden();
    $this->course->faculty()->attach($faculty);
    $this->actingAs($faculty)->get(route('admin.courses.learners', $this->course))->assertOk();
    $this->actingAs($this->asha)->get(route('admin.courses.learners', $this->course))->assertForbidden();
    $this->actingAs(User::factory()->deptAdmin($this->anat)->create())->get(route('admin.courses.learners.export', $this->course))->assertForbidden();
});

it('shows the overview of only the department\'s own courses', function () {
    Course::factory()->for($this->anat)->published()->create(['title' => 'Bones 101']);
    $this->actingAs($this->admin)->get(route('admin.learners.index'))
        ->assertOk()->assertSee('Drug Basics')->assertDontSee('Bones 101')->assertSee('Anatomy');

    $su = User::factory()->superAdmin()->create();
    $this->actingAs($su)->get(route('admin.learners.index'))->assertSee('Drug Basics')->assertSee('Bones 101');
    $this->actingAs($su)->get(route('admin.learners.index', ['department' => $this->anat->id]))->assertSee('Bones 101')->assertDontSee('Drug Basics');
});

it('exports the learners as text-only excel and audits it', function () {
    $this->asha->update(['name' => '=HYPERLINK("http://evil")']);
    $response = $this->actingAs($this->admin)->get(route('admin.courses.learners.export', $this->course));
    $response->assertOk()->assertDownload();

    $path = tempnam(sys_get_temp_dir(), 'lx').'.xlsx';
    file_put_contents($path, $response->streamedContent());
    $sheet = IOFactory::load($path)->getActiveSheet();
    $rows = $sheet->toArray();
    unlink($path);

    expect($rows[0])->toContain('Home department')->toContain('Progress %')
        ->and(count($rows))->toBe(4)
        ->and(collect($rows)->pluck(3)->all())->toContain('Anatomy', 'Pharmacology', 'No home department');
    $cell = $sheet->getCell('A'.(collect($rows)->search(fn ($r) => str_starts_with((string) $r[0], '=')) + 1));
    expect($cell->getDataType())->toBe('s')
        ->and(AuditLog::where('action', 'learners.exported')->exists())->toBeTrue();
});

it('exports the department overview with a course column', function () {
    $response = $this->actingAs($this->admin)->get(route('admin.learners.export'));
    $path = tempnam(sys_get_temp_dir(), 'lx').'.xlsx';
    file_put_contents($path, $response->streamedContent());
    $rows = IOFactory::load($path)->getActiveSheet()->toArray();
    unlink($path);
    expect($rows[0][0])->toBe('Course')->and($rows[1][0])->toBe('Drug Basics')->and(count($rows))->toBe(4);
});
