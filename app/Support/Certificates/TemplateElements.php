<?php

namespace App\Support\Certificates;

use App\Models\TemplateAsset;
use Illuminate\Validation\ValidationException;

/**
 * The certificate element schema. validateForPage() checks a version's elements
 * against the page and the department's assets and returns them normalised:
 * lengths rounded to 0.1 mm, style defaults filled in, unknown keys dropped and ids kept.
 */
final class TemplateElements
{
    public const TYPES = ['text', 'field', 'sentence', 'image', 'signature', 'qr'];

    /** FieldKey: the only field names and {placeholder} names. */
    public const FIELDS = [
        'student_name',
        'roll_number',
        'student_department',
        'course_title',
        'course_department',
        'score_marks',
        'score_percent',
        'grade',
        'issue_date',
        'completion_date',
        'certificate_number',
        'course_duration',
    ];

    /** Friendly name of each field, as staff see it in the designer. */
    public const FIELD_LABELS = [
        'student_name' => 'Student name',
        'roll_number' => 'Roll number',
        'student_department' => 'Student department',
        'course_title' => 'Course title',
        'course_department' => 'Course department',
        'score_marks' => 'Score (marks)',
        'score_percent' => 'Score (%)',
        'grade' => 'Grade',
        'issue_date' => 'Issue date',
        'completion_date' => 'Completion date',
        'certificate_number' => 'Certificate number',
        'course_duration' => 'Course duration',
    ];

    public const FONTS = ['sans', 'serif', 'script', 'devanagari'];

    public const ALIGNS = ['left', 'center', 'right'];

    public const ROTATIONS = [0, 90];

    public const MAX_ELEMENTS = 60;

    public const MIN_FONT_SIZE = 6;

    public const MAX_FONT_SIZE = 96;

    /** How far (mm) a box may run past the page edge. */
    public const EDGE_TOLERANCE = 1.0;

    public const MAX_TEXT_LENGTH = 1000;

    public const MAX_LABEL_LENGTH = 100;

    public const STYLE_DEFAULTS = [
        'font' => 'sans',
        'size' => 16,
        'color' => '#000000',
        'bold' => false,
        'italic' => false,
        'align' => 'center',
    ];

    /** Where a signature's image, name and title come from. */
    public const SOURCE_DEPARTMENT = 'department';

    /** The college-wide Principal's signature (App\Support\Certificates\PrincipalSignature). */
    public const SOURCE_PRINCIPAL = 'principal';

    public const SIGNATURE_SOURCES = [self::SOURCE_DEPARTMENT, self::SOURCE_PRINCIPAL];

    /** Asset types each element type may reference. */
    public const ASSET_TYPES = [
        'image' => ['image', 'logo'],
        'signature' => ['signature'],
    ];

    /**
     * Validate on an A4 landscape page.
     *
     * @param  array<int, mixed>  $elements
     * @return list<array<string, mixed>>
     *
     * @throws ValidationException
     */
    public static function validate(array $elements, int $departmentId): array
    {
        return self::validateForPage($elements, 'A4', 'landscape', $departmentId);
    }

