<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;

/**
 * Data only. Every template whose latest version is still exactly the old "Classic" layout
 * (OLD_LAYOUT, A4 landscape) gets one new version with the new default layout (NEW_LAYOUT):
 * HoD bottom left, Principal bottom right, QR in the middle. Both layouts are frozen here as
 * data, so later changes to DefaultLayout never change what this migration does. The new
 * version keeps the old one's background and creator. Versions are immutable, so nothing
 * existing is changed; edited templates are left alone. Running it again does nothing.
 */
return new class extends Migration
{
    /** The default layout until 2026-12-29 (DefaultLayout::classicV1Elements()), frozen here. */
    private const OLD_LAYOUT = [
        [
            'id' => 'title',
            'type' => 'text',
            'x' => 20.0,
            'y' => 28.0,
            'w' => 257.0,
            'h' => 20.0,
            'rotation' => 0,
            'style' => ['font' => 'serif', 'size' => 34, 'color' => '#1D3557', 'bold' => true, 'italic' => false, 'align' => 'center'],
            'text' => 'Certificate of Completion',
        ],
        [
            'id' => 'name',
            'type' => 'field',
            'x' => 20.0,
            'y' => 62.0,
            'w' => 257.0,
            'h' => 22.0,
            'rotation' => 0,
            'style' => ['font' => 'script', 'size' => 40, 'color' => '#000000', 'bold' => false, 'italic' => false, 'align' => 'center'],
            'field' => 'student_name',
        ],
        [
            'id' => 'sentence',
            'type' => 'sentence',
            'x' => 30.0,
            'y' => 94.0,
            'w' => 237.0,
            'h' => 30.0,
            'rotation' => 0,
            'style' => ['font' => 'serif', 'size' => 16, 'color' => '#333333', 'bold' => false, 'italic' => false, 'align' => 'center'],
            'text' => 'This is to certify that {student_name} has successfully completed {course_title} with a score of {score_percent}.',
        ],
        [
            'id' => 'signature_1',
            'type' => 'signature',
            'x' => 90.0,
            'y' => 150.0,
            'w' => 60.0,
            'h' => 36.0,
            'rotation' => 0,
            'style' => ['font' => 'sans', 'size' => 11, 'color' => '#000000', 'bold' => false, 'italic' => false, 'align' => 'center'],
            'name' => '',
            'title' => 'Head of Department',
        ],
        [
            'id' => 'signature_2',
            'type' => 'signature',
            'x' => 165.0,
            'y' => 150.0,
            'w' => 60.0,
            'h' => 36.0,
            'rotation' => 0,
            'style' => ['font' => 'sans', 'size' => 11, 'color' => '#000000', 'bold' => false, 'italic' => false, 'align' => 'center'],
            'name' => '',
            'title' => 'Principal',
        ],
        [
            'id' => 'issue_date',
            'type' => 'field',
            'x' => 20.0,
            'y' => 168.0,
            'w' => 65.0,
            'h' => 10.0,
            'rotation' => 0,
            'style' => ['font' => 'sans', 'size' => 10, 'color' => '#000000', 'bold' => false, 'italic' => false, 'align' => 'left'],
            'field' => 'issue_date',
        ],
        [
            'id' => 'number',
            'type' => 'field',
            'x' => 20.0,
            'y' => 180.0,
            'w' => 65.0,
            'h' => 10.0,
            'rotation' => 0,
            'style' => ['font' => 'sans', 'size' => 10, 'color' => '#555555', 'bold' => false, 'italic' => false, 'align' => 'left'],
            'field' => 'certificate_number',
        ],
        [
            'id' => 'qr',
            'type' => 'qr',
            'x' => 250.0,
            'y' => 163.0,
            'w' => 27.0,
            'h' => 27.0,
            'rotation' => 0,
            'style' => ['font' => 'sans', 'size' => 16, 'color' => '#000000', 'bold' => false, 'italic' => false, 'align' => 'center'],
        ],
    ];

    /** The new default layout of 2026-12-29 (DefaultLayout::elements() then), frozen here. */
    private const NEW_LAYOUT = [
        [
            'id' => 'title',
            'type' => 'text',
            'x' => 20.0,
            'y' => 28.0,
            'w' => 257.0,
            'h' => 20.0,
            'rotation' => 0,
            'style' => ['font' => 'serif', 'size' => 34, 'color' => '#1D3557', 'bold' => true, 'italic' => false, 'align' => 'center'],
            'text' => 'Certificate of Completion',
        ],
        [
            'id' => 'name',
            'type' => 'field',
            'x' => 20.0,
            'y' => 62.0,
            'w' => 257.0,
            'h' => 22.0,
            'rotation' => 0,
            'style' => ['font' => 'script', 'size' => 40, 'color' => '#000000', 'bold' => false, 'italic' => false, 'align' => 'center'],
            'field' => 'student_name',
        ],
        [
            'id' => 'sentence',
            'type' => 'sentence',
            'x' => 30.0,
            'y' => 94.0,
            'w' => 237.0,
            'h' => 30.0,
            'rotation' => 0,
            'style' => ['font' => 'serif', 'size' => 16, 'color' => '#333333', 'bold' => false, 'italic' => false, 'align' => 'center'],
            'text' => 'This is to certify that {student_name} has successfully completed {course_title} with a score of {score_percent}.',
        ],
        [
            'id' => 'issue_date',
            'type' => 'sentence',
            'x' => 98.5,
            'y' => 130.0,
            'w' => 100.0,
            'h' => 9.0,
            'rotation' => 0,
            'style' => ['font' => 'sans', 'size' => 11, 'color' => '#333333', 'bold' => false, 'italic' => false, 'align' => 'center'],
            'text' => 'Date of issue: {issue_date}',
        ],
        [
            'id' => 'signature_1',
            'type' => 'signature',
            'x' => 25.0,
            'y' => 156.0,
            'w' => 72.0,
            'h' => 38.0,
            'rotation' => 0,
            'style' => ['font' => 'sans', 'size' => 11, 'color' => '#000000', 'bold' => false, 'italic' => false, 'align' => 'center'],
            'source' => 'department',
            'name' => '',
            'title' => 'Head of Department',
        ],
        [
            'id' => 'qr',
            'type' => 'qr',
            'x' => 135.0,
            'y' => 158.0,
            'w' => 27.0,
            'h' => 27.0,
            'rotation' => 0,
            'style' => ['font' => 'sans', 'size' => 16, 'color' => '#000000', 'bold' => false, 'italic' => false, 'align' => 'center'],
        ],
        [
            'id' => 'number',
            'type' => 'sentence',
            'x' => 108.5,
            'y' => 186.0,
            'w' => 80.0,
            'h' => 7.0,
            'rotation' => 0,
            'style' => ['font' => 'sans', 'size' => 9, 'color' => '#555555', 'bold' => false, 'italic' => false, 'align' => 'center'],
            'text' => 'Certificate No. {certificate_number}',
        ],
        [
            'id' => 'signature_2',
            'type' => 'signature',
            'x' => 200.0,
            'y' => 156.0,
            'w' => 72.0,
            'h' => 38.0,
            'rotation' => 0,
            'style' => ['font' => 'sans', 'size' => 11, 'color' => '#000000', 'bold' => false, 'italic' => false, 'align' => 'center'],
            'source' => 'principal',
        ],
    ];

    public function up(): void
    {
        $classic = self::canonical(self::OLD_LAYOUT);
        $elements = json_encode(self::NEW_LAYOUT);

        $latest = DB::table('certificate_template_versions as v')
            ->whereRaw('v.version = (select max(v2.version) from certificate_template_versions v2 where v2.template_id = v.template_id)')
            ->where('v.page_size', 'A4')
            ->where('v.orientation', 'landscape')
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
                    'page_size' => 'A4',
                    'orientation' => 'landscape',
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
