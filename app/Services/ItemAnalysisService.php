<?php

namespace App\Services;

use App\Models\Exam;
use App\Models\ExamMark;
use App\Models\StudentResponse;
use Illuminate\Support\Collection;

class ItemAnalysisService
{
    /**
     * Compute classical test theory statistics for one exam.
     *
     * @return array{
     *     exam: array{count: int, mean: float|null, median: float|null, standard_deviation: float|null, minimum: float|null, maximum: float|null},
     *     items: array<int, array<string, mixed>>,
     *     note: string|null
     * }
     */
    public function analyse(Exam $exam): array
    {
        $exam->loadMissing(['questions.options']);

        $marks = ExamMark::withoutGlobalScopes()
            ->where('exam_id', $exam->id)
            ->get();

        $totals = $marks->mapWithKeys(fn (ExamMark $mark) => [
            $mark->student_id => $mark->is_absent ? 0.0 : (float) $mark->marks_obtained,
        ]);

        $count = $totals->count();
        $scores = $totals->values()->sort()->values();

        $examStats = [
            'count' => $count,
            'mean' => $count > 0 ? round($totals->avg(), 2) : null,
            'median' => $count > 0 ? round((float) $this->median($scores->all()), 2) : null,
            'standard_deviation' => $count > 1 ? round($this->standardDeviation($totals->values()->all()), 2) : null,
            'minimum' => $count > 0 ? round((float) $scores->first(), 2) : null,
            'maximum' => $count > 0 ? round((float) $scores->last(), 2) : null,
        ];

        $responses = StudentResponse::withoutGlobalScopes()
            ->where('exam_id', $exam->id)
            ->whereIn('student_id', $totals->keys())
            ->get()
            ->groupBy('exam_question_id');

        $items = [];
        $note = null;

        if ($count < 4) {
            $note = 'Discrimination and point-biserial statistics need at least 4 marked students; results below are descriptive only.';
        }

        $ranked = $totals->sortDesc();
        $groupSize = max(1, (int) round($count * 0.27));
        $upper = $ranked->take($groupSize)->keys()->all();
        $lower = $ranked->reverse()->take($groupSize)->keys()->all();

        foreach ($exam->questions->sortBy('question_no') as $question) {
            $questionResponses = $responses->get($question->id, collect());
            $maxMarks = max((float) $question->marks, 0.01);

            $itemScores = $totals->map(function (float $total, int $studentId) use ($questionResponses, $maxMarks) {
                $response = $questionResponses->firstWhere('student_id', $studentId);

                if (! $response) {
                    return 0.0;
                }

                if ($response->marks_awarded !== null) {
                    return (float) $response->marks_awarded;
                }

                if ($response->is_correct === true) {
                    return $maxMarks;
                }

                return 0.0;
            });

            $difficulty = $itemScores->count() > 0
                ? round($itemScores->avg() / $maxMarks, 3)
                : null;

            $discrimination = null;
            $upperAverage = $itemScores->only($upper)->avg();
            $lowerAverage = $itemScores->only($lower)->avg();

            if ($count >= 4 && $upperAverage !== null && $lowerAverage !== null) {
                $discrimination = round(($upperAverage - $lowerAverage) / $maxMarks, 3);
            }

            $pointBiserial = $count >= 4
                ? $this->pointBiserial($itemScores, $totals)
                : null;

            $distractors = [];
            $answered = 0;

            if ($question->isObjective()) {
                $optionCounts = $questionResponses
                    ->groupBy('selected_option_id')
                    ->map->count();

                foreach ($question->options as $option) {
                    $chosen = (int) ($optionCounts[$option->id] ?? 0);
                    $answered += $chosen;

                    $distractors[] = [
                        'label' => $option->label,
                        'text' => $option->option_text,
                        'is_correct' => (bool) $option->is_correct,
                        'chosen' => $chosen,
                        'percentage' => $count > 0 ? round($chosen / $count * 100, 1) : null,
                    ];
                }
            }

            $items[] = [
                'question' => $question,
                'responses' => $questionResponses->count(),
                'unanswered' => max($count - $questionResponses->count(), 0),
                'difficulty' => $difficulty,
                'discrimination' => $discrimination,
                'point_biserial' => $pointBiserial,
                'mean_score' => $itemScores->count() > 0 ? round($itemScores->avg(), 2) : null,
                'distractors' => $distractors,
                'flags' => $this->flags($difficulty, $discrimination, $pointBiserial),
            ];
        }

        return ['exam' => $examStats, 'items' => $items, 'note' => $note];
    }

    /**
     * @param  array<int, float>  $values
     */
    protected function standardDeviation(array $values): float
    {
        $count = count($values);

        if ($count < 2) {
            return 0.0;
        }

        $mean = array_sum($values) / $count;
        $sumSquares = array_sum(array_map(fn (float $value) => ($value - $mean) ** 2, $values));

        return sqrt($sumSquares / $count);
    }

    /**
     * @param  array<int, float>  $sorted
     */
    protected function median(array $sorted): float
    {
        $count = count($sorted);

        if ($count === 0) {
            return 0.0;
        }

        $middle = intdiv($count, 2);

        return $count % 2 === 0
            ? ((float) $sorted[$middle - 1] + (float) $sorted[$middle]) / 2
            : (float) $sorted[$middle];
    }

    /**
     * Pearson correlation between item scores and total scores.
     *
     * @param  Collection<int, float>  $items
     * @param  Collection<int, float>  $totals
     */
    protected function pointBiserial(Collection $items, Collection $totals): ?float
    {
        $n = $items->count();

        if ($n < 2) {
            return null;
        }

        $itemMean = $items->avg();
        $totalMean = $totals->avg();
        $covariance = 0.0;
        $itemVariance = 0.0;
        $totalVariance = 0.0;

        foreach ($items as $studentId => $itemScore) {
            $total = (float) $totals[$studentId];
            $covariance += ($itemScore - $itemMean) * ($total - $totalMean);
            $itemVariance += ($itemScore - $itemMean) ** 2;
            $totalVariance += ($total - $totalMean) ** 2;
        }

        if ($itemVariance <= 0 || $totalVariance <= 0) {
            return null;
        }

        return round($covariance / sqrt($itemVariance * $totalVariance), 3);
    }

    /**
     * @return array<int, string>
     */
    protected function flags(?float $difficulty, ?float $discrimination, ?float $pointBiserial): array
    {
        $flags = [];

        if ($difficulty !== null && $difficulty < 0.3) {
            $flags[] = 'Very difficult';
        } elseif ($difficulty !== null && $difficulty > 0.85) {
            $flags[] = 'Very easy';
        }

        if ($discrimination !== null && $discrimination < 0.2) {
            $flags[] = 'Low discrimination — review wording or scoring';
        }

        if ($pointBiserial !== null && $pointBiserial < 0.15) {
            $flags[] = 'Weak correlation with total score';
        }

        return $flags;
    }
}
