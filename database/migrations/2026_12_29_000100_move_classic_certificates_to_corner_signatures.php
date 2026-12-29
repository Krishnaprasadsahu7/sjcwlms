<?php

use App\Support\Certificates\DefaultLayout;
use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;

/**
 * Data only. Every template whose latest version is still exactly the old "Classic" layout
 * (DefaultLayout::classicV1Elements(), A4 landscape) gets one new version with the new
 * default layout: HoD bottom left, Principal bottom right, QR in the middle. The new
 * version keeps the old one's background and creator. Versions are immutable, so nothing
 * existing is changed; edited templates are left alone. Running it again does nothing.
 */
return new class extends Migration
{
    public function up(): void
    {
        $classic = self::canonical(DefaultLayout::classicV1Elements());
        $elements = json_encode(DefaultLayout::elements());

        $latest = DB::table('certificate_template_versions as v')
            ->whereRaw('v.version = (select max(v2.version) from certificate_template_versions v2 where v2.template_id = v.template_id)')
            ->where('v.page_size', DefaultLayout::PAGE_SIZE)
            ->where('v.orientation', DefaultLayout::ORIENTATION)
            ->get(['v.id', 'v.template_id', 'v.version', 'v.background_asset_id', 'v.elements', 'v.created_by']);

        foreach ($latest as $row) {
            $current = json_decode((string) $row->elements, true);
            if (! is_array($current) || self::canonical($current) !== $classic) {
                continue;
            }

            DB::transaction(function () use ($row, $elements) {
                // Lock the template row as the app does, so a save in the meantime can't take the number.
                DB::table('certificate_templates')->where('id', $row->template_id)->lockForUpdate()->first();
                $next = (int) DB::table('certificate_template_versions')->where('template_id', $row->template_id)->max('version') + 1;
                if ($next !== (int) $row->version + 1) {
                    return; // someone saved a newer version meanwhile
                }

                $now = now();
                DB::table('certificate_template_versions')->insert([
                    'template_id' => $row->template_id,
                    'version' => $next,
                    'page_size' => DefaultLayout::PAGE_SIZE,
                    'orientation' => DefaultLayout::ORIENTATION,
                    'background_asset_id' => $row->background_asset_id,
                    'elements' => $elements,
                    'created_by' => $row->created_by,
                    'created_at' => $now,
                    'updated_at' => $now,
                ]);
            });
        }
    }

    /** Versions are immutable and may already have been used: nothing to undo. */
    public function down(): void {}

    /**
     * Elements in a comparable form: numbers as floats and keys sorted, so 20 and 20.0, or a
     * JSON column that reorders keys, still match.
     */
    private static function canonical(mixed $value): mixed
    {
        if (is_array($value)) {
            $out = [];
            foreach ($value as $k => $v) {
                $out[$k] = self::canonical($v);
            }
            if (! array_is_list($out)) {
                ksort($out);
            }

            return $out;
        }

        return is_int($value) || is_float($value) ? (float) $value : $value;
    }
};
