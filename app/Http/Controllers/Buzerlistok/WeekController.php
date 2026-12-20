<?php

namespace App\Http\Controllers\Buzerlistok;

use App\Data\Buzerlistok\DayResultData;
use App\Data\Buzerlistok\StoreWeekData;
use App\Data\Buzerlistok\UpdateWeekData;
use App\Data\Buzerlistok\WeekData;
use App\Http\Controllers\Controller;
use App\Http\Requests\Buzerlistok\Week\StoreWeekRequest;
use App\Http\Requests\Buzerlistok\Week\UpdateWeekRequest;
use App\Models\Buzerlistok\Mark;
use App\Models\Buzerlistok\Week;
use Illuminate\Http\RedirectResponse;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;
use Inertia\Inertia;
use Inertia\Response;
use Throwable;

class WeekController extends Controller
{
    public function index(): Response
    {
        $weeks = Week::with(['goals.marks', 'weeklyGoals'])
            ->orderBy('starts_on', 'desc')
            ->limit(12)
            ->get();

        return Inertia::render('buzerlistok/Index', [
            'weeks' => $weeks->map(
                fn (Week $week): WeekData => WeekData::fromWeek($week),
            ),
            'takenWeekStarts' => $this->takenWeekStarts(),
            'dayResults' => DayResultData::forAllWeeks(),
        ]);
    }

    public function store(StoreWeekRequest $request): RedirectResponse
    {
        try {
            DB::transaction(function () use ($request): void {
                $data = StoreWeekData::from($request->validated());

                $week = Week::create([
                    'starts_on' => $data->starts_on,
                ]);

                foreach ($data->goals as $position => $name) {
                    $week->goals()->create([
                        'name' => $name,
                        'position' => $position,
                    ]);
                }

                foreach ($data->weekly_goals as $position => $weeklyGoal) {
                    $week->weeklyGoals()->create([
                        'name' => $weeklyGoal['name'],
                        'target' => $weeklyGoal['target'],
                        'position' => $position,
                    ]);
                }
            });
        } catch (Throwable $error) {
            Log::error('Failed to create buzerlistok week', [
                'exception_message' => $error->getMessage(),
                'exception_file' => $error->getFile(),
                'exception_line' => $error->getLine(),
            ]);

            return back()->with('error', 'Failed to create buzerlistok.');
        }

        return back()->with('success', 'Buzerlistok created.');
    }

    public function edit(Week $week): Response
    {
        $week->load(['goals.marks', 'weeklyGoals']);

        return Inertia::render('buzerlistok/Edit', [
            'week' => WeekData::fromWeek($week),
            'takenWeekStarts' => $this->takenWeekStarts(except: $week),
        ]);
    }

    /**
     * Moving the week to another Monday shifts its marks along by the same
     * number of days, so they stay on the same weekday.
     */
    public function update(UpdateWeekRequest $request, Week $week): RedirectResponse
    {
        try {
            DB::transaction(function () use ($request, $week): void {
                $data = UpdateWeekData::from($request->validated());

                $shiftDays = (int) $week->starts_on->diffInDays(Carbon::parse($data->starts_on));

                $week->update([
                    'starts_on' => $data->starts_on,
                ]);

                $keptGoalIds = collect($data->goals)
                    ->pluck('id')
                    ->filter()
                    ->all();

                $week->goals()->whereNotIn('id', $keptGoalIds)->delete();

                foreach ($data->goals as $position => $goal) {
                    $attributes = [
                        'name' => $goal['name'],
                        'position' => $position,
                    ];

                    if (isset($goal['id'])) {
                        $week->goals()->whereKey($goal['id'])->update($attributes);
                    } else {
                        $week->goals()->create($attributes);
                    }
                }

                $keptWeeklyGoalIds = collect($data->weekly_goals)
                    ->pluck('id')
                    ->filter()
                    ->all();

                $week->weeklyGoals()->whereNotIn('id', $keptWeeklyGoalIds)->delete();

                foreach ($data->weekly_goals as $position => $weeklyGoal) {
                    $attributes = [
                        'name' => $weeklyGoal['name'],
                        'target' => $weeklyGoal['target'],
                        'position' => $position,
                    ];

                    if (isset($weeklyGoal['id'])) {
                        $week->weeklyGoals()->whereKey($weeklyGoal['id'])->update($attributes);
                    } else {
                        $week->weeklyGoals()->create($attributes);
                    }
                }

                if ($shiftDays !== 0) {
                    Mark::whereIn('goal_id', $keptGoalIds)
                        ->get()
                        ->each(fn (Mark $mark) => $mark->update([
                            'marked_on' => $mark->marked_on->copy()->addDays($shiftDays),
                        ]));
                }
            });
        } catch (Throwable $error) {
            Log::error('Failed to update buzerlistok week', [
                'exception_message' => $error->getMessage(),
                'exception_file' => $error->getFile(),
                'exception_line' => $error->getLine(),
                'week_id' => $week->id,
            ]);

            return back()->with('error', 'Failed to update buzerlistok.');
        }

        return to_route('buzerlistok.index')->with('success', 'Buzerlistok updated.');
    }

    /**
     * Copy the latest week's goals into the following week, without any marks
     * or completions.
     */
    public function duplicate(Week $week): RedirectResponse
    {
        if (Week::whereDate('starts_on', '>', $week->starts_on)->exists()) {
            return back()->with('error', 'Only the latest buzerlistok can be duplicated.');
        }

        $startsOn = $week->starts_on->copy()->addWeek();

        try {
            DB::transaction(function () use ($week, $startsOn): void {
                $duplicate = Week::create([
                    'starts_on' => $startsOn->toDateString(),
                ]);

                foreach ($week->goals as $goal) {
                    $duplicate->goals()->create([
                        'name' => $goal->name,
                        'position' => $goal->position,
                    ]);
                }

                foreach ($week->weeklyGoals as $weeklyGoal) {
                    $duplicate->weeklyGoals()->create([
                        'name' => $weeklyGoal->name,
                        'target' => $weeklyGoal->target,
                        'position' => $weeklyGoal->position,
                    ]);
                }
            });
        } catch (Throwable $error) {
            Log::error('Failed to duplicate buzerlistok week', [
                'exception_message' => $error->getMessage(),
                'exception_file' => $error->getFile(),
                'exception_line' => $error->getLine(),
                'week_id' => $week->id,
            ]);

            return back()->with('error', 'Failed to duplicate buzerlistok.');
        }

        return back()->with('success', 'Buzerlistok duplicated.');
    }

    public function destroy(Week $week): RedirectResponse
    {
        try {
            $week->delete();
        } catch (Throwable $error) {
            Log::error('Failed to delete buzerlistok week', [
                'exception_message' => $error->getMessage(),
                'exception_file' => $error->getFile(),
                'exception_line' => $error->getLine(),
                'week_id' => $week->id,
            ]);

            return back()->with('error', 'Failed to delete buzerlistok.');
        }

        return back()->with('success', 'Buzerlistok deleted.');
    }

    /**
     * Mondays that already have a week, so the picker can grey them out.
     *
     * @return array<int, string>
     */
    private function takenWeekStarts(?Week $except = null): array
    {
        return Week::query()
            ->when($except, fn ($query, Week $week) => $query->whereKeyNot($week->id))
            ->orderBy('starts_on')
            ->get(['starts_on'])
            ->map(fn (Week $week): string => $week->starts_on->toDateString())
            ->all();
    }
}
