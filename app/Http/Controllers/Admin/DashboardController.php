<?php

declare(strict_types=1);

namespace App\Http\Controllers\Admin;

use App\Enums\PermissionName;
use App\Http\Controllers\Controller;
use App\Models\Role;
use App\Models\User;
use Carbon\Carbon;
use Carbon\CarbonPeriod;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use OwenIt\Auditing\Models\Audit;
use Spatie\Permission\Models\Permission;

final class DashboardController extends Controller
{
    /**
     * Totais do painel (cards).
     */
    public function stats(Request $request): JsonResponse
    {
        abort_unless(
            $request->user()?->can(PermissionName::DashboardCards->value) ?? false,
            403,
        );

        $todayStart = Carbon::today()->startOfDay();
        $todayEnd = Carbon::today()->endOfDay();

        return response()->json([
            'data' => [
                'users' => User::query()->count(),
                'roles' => Role::query()->where('guard_name', 'web')->count(),
                'permissions' => Permission::query()->where('guard_name', 'web')->count(),
                'audits_today' => Audit::query()
                    ->whereBetween('created_at', [$todayStart, $todayEnd])
                    ->count(),
            ],
        ]);
    }

    /**
     * Séries diárias para gráficos (usuários cadastrados e auditorias).
     *
     * Query: range=7d|30d|90d
     */
    public function series(Request $request): JsonResponse
    {
        abort_unless(
            $request->user()?->can(PermissionName::DashboardCards->value) ?? false,
            403,
        );

        $range = (string) $request->query('range', '30d');
        $days = match ($range) {
            '7d' => 7,
            '90d' => 90,
            default => 30,
        };
        $range = in_array($range, ['7d', '30d', '90d'], true) ? $range : '30d';

        $start = Carbon::today()->subDays($days - 1)->startOfDay();
        $end = Carbon::today()->endOfDay();

        $usersByDay = User::query()
            ->selectRaw('DATE(created_at) as day, COUNT(*) as total')
            ->whereBetween('created_at', [$start, $end])
            ->groupBy(DB::raw('DATE(created_at)'))
            ->pluck('total', 'day');

        $auditsByDay = Audit::query()
            ->selectRaw('DATE(created_at) as day, COUNT(*) as total')
            ->whereBetween('created_at', [$start, $end])
            ->groupBy(DB::raw('DATE(created_at)'))
            ->pluck('total', 'day');

        $points = [];
        foreach (CarbonPeriod::create($start->toDateString(), $end->toDateString()) as $date) {
            $day = $date->toDateString();
            $points[] = [
                'date' => $day,
                'users' => (int) ($usersByDay[$day] ?? 0),
                'audits' => (int) ($auditsByDay[$day] ?? 0),
            ];
        }

        return response()->json([
            'data' => $points,
            'meta' => [
                'range' => $range,
                'from' => $start->toDateString(),
                'to' => Carbon::today()->toDateString(),
            ],
        ]);
    }
}
