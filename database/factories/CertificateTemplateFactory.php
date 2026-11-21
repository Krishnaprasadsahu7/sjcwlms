<?php

namespace Database\Factories;

use App\Models\CertificateTemplate;
use App\Models\CertificateTemplateVersion;
use App\Models\Department;
use App\Models\User;
use App\Support\Certificates\DefaultLayout;
use Illuminate\Database\Eloquent\Factories\Factory;

/**
 * @extends Factory<CertificateTemplate>
 */
class CertificateTemplateFactory extends Factory
{
    public function definition(): array
    {
        return [
            'department_id' => Department::factory(),
            'name' => ucfirst(fake()->words(2, true)).' certificate',
            'is_archived' => false,
        ];
    }

    public function archived(): static
    {
        return $this->state(fn () => ['is_archived' => true]);
    }

    /**
     * Also create version 1 with the default layout (A4 landscape), created by a dept admin of the template's department.
     *
     * @param  array<string, mixed>  $versionOverrides
     */
    public function withVersion(array $versionOverrides = []): static
    {
        return $this->afterCreating(function (CertificateTemplate $template) use ($versionOverrides) {
            CertificateTemplateVersion::factory()->create(array_merge([
                'template_id' => $template->id,
                'version' => 1,
                'page_size' => DefaultLayout::PAGE_SIZE,
                'orientation' => DefaultLayout::ORIENTATION,
                'elements' => DefaultLayout::elements(),
                'created_by' => User::factory()->deptAdmin($template->department)->create()->id,
            ], $versionOverrides));
        });
    }
}
