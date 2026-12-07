<?php

namespace App\Http\Controllers\Payment;

use App\Http\Controllers\Controller;
use App\Models\Payment;
use App\Models\Purchase;
use App\Models\User;
use App\Enums\Payment\PaymentStatus;
use Carbon\Carbon;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\DB;

class RevenueController extends Controller
{
    public function __invoke(Request $request)
    {
        if (!$this->canAccess()) {
            throw new \Exception(__("You are not authorized to access this resource"));
        }

        $period = $request->query('period', 'monthly'); // daily, monthly, annually
        $year = (int) $request->query('year', now()->year);

        $revenueData = $this->getRevenueData($period, $year);

        return response()->json($revenueData);
    }

    private function getRevenueData(string $period, int $year): array
    {
        switch ($period) {
            case 'daily':
                return $this->getDailyRevenue($year);
            case 'monthly':
                return $this->getMonthlyRevenue($year);
            case 'annually':
                return $this->getAnnualRevenue();
            default:
                return $this->getMonthlyRevenue($year);
        }
    }

    private function getDailyRevenue(int $year): array
    {
        $month = (int) request()->query('month', now()->month);
        $start = Carbon::create($year, $month, 1)->startOfMonth();
        $end = $start->copy()->endOfMonth();

        $payments = Payment::where('status', PaymentStatus::COMPLETED)
            ->whereBetween('paid_at', [$start, $end])
            ->get(['paid_at', 'amount']);

        $purchases = Purchase::where('status', 'completed')
            ->whereBetween('created_at', [$start, $end])
            ->get(['created_at', 'amount']);

        $byDay = [];
        foreach ($payments as $p) {
            if ($p->paid_at) {
                $d = (int) Carbon::parse($p->paid_at)->day;
                $byDay[$d] = ($byDay[$d] ?? 0.0) + (float) $p->amount;
            }
        }
        foreach ($purchases as $pur) {
            if ($pur->created_at) {
                $d = (int) Carbon::parse($pur->created_at)->day;
                $byDay[$d] = ($byDay[$d] ?? 0.0) + (float) $pur->amount;
            }
        }

        $daysInMonth = $start->daysInMonth;
        $result = [];

        for ($day = 1; $day <= $daysInMonth; $day++) {
            $result[] = [
                'day' => $day,
                'revenue' => round($byDay[$day] ?? 0.0, 2),
            ];
        }

        return $result;
    }

    private function getMonthlyRevenue(int $year): array
    {
        $start = Carbon::create($year, 1, 1)->startOfYear();
        $end = $start->copy()->endOfYear();

        $payments = Payment::where('status', PaymentStatus::COMPLETED)
            ->whereBetween('paid_at', [$start, $end])
            ->get(['paid_at', 'amount']);

        $purchases = Purchase::where('status', 'completed')
            ->whereBetween('created_at', [$start, $end])
            ->get(['created_at', 'amount']);

        $byMonth = [];
        foreach ($payments as $p) {
            if ($p->paid_at) {
                $m = (int) Carbon::parse($p->paid_at)->month;
                $byMonth[$m] = ($byMonth[$m] ?? 0.0) + (float) $p->amount;
            }
        }
        foreach ($purchases as $pur) {
            if ($pur->created_at) {
                $m = (int) Carbon::parse($pur->created_at)->month;
                $byMonth[$m] = ($byMonth[$m] ?? 0.0) + (float) $pur->amount;
            }
        }

        $months = [
            1 => 'Jan', 2 => 'Feb', 3 => 'Mar', 4 => 'Apr',
            5 => 'May', 6 => 'Jun', 7 => 'Jul', 8 => 'Aug',
            9 => 'Sep', 10 => 'Oct', 11 => 'Nov', 12 => 'Dec'
        ];

        $result = [];

        foreach ($months as $monthNum => $monthName) {
            $result[] = [
                'month' => $monthName,
                'revenue' => round($byMonth[$monthNum] ?? 0.0, 2),
            ];
        }

        return $result;
    }

    private function getAnnualRevenue(): array
    {
        $payments = Payment::where('status', PaymentStatus::COMPLETED)
            ->get(['paid_at', 'amount']);

        $purchases = Purchase::where('status', 'completed')
            ->get(['created_at', 'amount']);

        $byYear = [];
        foreach ($payments as $p) {
            if ($p->paid_at) {
                $y = (int) Carbon::parse($p->paid_at)->year;
                $byYear[$y] = ($byYear[$y] ?? 0.0) + (float) $p->amount;
            }
        }
        foreach ($purchases as $pur) {
            if ($pur->created_at) {
                $y = (int) Carbon::parse($pur->created_at)->year;
                $byYear[$y] = ($byYear[$y] ?? 0.0) + (float) $pur->amount;
            }
        }

        ksort($byYear);

        $result = [];
        foreach ($byYear as $yr => $rev) {
            $result[] = [
                'year' => $yr,
                'revenue' => round($rev, 2),
            ];
        }

        return $result;
    }

    public function canAccess()
    {
        $_user = User::find(Auth::user()->id);
        if ($_user && ($_user->hasRole('admin') || $_user->user_type === \App\Enums\User\UserType::ADMIN)) {
            return true;
        }
        return false;
    }
}