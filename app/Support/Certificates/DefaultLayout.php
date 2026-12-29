<?php

namespace App\Support\Certificates;

/**
 * The starting layout of a new template (A4 landscape, 297 × 210 mm): a title, the
 * student's name, a sentence, the issue date, then along the bottom the Head of
 * Department's signature (left), the QR code with the certificate number under it
 * (centre) and the college Principal's signature (right).
 */
final class DefaultLayout
{
    public const PAGE_SIZE = 'A4';

    public const ORIENTATION = 'landscape';

    /** @return list<array<string, mixed>> elements in normalised form */
    public static function elements(): array
    {
        return [
            self::element('title', 'text', 20, 28, 257, 20, ['font' => 'serif', 'size' => 34, 'color' => '#1D3557', 'bold' => true], ['text' => 'Certificate of Completion']),
            self::element('name', 'field', 20, 62, 257, 22, ['font' => 'script', 'size' => 40], ['field' => 'student_name']),
            self::element('sentence', 'sentence', 30, 94, 237, 30, ['font' => 'serif', 'size' => 16, 'color' => '#333333'], [
                'text' => 'This is to certify that {student_name} has successfully completed {course_title} with a score of {score_marks} marks.',
            ]),
            self::element('issue_date', 'sentence', 98.5, 130, 100, 9, ['size' => 11, 'color' => '#333333'], ['text' => 'Date of issue: {issue_date}']),
            self::element('signature_1', 'signature', 25, 156, 72, 38, ['size' => 11], ['source' => TemplateElements::SOURCE_DEPARTMENT, 'name' => '', 'title' => 'Head of Department']),
            self::element('qr', 'qr', 135, 158, 27, 27, [], []),
            self::element('number', 'sentence', 108.5, 186, 80, 7, ['size' => 9, 'color' => '#555555'], ['text' => 'Certificate No. {certificate_number}']),
            self::element('signature_2', 'signature', 200, 156, 72, 38, ['size' => 11], ['source' => TemplateElements::SOURCE_PRINCIPAL]),
        ];
    }

    /**
     * The default layout until 2026-12-29 (both signatures in the middle, no images). Frozen:
     * the migration that moves unedited "Classic" templates to the new layout matches on it.
     *
     * @return list<array<string, mixed>>
     */
    public static function classicV1Elements(): array
    {
        return [
            self::element('title', 'text', 20, 28, 257, 20, ['font' => 'serif', 'size' => 34, 'color' => '#1D3557', 'bold' => true], ['text' => 'Certificate of Completion']),
            self::element('name', 'field', 20, 62, 257, 22, ['font' => 'script', 'size' => 40], ['field' => 'student_name']),
            self::element('sentence', 'sentence', 30, 94, 237, 30, ['font' => 'serif', 'size' => 16, 'color' => '#333333'], [
                'text' => 'This is to certify that {student_name} has successfully completed {course_title} with a score of {score_percent}.',
            ]),
            self::element('signature_1', 'signature', 90, 150, 60, 36, ['size' => 11], ['name' => '', 'title' => 'Head of Department']),
            self::element('signature_2', 'signature', 165, 150, 60, 36, ['size' => 11], ['name' => '', 'title' => 'Principal']),
            self::element('issue_date', 'field', 20, 168, 65, 10, ['size' => 10, 'align' => 'left'], ['field' => 'issue_date']),
            self::element('number', 'field', 20, 180, 65, 10, ['size' => 10, 'color' => '#555555', 'align' => 'left'], ['field' => 'certificate_number']),
            self::element('qr', 'qr', 250, 163, 27, 27, [], []),
        ];
    }

    /**
     * @param  array<string, mixed>  $style
     * @param  array<string, mixed>  $extra
     * @return array<string, mixed>
     */
    private static function element(string $id, string $type, float $x, float $y, float $w, float $h, array $style, array $extra): array
    {
        return ['id' => $id, 'type' => $type, 'x' => $x, 'y' => $y, 'w' => $w, 'h' => $h, 'rotation' => 0,
            'style' => array_merge(TemplateElements::STYLE_DEFAULTS, $style)] + $extra;
    }
}
