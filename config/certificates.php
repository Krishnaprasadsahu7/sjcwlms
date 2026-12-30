<?php

return [

    /*
    | Compress PDF streams. Tests turn this off so the raw PDF can be inspected.
    */
    'compress' => (bool) env('CERTIFICATES_COMPRESS', true),

    /*
    | The timezone certificate dates (issue and completion) are printed in.
    | Times are stored in UTC.
    */
    'timezone' => env('CERTIFICATE_TIMEZONE', 'Asia/Kolkata'),

    /*
    | The mPDF font used for each element style font. dejavusans, dejavuserif and
    | freesans ship with mPDF (freesans with OpenType layout for Devanagari shaping);
    | greatvibes is registered from resources/fonts (see 'font_files'). The newer Noto
    | Sans Devanagari uses GSUB lookups mPDF cannot parse, so it is not used here.
    */
    'fonts' => [
        'sans' => 'dejavusans',
        'serif' => 'dejavuserif',
        'script' => 'greatvibes',
        'devanagari' => 'freesans',
    ],

    /*
    | Extra mPDF fontdata entries, loaded from resources/fonts.
    */
    'font_files' => [
        'greatvibes' => [
            'R' => 'GreatVibes-Regular.ttf',
        ],
    ],

    /*
    | Folders mPDF reads font files from. null (the default) means mPDF's own ttfonts folder plus
    | resources/fonts. Tests point it at a folder holding only 'slim_font_files'.
    */
    'font_dirs' => null,

    /*
    | The files of vendor/mpdf/mpdf/ttfonts a slim release zip (lms:package --slim-fonts) keeps.
    | Written out in full: the fonts in 'fonts' (all four styles each) plus whatever mPDF itself loads.
    */
    'slim_font_files' => [
        'DejaVuSans.ttf',
        'DejaVuSans-Bold.ttf',
        'DejaVuSans-Oblique.ttf',
        'DejaVuSans-BoldOblique.ttf',
        'DejaVuSerif.ttf',
        'DejaVuSerif-Bold.ttf',
        'DejaVuSerif-Italic.ttf',
        'DejaVuSerif-BoldItalic.ttf',
        'FreeSans.ttf',
        'FreeSansBold.ttf',
        'FreeSansOblique.ttf',
        'FreeSansBoldOblique.ttf',
    ],

    /*
    | The sample student used for template previews (dates are always today's).
    */
    'sample' => [
        'student_name' => 'Asha Verma (आशा वर्मा)',
        'roll_number' => 'SAMPLE-001',
        'student_department' => 'Sample Department',
        'course_title' => 'Sample Certificate Course',
        'course_department' => 'Sample Department',
        'score_marks' => '90 out of 100',
        'score_percent' => '90%',
        'grade' => 'A',
        'certificate_number' => 'DEPT-2026-000000',
        'course_duration' => '1 h 30 min',
    ],

];
