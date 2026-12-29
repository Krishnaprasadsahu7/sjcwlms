<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;

/**
 * Data only. The default certificate sentence now gives the score as marks ("18 out of 20
 * marks") instead of a percentage. Every template whose latest version still has the old
 * default sentence word for word gets one new version in which only that sentence's text is
 * changed; the rest of the layout (signatures, positions, background) is copied as it is.
 * Versions are immutable, so nothing existing is changed, and templates whose sentence was
 * edited are left alone. Running it again does nothing.
 */
return new class extends Migration
{
    /** The default sentence until 2026-12-29, frozen here. */
    private const OLD_TEXT = 'This is to certify that {student_name} has successfully completed {course_title} with a score of {score_percent}.';

    /** The new default sentence of 2026-12-29, frozen here. */
    private const NEW_TEXT = 'This is to certify that {student_name} has successfully completed {course_title} with a score of {score_marks} marks.';

    public function up(): void
    {
        $latest = DB::table('certificate_template_versions as v')
            ->whereRaw('v.version = (select max(v2.version) from certificate_template_versions v2 where v2.template_id = v.template_id)')
            ->get(['v.id', 'v.template_id', 'v.version', 'v.page_size', 'v.orientation', 'v.background_asset_id', 'v.elements', 'v.created_by']);

        foreach ($latest as $row) {
            $elements = json_decode((string) $row->elements, true);
            if (! is_array($elements)) {
                continue;
            }

            $changed = false;
            foreach ($elements as $i => $element) {
                if (is_array($element) && ($element['type'] ?? null) === 'sentence' && ($element['text'] ?? null) === self::OLD_TEXT) {
                    $elements[$i]['text'] = self::NEW_TEXT;
                    $changed = true;
                }
            }
            if (! $changed) {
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
                    'page_size' => $row->page_size,
                    'orientation' => $row->orientation,
                    'background_asset_id' => $row->background_asset_id,
                    'elements' => json_encode($elements),
                    'created_by' => $row->created_by,
                    'created_at' => $now,
                    'updated_at' => $now,
                ]);
            });
        }
    }

    /** Versions are immutable and may already have been used: nothing to undo. */
    public function down(): void {}
};
