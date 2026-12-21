<?php

namespace App\Console\Commands;

use App\Models\Department;
use App\Support\Audit;
use App\Support\ImageReencoder;
use Illuminate\Console\Command;
use Illuminate\Support\Arr;
use Illuminate\Support\Facades\Storage;
use Illuminate\Validation\ValidationException;

class ReencodeDepartmentLogos extends Command
{
    protected $signature = 'lms:reencode-logos {--dry-run : List what would be converted without changing anything}';

    protected $description = 'Re-encode department logos uploaded before logos were re-encoded (strips metadata, caps size at 600 px)';

    public function handle(): int
    {
        $dry = (bool) $this->option('dry-run');
        $disk = Storage::disk('public');
        $converted = 0;

        foreach (Department::whereNotNull('logo_path')->orderBy('id')->get() as $department) {
            $old = $department->logo_path;
            if (preg_match('#^departments/[0-9a-f]{8}-[0-9a-f]{4}-[0-9a-f]{4}-[0-9a-f]{4}-[0-9a-f]{12}\.png$#D', $old) === 1) {
                continue; // already re-encoded
            }
            if (! $disk->exists($old)) {
                $this->warn("{$department->code}: file missing, skipped ({$old})");

                continue;
            }
            if ($dry) {
                if (@getimagesizefromstring((string) $disk->get($old)) === false) {
                    $this->warn("{$department->code}: file unreadable, left as it was ({$old})");

                    continue;
                }
                $this->line("{$department->code}: would convert {$old}");
                $converted++;

                continue;
            }

            try {
                $new = ImageReencoder::storePublicLogo((string) $disk->get($old));
            } catch (ValidationException $e) {
                $unwritable = in_array(ImageReencoder::LOGO_SAVE_ERROR, Arr::flatten($e->errors()), true);
                $this->warn("{$department->code}: ".($unwritable ? 'new file could not be written' : 'file unreadable').", left as it was ({$old})");

                continue;
            }

            if (! $disk->exists($new)) {
                $this->warn("{$department->code}: new file was not written, left as it was ({$old})");

                continue;
            }
            // Only if the logo is still the one we read: an admin may have replaced it during the run.
            if (Department::whereKey($department->getKey())->where('logo_path', $old)->update(['logo_path' => $new]) === 0) {
                $disk->delete($new);
                $this->warn("{$department->code}: changed meanwhile, skipped ({$old})");

                continue;
            }
            $disk->delete($old);
            Audit::log('department.logo_reencoded', $department, ['from' => $old, 'to' => $new]);
            $this->line("{$department->code}: converted {$old} -> {$new}");
            $converted++;
        }

        $this->info($dry ? "{$converted} would be converted" : "{$converted} converted");

        return self::SUCCESS;
    }
}
