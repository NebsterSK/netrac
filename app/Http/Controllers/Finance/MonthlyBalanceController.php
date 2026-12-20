<?php

namespace App\Http\Controllers\Finance;

use App\Data\Finance\MonthlyBalanceData;
use App\Http\Controllers\Controller;
use App\Models\User;
use Illuminate\Container\Attributes\CurrentUser;
use Inertia\Inertia;
use Inertia\Response;

class MonthlyBalanceController extends Controller
{
    public function index(#[CurrentUser] User $user): Response
    {
        return Inertia::render('finance/MonthlyBalance', [
            'balances' => MonthlyBalanceData::forOwnerFilter($user->financeOwnerFilter())->reverse()->values(),
        ]);
    }
}
