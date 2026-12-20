<?php

namespace App\Http\Controllers;

use App\Data\Buzerlistok\DayResultData;
use App\Data\Buzerlistok\WeekData;
use App\Data\Finance\ExpenseCategoryBreakdownData;
use App\Data\Finance\MonthlyBalanceData;
use App\Data\Finance\PeriodAveragesData;
use App\Data\Health\WeightData;
use App\Models\Buzerlistok\Week;
use App\Models\Finance\ExpenseCategory;
use App\Models\Health\Weight;
use App\Models\User;
use Illuminate\Container\Attributes\CurrentUser;
use Illuminate\Support\Collection;
use Inertia\Inertia;
use Inertia\Response;

class DashboardController extends Controller
{
    /** How many of the latest Buzerlistok weeks the success-rate chart shows. */
    private const int BUZERLISTOK_CHART_WEEKS = 10;

    /** How many of the latest weight entries the weight chart shows. */
    private const int WEIGHT_CHART_ENTRIES = 5;

    public function __invoke(#[CurrentUser] User $user): Response
    {
        $ownerFilter = $user->financeOwnerFilter();

        $balances = MonthlyBalanceData::forOwnerFilter($ownerFilter)
            ->reject(fn (MonthlyBalanceData $balance): bool => $balance->is_draft);

        $amounts = $balances->reverse()->map(fn (MonthlyBalanceData $balance): int => $balance->amount)->values();

        $periodAverages = [
            'last6' => $this->roundedAverage($amounts->take(6)),
            'last12' => $this->roundedAverage($amounts->take(12)),
            'last18' => $this->roundedAverage($amounts->take(18)),
            'overall' => $this->roundedAverage($amounts),
        ];

        $expenseCategories = ExpenseCategory::query()
            ->whereHas('expenses', fn ($query) => $query->ownedBy($ownerFilter))
            ->with(['expenses' => fn ($query) => $query->ownedBy($ownerFilter)->orderByDesc('amount')->orderBy('name')])
            ->orderBy('position')
            ->orderBy('name')
            ->get();

        $buzerlistokWeeks = Week::with(['goals.marks', 'weeklyGoals'])
            ->orderByDesc('starts_on')
            ->limit(self::BUZERLISTOK_CHART_WEEKS)
            ->get()
            ->reverse()
            ->map(fn (Week $week): WeekData => WeekData::fromWeek($week))
            ->values();

        $latestWeights = Weight::orderByDesc('date')
            ->limit(self::WEIGHT_CHART_ENTRIES)
            ->get()
            ->reverse()
            ->map(fn (Weight $weight): WeightData => WeightData::fromWeight($weight))
            ->values();

        return Inertia::render('Dashboard', [
            'periodAverages' => PeriodAveragesData::from($periodAverages),
            'expenseCategories' => $expenseCategories
                ->map(fn (ExpenseCategory $category): ExpenseCategoryBreakdownData => ExpenseCategoryBreakdownData::fromCategory($category))
                ->values(),
            'buzerlistokWeeks' => $buzerlistokWeeks,
            'buzerlistokDayResults' => DayResultData::forAllWeeks(),
            'latestWeights' => $latestWeights,
        ]);
    }

    /**
     * Rounded mean of the amounts; null when there are none.
     *
     * @param  Collection<int, int>  $amounts
     */
    private function roundedAverage(Collection $amounts): ?int
    {
        $average = $amounts->avg();

        return $average === null ? null : (int) round($average);
    }
}
