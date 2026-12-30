<?php

namespace App\Support\Scoring;

use App\Enums\MonthWinnerKind;
use App\Models\MonthlyCustomerScore;
use App\Models\MonthlyScore;
use App\Models\MonthWinner;
use Illuminate\Database\Eloquent\Collection;

/**
 * Who may be the employee or the customer of a closed month, and whom the
 * system puts forward: the highest of those without a deduction, or all of them
 * when several are equal.
 *
 * @phpstan-type Candidate array{subject_id: int, name: string, total: ?float, has_deduction: bool}
 * @phpstan-type Nominations array{nominees: list<array{subject_id: int, name: string, total: float, tied: bool}>, excluded: list<Candidate>, candidates: list<Candidate>}
 */
final readonly class MonthNominees
{
    /**
     * @param  Collection<int, MonthWinner>  $winners  Of one month.
     * @return array<int, Nominations> By the winner's id.
     */
    public function of(Collection $winners): array
    {
        $month = $winners->first()?->month;
        $scores = MonthlyScore::query()->where('month', $month)->with('user')->get()->groupBy('comparison_group_id');
        $customers = MonthlyCustomerScore::query()->where('month', $month)->with('customer')->get();
        $nominations = [];

        foreach ($winners as $winner) {
            $nominations[$winner->id] = $this->nominate($winner->kind === MonthWinnerKind::Customer
                ? array_values($customers->map(fn (MonthlyCustomerScore $score): array => [
                    'subject_id' => $score->customer_id,
                    'name' => $score->customer->name,
                    'total' => (float) $score->total,
                    'has_deduction' => false,
                ])->all())
                : array_values($scores->get((int) $winner->comparison_group_id, new Collection)->map(fn (MonthlyScore $score): array => [
                    'subject_id' => $score->user_id,
                    'name' => $score->user->name,
                    'total' => $score->total === null ? null : (float) $score->total,
                    'has_deduction' => $score->has_deduction,
                ])->all()));
        }

        return $nominations;
    }

    /**
     * @param  list<Candidate>  $candidates
     * @return Nominations
     */
    private function nominate(array $candidates): array
    {
        usort($candidates, fn (array $a, array $b): int => [$b['total'] ?? -1, $a['name'], $a['subject_id']] <=> [$a['total'] ?? -1, $b['name'], $b['subject_id']]);
        $eligible = array_filter($candidates, fn (array $candidate): bool => ! $candidate['has_deduction'] && $candidate['total'] !== null);
        $highest = $eligible === [] ? null : max(array_column($eligible, 'total'));
        $first = array_filter($eligible, fn (array $candidate): bool => $candidate['total'] === $highest);

        return [
            'nominees' => array_values(array_map(fn (array $candidate): array => [
                'subject_id' => $candidate['subject_id'],
                'name' => $candidate['name'],
                'total' => (float) $candidate['total'],
                'tied' => count($first) > 1,
            ], $first)),
            'excluded' => array_values(array_filter($candidates, fn (array $candidate): bool => $candidate['has_deduction'])),
            'candidates' => $candidates,
        ];
    }
}
