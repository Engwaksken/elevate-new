<?php

namespace App\Services\Procurement;

use App\Models\ProcurementEvaluation;
use Illuminate\Support\Collection;

/**
 * Scores an evaluation from the submitted score sheets only.
 *
 * Each evaluator scores every quotation 0-100 on every criterion. A quotation's
 * criterion score is the average across evaluators; its total is the sum of
 * criterion averages weighted by each criterion's share (weights add up to 100).
 */
class EvaluationResults
{
    /** Criteria every new evaluation form starts with; the officer can change them. */
    public const DEFAULT_CRITERIA = [
        ['name' => 'Technical compliance with specifications', 'description' => 'Does the offer meet every item and specification requested?', 'weight' => 40],
        ['name' => 'Price', 'description' => 'Value for money compared with the other quotations and the estimate.', 'weight' => 30],
        ['name' => 'Delivery time and terms', 'description' => 'Delivery period, warranty and payment terms.', 'weight' => 15],
        ['name' => 'Supplier experience and past performance', 'description' => 'Similar work done, references and our past experience with them.', 'weight' => 15],
    ];

    /**
     * @return array{rows: Collection, submitted: int, invited: int, by_evaluator: Collection}
     *   rows: one per quotation, ranked: quotation, criteria (id => average), total, rank, recommendations
     */
    public function for(ProcurementEvaluation $evaluation): array
    {
        $evaluation->loadMissing(['criteria', 'evaluators.user:id,name', 'evaluators.scores', 'purchaseRequest.quotations.supplier']);

        $criteria = $evaluation->criteria;
        $submitted = $evaluation->evaluators->filter->hasSubmitted();
        $quotations = $evaluation->purchaseRequest->quotations;

        $rows = $quotations->map(function ($quotation) use ($criteria, $submitted) {
            $averages = [];
            $total = 0.0;
            foreach ($criteria as $criterion) {
                $scores = $submitted->flatMap->scores
                    ->where('quotation_id', $quotation->id)
                    ->where('procurement_evaluation_criterion_id', $criterion->id)
                    ->pluck('score')->map(fn ($s) => (float) $s);
                $average = $scores->isEmpty() ? null : round($scores->avg(), 2);
                $averages[$criterion->id] = $average;
                $total += ($average ?? 0) * (float) $criterion->weight / 100;
            }

            return [
                'quotation' => $quotation,
                'criteria' => $averages,
                'total' => $submitted->isEmpty() ? null : round($total, 2),
                'recommendations' => $submitted->where('recommended_quotation_id', $quotation->id)->count(),
            ];
        })->sortByDesc(fn ($row) => $row['total'] ?? -1)->values();

        $rank = 0;
        $rows = $rows->map(function ($row) use (&$rank) {
            $row['rank'] = $row['total'] === null ? null : ++$rank;

            return $row;
        });

        $byEvaluator = $submitted->map(fn ($evaluator) => [
            'evaluator' => $evaluator,
            'totals' => $quotations->mapWithKeys(fn ($quotation) => [$quotation->id => $this->evaluatorTotal($evaluator, $quotation->id, $criteria)]),
        ])->values();

        return [
            'rows' => $rows,
            'submitted' => $submitted->count(),
            'invited' => $evaluation->evaluators->count(),
            'by_evaluator' => $byEvaluator,
        ];
    }

    public function evaluatorTotal($evaluator, int $quotationId, Collection $criteria): float
    {
        $scores = $evaluator->scores->where('quotation_id', $quotationId)->keyBy('procurement_evaluation_criterion_id');

        return round($criteria->sum(fn ($c) => (float) ($scores[$c->id]->score ?? 0) * (float) $c->weight / 100), 2);
    }
}
