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
    | The sample student used for template previews (dates are always today's).
    */
    'sample' => [
        'student_name' => 'Asha Verma (आशा वर्मा)',
        'roll_number' => 'SAMPLE-001',
        'student_department' => 'Sample Department',
        'course_title' => 'Sample Certificate Course',
        'course_department' => 'Sample Department',
        'score_marks' => '18/20',
        'score_percent' => '90%',
        'grade' => 'A',
        'certificate_number' => 'DEPT-2026-000000',
        'course_duration' => '1 h 30 min',
    ],

];
