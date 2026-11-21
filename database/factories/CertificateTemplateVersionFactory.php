<?php

namespace Database\Factories;

use App\Models\CertificateTemplate;
use App\Models\CertificateTemplateVersion;
use App\Models\User;
use App\Support\Certificates\TemplateElements;
use Illuminate\Database\Eloquent\Factories\Factory;

/**
 * @extends Factory<CertificateTemplateVersion>
 */
class CertificateTemplateVersionFactory extends Factory
{
    public function definition(): array
    {
        $style = fn (array $s) => $s + TemplateElements::STYLE_DEFAULTS;

        return [
            'template_id' => CertificateTemplate::factory(),
            // The next version of the template, so several versions can be made for one template.
            'version' => fn (array $a) => (int) CertificateTemplateVersion::where('template_id', $a['template_id'])->max('version') + 1,
            'page_size' => 'A4',
            'orientation' => 'landscape',
            'background_asset_id' => null,
            'elements' => [
                ['id' => 'title', 'type' => 'text', 'text' => 'Certificate of Completion', 'x' => 20, 'y' => 30, 'w' => 257, 'h' => 20, 'rotation' => 0,
                    'style' => $style(['font' => 'serif', 'size' => 32, 'bold' => true])],
                ['id' => 'name', 'type' => 'field', 'field' => 'student_name', 'x' => 20, 'y' => 80, 'w' => 257, 'h' => 20, 'rotation' => 0,
                    'style' => $style(['size' => 28])],
            ],
            'created_by' => User::factory(),
        ];
    }
}