    /**
     * @param  array<int, mixed>  $elements
     * @return list<array<string, mixed>>
     *
     * @throws ValidationException with messages keyed elements.{index}.{key}
     */
    public static function validateForPage(array $elements, string $size, string $orientation, int $departmentId): array
    {
        if (! PageSize::isValid($size, $orientation)) {
            throw ValidationException::withMessages(['page_size' => 'The page size or orientation is not supported.']);
        }
        if (! array_is_list($elements)) {
            throw ValidationException::withMessages(['elements' => 'The elements must be a list.']);
        }
        if (count($elements) > self::MAX_ELEMENTS) {
            throw ValidationException::withMessages(['elements' => 'A template can have at most '.self::MAX_ELEMENTS.' elements.']);
        }

        [$pageW, $pageH] = PageSize::dimensions($size, $orientation);
        $assets = self::assetTypes($elements, $departmentId);
        $errors = [];
        $out = [];
        $seenIds = [];

        foreach ($elements as $i => $el) {
            $err = function (string $key, string $message) use (&$errors, $i) {
                $errors["elements.$i.$key"] ??= 'Element '.($i + 1).': '.$message;
            };

            if (! is_array($el)) {
                $err('type', 'must be an object with a type.');

                continue;
            }

            $id = $el['id'] ?? null;
            if (! is_string($id) || preg_match('/^[A-Za-z0-9_-]{1,64}$/', $id) !== 1) {
                $err('id', 'the id must be 1–64 letters, digits, dashes or underscores.');
            } elseif (isset($seenIds[$id])) {
                $err('id', 'the id is used by another element.');
            } else {
                $seenIds[$id] = true;
            }

            $type = $el['type'] ?? null;
            if (! is_string($type) || ! in_array($type, self::TYPES, true)) {
                $err('type', 'the type must be one of '.implode(', ', self::TYPES).'.');

                continue;
            }

            $box = [];
            foreach (['x', 'y', 'w', 'h'] as $k) {
                $v = $el[$k] ?? null;
                if (! self::isNumber($v)) {
                    $err($k, "$k must be a number of millimetres.");

                    continue;
                }
                $box[$k] = round((float) $v, 1);
            }
            if (count($box) === 4) {
                if ($box['x'] < 0) {
                    $err('x', 'x must not be negative.');
                }
                if ($box['y'] < 0) {
                    $err('y', 'y must not be negative.');
                }
                if ($box['w'] <= 0) {
                    $err('w', 'w (width) must be greater than 0.');
                }
                if ($box['h'] <= 0) {
                    $err('h', 'h (height) must be greater than 0.');
                }
                if ($pageW + self::EDGE_TOLERANCE < $box['x'] + $box['w']) {
                    $err('x', 'x + w ('.($box['x'] + $box['w']).' mm) runs past the page width ('.$pageW.' mm).');
                }
                if ($pageH + self::EDGE_TOLERANCE < $box['y'] + $box['h']) {
                    $err('y', 'y + h ('.($box['y'] + $box['h']).' mm) runs past the page height ('.$pageH.' mm).');
                }
            }

            $rotation = $el['rotation'] ?? 0;
            if (! self::isNumber($rotation) || ! in_array((int) $rotation, self::ROTATIONS, true) || (float) $rotation !== (float) (int) $rotation) {
                $err('rotation', 'rotation must be 0 or 90.');
                $rotation = 0;
            }

            $style = self::style($el['style'] ?? [], $err);

            $normal = ['id' => $id, 'type' => $type] + $box + ['rotation' => (int) $rotation, 'style' => $style];

            switch ($type) {
                case 'text':
                case 'sentence':
                    $text = $el['text'] ?? null;
                    if (! is_string($text)) {
                        $err('text', 'text is required.');
                    } elseif (mb_strlen($text) > self::MAX_TEXT_LENGTH) {
                        $err('text', 'text may be at most '.self::MAX_TEXT_LENGTH.' characters.');
                    }
                    $normal['text'] = is_string($text) ? $text : '';
                    break;

                case 'field':
                    $field = $el['field'] ?? null;
                    if (! is_string($field) || ! in_array($field, self::FIELDS, true)) {
                        $err('field', 'the field must be one of '.implode(', ', self::FIELDS).'.');
                    }
                    $normal['field'] = $field;
                    break;

                case 'image':
                case 'signature':
                    if ($type === 'signature') {
                        $source = $el['source'] ?? self::SOURCE_DEPARTMENT;
                        if (! is_string($source) || ! in_array($source, self::SIGNATURE_SOURCES, true)) {
                            $err('source', 'the signature source must be department (this department\'s HoD) or principal (the college Principal).');
                            $source = self::SOURCE_DEPARTMENT;
                        }
                        $normal['source'] = $source;
                        if ($source === self::SOURCE_PRINCIPAL) {
                            // Image, name and title come from the college-wide setting at render time.
                            break;
                        }
                    }

                    $assetId = $el['asset_id'] ?? null;
                    if ($assetId === null || $assetId === '') {
                        if ($type === 'image') {
                            $err('asset_id', 'an image needs an asset.');
                        }
                    } elseif (! self::isId($assetId)) {
                        $err('asset_id', 'the asset id is not valid.');
                    } elseif (! in_array($assets[(int) $assetId] ?? null, self::ASSET_TYPES[$type], true)) {
                        $err('asset_id', 'the asset was not found in this department or is not a '.implode(' or ', self::ASSET_TYPES[$type]).' asset.');
                    } else {
                        $normal['asset_id'] = (int) $assetId;
                    }

                    if ($type === 'signature') {
                        foreach (['name', 'title'] as $k) {
                            $v = $el[$k] ?? '';
                            if (! is_string($v) || mb_strlen($v) > self::MAX_LABEL_LENGTH) {
                                $err($k, "$k must be text of at most ".self::MAX_LABEL_LENGTH.' characters.');
                                $v = '';
                            }
                            $normal[$k] = $v;
                        }
                    }
                    break;
            }

            $out[] = $normal;
        }

        if ($errors !== []) {
            throw ValidationException::withMessages($errors);
        }

        return $out;
    }

