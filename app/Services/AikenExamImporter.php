<?php

namespace App\Services;

use App\Models\Exam;
use App\Models\ExamQuestion;
use App\Models\QuestionOption;
use Illuminate\Support\Facades\DB;

class AikenExamImporter
{
    /**
     * Maximum number of questions accepted in a single import.
     */
    public const MAX_QUESTIONS = 500;

    /**
     * Parse Aiken-format multiple-choice questions.
     *
     * @return array{
     *     questions: array<int, array{
     *         number: int,
     *         line: int,
     *         question_text: string,
     *         options: array<string, string>,
     *         answer: string
     *     }>,
     *     errors: array<int, array{question: int|null, line: int|null, message: string}>
     * }
     */
    public function parse(string $text): array
    {
        $text = preg_replace('/^\xEF\xBB\xBF/', '', $text) ?? $text;
        $text = str_replace(["\r\n", "\r"], "\n", $text);

        $lines = explode("\n", $text);
        $blocks = [];
        $current = [];

        foreach ($lines as $index => $line) {
            if (trim($line) === '') {
                if ($current !== []) {
                    $blocks[] = $current;
                    $current = [];
                }

                continue;
            }

            $current[] = ['line' => $index + 1, 'text' => $line];
        }

        if ($current !== []) {
            $blocks[] = $current;
        }

        if ($blocks === []) {
            return [
                'questions' => [],
                'errors' => [[
                    'question' => null,
                    'line' => 1,
                    'message' => 'No questions were found in the supplied text.',
                ]],
            ];
        }

        if (count($blocks) > self::MAX_QUESTIONS) {
            return [
                'questions' => [],
                'errors' => [[
                    'question' => null,
                    'line' => null,
                    'message' => 'A single import may contain at most '.self::MAX_QUESTIONS.' questions.',
                ]],
            ];
        }

        $questions = [];
        $errors = [];

        foreach ($blocks as $blockIndex => $block) {
            $questionNumber = $blockIndex + 1;
            $blockStartLine = $block[0]['line'];
            $stemLines = [];
            $options = [];
            $optionLines = [];
            $answer = null;
            $answerLine = null;
            $answerProvided = false;
            $seenOption = false;
            $blockFailed = false;

            foreach ($block as $entry) {
                $lineNo = $entry['line'];
                $raw = trim($entry['text']);

                if (preg_match('/^ANSWER\s*:/i', $raw) === 1) {
                    $answerProvided = true;

                    if (preg_match('/^ANSWER\s*:\s*([A-Za-z])\s*$/i', $raw, $matches) !== 1) {
                        $errors[] = [
                            'question' => $questionNumber,
                            'line' => $lineNo,
                            'message' => 'The ANSWER key must be a single option letter (for example, ANSWER: B).',
                        ];
                        $blockFailed = true;

                        continue;
                    }

                    if ($answer !== null) {
                        $errors[] = [
                            'question' => $questionNumber,
                            'line' => $lineNo,
                            'message' => 'Only one ANSWER line is allowed per question.',
                        ];
                        $blockFailed = true;

                        continue;
                    }

                    $answer = strtoupper($matches[1]);
                    $answerLine = $lineNo;
                    $seenOption = true;

                    continue;
                }

                if (preg_match('/^([A-Za-z])[.)]\s*(.*)$/', $raw, $matches) === 1) {
                    $label = strtoupper($matches[1]);
                    $optionText = trim($matches[2]);

                    if (isset($options[$label])) {
                        $errors[] = [
                            'question' => $questionNumber,
                            'line' => $lineNo,
                            'message' => "Option {$label} appears more than once.",
                        ];
                        $blockFailed = true;

                        continue;
                    }

                    if ($optionText === '') {
                        $errors[] = [
                            'question' => $questionNumber,
                            'line' => $lineNo,
                            'message' => "Option {$label} is empty.",
                        ];
                        $blockFailed = true;
                    } elseif (mb_strlen($optionText) > 500) {
                        $errors[] = [
                            'question' => $questionNumber,
                            'line' => $lineNo,
                            'message' => "Option {$label} may not be longer than 500 characters.",
                        ];
                        $blockFailed = true;
                    }

                    $options[$label] = $optionText;
                    $optionLines[$label] = $lineNo;
                    $seenOption = true;

                    continue;
                }

                if ($seenOption) {
                    $errors[] = [
                        'question' => $questionNumber,
                        'line' => $lineNo,
                        'message' => 'Unrecognized line after answer options. Expected an option (for example, "A) ...") or "ANSWER: B".',
                    ];
                    $blockFailed = true;

                    continue;
                }

                $stemLines[] = $raw;
            }

            $questionText = trim(implode("\n", $stemLines));

            if ($questionText === '') {
                $errors[] = [
                    'question' => $questionNumber,
                    'line' => $blockStartLine,
                    'message' => 'Question text is missing.',
                ];
                $blockFailed = true;
            } elseif (mb_strlen($questionText) > 3000) {
                $errors[] = [
                    'question' => $questionNumber,
                    'line' => $blockStartLine,
                    'message' => 'Question text may not be longer than 3000 characters.',
                ];
                $blockFailed = true;
            }

            if (count($options) < 2) {
                $errors[] = [
                    'question' => $questionNumber,
                    'line' => $blockStartLine,
                    'message' => 'At least two answer options are required.',
                ];
                $blockFailed = true;
            }

            if (! $answerProvided) {
                $errors[] = [
                    'question' => $questionNumber,
                    'line' => $block[count($block) - 1]['line'],
                    'message' => 'Missing ANSWER: line.',
                ];
                $blockFailed = true;
            } elseif ($answer !== null && ! isset($options[$answer])) {
                $errors[] = [
                    'question' => $questionNumber,
                    'line' => $answerLine,
                    'message' => "ANSWER letter {$answer} does not match any of the supplied options.",
                ];
                $blockFailed = true;
            }

            if (! $blockFailed) {
                $questions[] = [
                    'number' => $questionNumber,
                    'line' => $blockStartLine,
                    'question_text' => $questionText,
                    'options' => $options,
                    'answer' => (string) $answer,
                ];
            }
        }

        return [
            'questions' => $questions,
            'errors' => $errors,
        ];
    }

