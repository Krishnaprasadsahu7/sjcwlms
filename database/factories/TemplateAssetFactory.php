<?php

namespace Database\Factories;

use App\Models\Department;
use App\Models\TemplateAsset;
use Illuminate\Database\Eloquent\Factories\Factory;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;

/**
 * @extends Factory<TemplateAsset>
 */
class TemplateAssetFactory extends Factory
{
    public function definition(): array
    {
        return [
            'department_id' => Department::factory(),
            'type' => 'image',
            'path' => fn (array $a) => 'certificate-assets/'.$a['department_id'].'/'.Str::uuid().'.png',
            'original_name' => fake()->word().'.png',
        ];
    }

    /** Also write a small real PNG at the asset's path on the local disk (call Storage::fake('local') first). */
    public function png(): static
    {
        return $this->afterCreating(function (TemplateAsset $asset) {
            $img = imagecreatetruecolor(40, 20);
            imagefill($img, 0, 0, imagecolorallocate($img, 29, 92, 222));
            imagefilledrectangle($img, 10, 5, 29, 14, imagecolorallocate($img, 255, 255, 255));
            ob_start();
            imagepng($img);
            $bytes = (string) ob_get_clean();
            imagedestroy($img);

            Storage::disk('local')->put($asset->path, $bytes);
        });
    }
}