    /**
     * @param  callable(string, string): void  $err
     * @return array{font: string, size: float|int, color: string, bold: bool, italic: bool, align: string}
     */
    private static function style(mixed $given, callable $err): array
    {
        if (! is_array($given)) {
            $err('style', 'style must be an object.');
            $given = [];
        }
        $style = self::STYLE_DEFAULTS;

        if (array_key_exists('font', $given)) {
            in_array($given['font'], self::FONTS, true)
                ? $style['font'] = $given['font']
                : $err('style.font', 'the font must be one of '.implode(', ', self::FONTS).'.');
        }

        if (array_key_exists('size', $given)) {
            $size = $given['size'];
            if (self::isNumber($size) && (float) $size >= self::MIN_FONT_SIZE && (float) $size <= self::MAX_FONT_SIZE) {
                $rounded = round((float) $size, 1);
                $style['size'] = $rounded == (int) $rounded ? (int) $rounded : $rounded;
            } else {
                $err('style.size', 'the font size must be between '.self::MIN_FONT_SIZE.' and '.self::MAX_FONT_SIZE.' pt.');
            }
        }

        if (array_key_exists('color', $given)) {
            is_string($given['color']) && preg_match('/^#[0-9A-Fa-f]{6}$/', $given['color']) === 1
                ? $style['color'] = strtoupper($given['color'])
                : $err('style.color', 'the color must be a hex value like #1A2B3C.');
        }

        foreach (['bold', 'italic'] as $k) {
            if (array_key_exists($k, $given)) {
                $flag = filter_var($given[$k], FILTER_VALIDATE_BOOL, FILTER_NULL_ON_FAILURE);
                $flag === null || is_array($given[$k])
                    ? $err("style.$k", "$k must be true or false.")
                    : $style[$k] = $flag;
            }
        }

        if (array_key_exists('align', $given)) {
            in_array($given['align'], self::ALIGNS, true)
                ? $style['align'] = $given['align']
                : $err('style.align', 'align must be one of '.implode(', ', self::ALIGNS).'.');
        }

        return $style;
    }

    /**
     * The type of each referenced asset that belongs to the department, by id.
     *
     * @param  array<int, mixed>  $elements
     * @return array<int, string>
     */
    private static function assetTypes(array $elements, int $departmentId): array
    {
        $ids = [];
        foreach ($elements as $el) {
            if (is_array($el) && isset($el['asset_id']) && self::isId($el['asset_id'])) {
                $ids[] = (int) $el['asset_id'];
            }
        }
        if ($ids === []) {
            return [];
        }

        return TemplateAsset::query()
            ->where('department_id', $departmentId)
            ->whereIn('id', array_unique($ids))
            ->pluck('type', 'id')
            ->all();
    }

    private static function isNumber(mixed $v): bool
    {
        return (is_int($v) || is_float($v) || (is_string($v) && is_numeric($v))) && is_finite((float) $v);
    }

    private static function isId(mixed $v): bool
    {
        return (is_int($v) && $v > 0) || (is_string($v) && ctype_digit($v) && (int) $v > 0);
    }
}