    /**
     * Validate and import Aiken questions into an exam item bank.
     *
     * Nothing is written when validation errors are present.
     *
     * @return array{imported: int, errors: array<int, array{question: int|null, line: int|null, message: string}>}
     */
    public function import(Exam $exam, string $text, float $marks = 1.0): array
    {
        $parsed = $this->parse($text);

        if ($parsed['errors'] !== []) {
            return ['imported' => 0, 'errors' => $parsed['errors']];
        }

        if ($parsed['questions'] === []) {
            return ['imported' => 0, 'errors' => [[
                'question' => null,
                'line' => null,
                'message' => 'No valid questions were found to import.',
            ]]];
        }

        DB::transaction(function () use ($exam, $parsed, $marks): void {
            $number = (int) ExamQuestion::withoutGlobalScopes()
                ->where('exam_id', $exam->id)
                ->max('question_no');

            foreach ($parsed['questions'] as $imported) {
                $number++;

                $question = ExamQuestion::withoutGlobalScopes()->create([
                    'exam_id' => $exam->id,
                    'school_id' => $exam->school_id,
                    'question_no' => $number,
                    'question_type' => 'mcq',
                    'question_text' => $imported['question_text'],
                    'marks' => $marks,
                    'correct_answer' => null,
                ]);

                foreach ($imported['options'] as $label => $optionText) {
                    QuestionOption::query()->create([
                        'exam_question_id' => $question->id,
                        'label' => $label,
                        'option_text' => $optionText,
                        'is_correct' => $label === $imported['answer'],
                    ]);
                }
            }
        });

        return ['imported' => count($parsed['questions']), 'errors' => []];
    }
}
