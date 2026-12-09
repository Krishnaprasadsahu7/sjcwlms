<?php

use App\Models\CertificateTemplate;
use App\Models\CertificateTemplateVersion;
use App\Models\Department;

it('seeds default certificate templates and grade bands idempotently', function () {
    $this->seed();
    $this->seed();

    $phar = Department::firstWhere('code', 'PHAR');
    $anat = Department::firstWhere('code', 'ANAT');

    expect(CertificateTemplate::count())->toBe(2)
        ->and(CertificateTemplateVersion::count())->toBe(2)
        ->and($phar->defaultTemplate)->not->toBeNull()
        ->and($phar->defaultTemplate->name)->toBe('Classic')
        ->and($anat->defaultTemplate)->not->toBeNull()
        ->and($phar->gradeBands()->count())->toBe(3)
        ->and($phar->gradeFor(95))->toBe('A')
        ->and($phar->gradeFor(80))->toBe('B')
        ->and($phar->gradeFor(50))->toBe('C')
        ->and($phar->gradeFor(49))->toBeNull();
});
