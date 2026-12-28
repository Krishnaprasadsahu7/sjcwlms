<?php

namespace App\Services\Quiz;

use PhpOffice\PhpSpreadsheet\Cell\DataType;
use PhpOffice\PhpSpreadsheet\Spreadsheet;
use PhpOffice\PhpSpreadsheet\Worksheet\Worksheet;

/** The .xlsx teachers fill in for QuestionImporter. */
class QuestionTemplate
{
    public const COLUMNS = ['type', 'question', 'option_a', 'option_b', 'option_c', 'option_d', 'option_e', 'option_f', 'correct', 'marks', 'explanation'];

    private const EXAMPLES = [
        ['MCQ', 'What is the capital of France?', 'London', 'Paris', 'Rome', 'Berlin', '', '', 'B', '1', 'Paris has been the capital for centuries.'],
        ['MCQ', 'Which of these are prime numbers?', '2', '4', '5', '6', '', '', 'A,C', '2', ''],
        ['TRUE_FALSE', 'Water boils at 100 degrees Celsius at sea level.', '', '', '', '', '', '', 'TRUE', '1', ''],
        ['FILL_BLANK', '___ is the capital of ___.', '', '', '', '', '', '', 'Paris|paris;France', '2', ''],
    ];

    private const INSTRUCTIONS = [
        ['Column', 'What to write'],
        ['type', 'MCQ (multiple choice), TRUE_FALSE or FILL_BLANK.'],
        ['question', 'The question, up to 2000 characters. For FILL_BLANK, type ___ (three underscores) where each blank goes.'],
        ['option_a to option_f', 'MCQ only: 2 to 6 answer choices, filled in order starting at option_a with no gaps. Up to 500 characters each.'],
        ['correct', 'MCQ: the letter of the right option, such as B. Several letters (A,C) let students tick more than one. TRUE_FALSE: TRUE or FALSE. FILL_BLANK: the accepted answers; separate blanks with ; and different spellings of one blank with |, such as Paris|paris;France.'],
        ['marks', 'A whole number from 1 to 100. Leave empty for 1.'],
        ['explanation', 'Optional. Shown to students with the correct answer.'],
        ['', ''],
        ['Tips', 'Delete the example rows before you upload, keep the first row as it is, and add at most 500 questions per file. If any row has a problem, nothing is added and you are told which rows to fix.'],
    ];

    public function build(): Spreadsheet
    {
        $book = new Spreadsheet;
        $questions = $book->getActiveSheet()->setTitle('Questions');
        $this->fill($questions, [self::COLUMNS, ...self::EXAMPLES]);
        // Text format, so Excel keeps what is typed (TRUE, 007, 1/2) instead of converting it.
        $questions->getStyle('A1:K'.(QuestionImporter::MAX_ROWS + 1))->getNumberFormat()->setFormatCode('@');
        foreach (range('A', 'K') as $column) {
            $questions->getColumnDimension($column)->setWidth($column === 'B' || $column === 'K' ? 50 : 16);
        }
        $questions->getStyle('A1:K1')->getFont()->setBold(true);
        $questions->freezePane('A2');

        $help = $book->createSheet()->setTitle('Instructions');
        $this->fill($help, self::INSTRUCTIONS);
        $help->getColumnDimension('A')->setWidth(22);
        $help->getColumnDimension('B')->setWidth(100);
        $help->getStyle('A1:B1')->getFont()->setBold(true);
        $help->getStyle('B1:B'.count(self::INSTRUCTIONS))->getAlignment()->setWrapText(true);

        $book->setActiveSheetIndex(0);

        return $book;
    }

    private function fill(Worksheet $sheet, array $rows): void
    {
        foreach ($rows as $r => $row) {
            foreach ($row as $c => $value) {
                if ($value !== '') {
                    $sheet->setCellValueExplicit([$c + 1, $r + 1], $value, DataType::TYPE_STRING);
                }
            }
        }
    }
}
