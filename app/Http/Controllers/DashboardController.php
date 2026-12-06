<?php

namespace App\Http\Controllers;

use App\Models\Deal;
use App\Models\ImmutableActivity;
use App\Models\Lead;
use App\Models\Project;
use App\Models\SecurityAlert;
use App\Models\Unit;
use Carbon\CarbonImmutable;
use Closure;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Collection;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Http\Request;
use Illuminate\View\View;
use InvalidArgumentException;

class DashboardController extends Controller
{
    public function index(Request $request): View
    {
        $validated = $request->validate([
            'period' => ['nullable', 'string', 'in:7D,30D,90D,All,Custom'],
        ]);

        $period = $validated['period'] ?? '7D';
        $dateQuery = function ($query) use ($period) {
            if ($period === '7D') {
                $query->where('created_at', '>=', now()->subDays(7));
            } elseif ($period === '30D') {
                $query->where('created_at', '>=', now()->subDays(30));
            } elseif ($period === '90D') {
                $query->where('created_at', '>=', now()->subDays(90));
            }
            // 'All' or 'Custom' without dates will just not add a where clause
        };

        $stats = [
            'total_leads' => Lead::where($dateQuery)->count(),
            'new_leads' => Lead::where('current_stage', 'new')->where($dateQuery)->count(),
            'active_leads' => Lead::whereIn('current_stage', [
                'contacted',
                'qualified',
                'site visit',
                'proposal sent',
                'initial payment',
            ])->where($dateQuery)->count(),
            'completed_leads' => Lead::where('current_stage', 'completed')->where($dateQuery)->count(),
            'completed_deals' => Deal::where('payment_status', 'fully_paid')->where($dateQuery)->count(),
            'total_sales' => Deal::where('payment_status', 'fully_paid')->where($dateQuery)->sum('deal_amount'),
            'available_units' => Unit::where('status', 'available')->count(), // Available units are current
            'sold_units' => Unit::where('status', 'sold')->where($dateQuery)->count(),
        ];

        $trends = [
            'total_leads' => $this->getTrend(Lead::class),
            'new_leads' => $this->getTrend(Lead::class, fn ($q) => $q->where('current_stage', 'new')),
            'active_leads' => $this->getTrend(Lead::class, fn ($q) => $q->whereIn('current_stage', ['contacted', 'qualified', 'site visit', 'proposal sent', 'initial payment'])),
            'completed_leads' => $this->getTrend(Lead::class, fn ($q) => $q->where('current_stage', 'completed')),
            'completed_deals' => $this->getTrend(Deal::class, fn ($q) => $q->where('payment_status', 'fully_paid')),
            'total_sales' => $this->getTrendSum(Deal::class, 'deal_amount', fn ($q) => $q->where('payment_status', 'fully_paid')),
            'available_units' => $this->getTrend(Unit::class, fn ($q) => $q->where('status', 'available')),
            'sold_units' => $this->getTrend(Unit::class, fn ($q) => $q->where('status', 'sold')),
        ];

        $sparklines = [];
        foreach ($trends as $key => $data) {
            $sparklines[$key] = [
                'path' => $this->generateSparklinePath($data),
                'fill' => $this->generateSparklineFill($data),
            ];
        }

        $recentLeads = Lead::with('agent')
            ->latest()
            ->limit(5)
            ->get();

        $projects = Project::all()
            ->map(function (Project $project) {
                $percentage = $project->total_floors > 0
                    ? round(($project->completed_floors / $project->total_floors) * 100)
                    : 0;

                return [
                    'name' => $project->project_name,
                    'percentage' => $percentage,
                    'completed_floors' => $project->completed_floors,
                    'total_floors' => $project->total_floors,
                ];
            });

        $charts = [
            'unitStatus' => $this->unitStatusChart(),
            'leadPipeline' => $this->leadPipelineChart(),
            'salesTrend' => $this->salesTrendChart(),
            'leadSources' => $this->leadSourcesChart(),
            'projectProgress' => $this->projectProgressChart(),
        ];

        $securityMonitoring = $this->securityMonitoringData();
        $charts['securityTrends'] = $securityMonitoring['chart'];
        $securityStats = $securityMonitoring['stats'];
        $recentSecurityActivity = $securityMonitoring['recent_activity'];
        $securityAlerts = SecurityAlert::query()
            ->whereIn('status', ['open', 'acknowledged'])
            ->with('acknowledgedBy')
            ->orderByRaw("CASE severity WHEN 'critical' THEN 0 WHEN 'high' THEN 1 ELSE 2 END")
            ->orderByDesc('last_seen_at')
            ->get();

        return view('admin.dashboard', compact(
            'stats',
            'recentLeads',
            'projects',
            'charts',
            'sparklines',
            'securityStats',
            'recentSecurityActivity',
            'securityAlerts',
        ));
    }

    /**
     * @return array{
     *     stats: array<string, int>,
     *     chart: array{labels: list<string>, series: list<array{name: string, data: list<int>}>},
     *     recent_activity: Collection<int, ImmutableActivity>
     * }
     */
    private function securityMonitoringData(): array
    {
        $seriesDefinitions = [
            'Successful sign-ins' => [
                'authentication.succeeded',
                'authentication.two_factor.succeeded',
            ],
            'Failed sign-ins' => [
                'authentication.failed',
                'authentication.two_factor.failed',
                'authentication.locked_out',
            ],
            'Security alerts' => ['security.alert'],
            'Access denials' => ['authorization.denied'],
            'Service failures' => ['service.failure'],
        ];
        $allEvents = array_values(array_unique(array_merge(...array_values($seriesDefinitions))));
        $countEventsSince = function (array $events, $since): int {
            return ImmutableActivity::query()
                ->where('log_name', 'audit')
                ->whereIn('event', $events)
                ->where('created_at', '>=', $since)
                ->count();
        };
        $now = now();

        $stats = [
            'successful_sign_ins_24h' => $countEventsSince($seriesDefinitions['Successful sign-ins'], $now->subHours(24)),
            'failed_sign_ins_24h' => $countEventsSince($seriesDefinitions['Failed sign-ins'], $now->subHours(24)),
            'security_alerts_7d' => $countEventsSince($seriesDefinitions['Security alerts'], $now->subDays(7)),
            'access_denials_7d' => $countEventsSince($seriesDefinitions['Access denials'], $now->subDays(7)),
            'service_failures_7d' => $countEventsSince($seriesDefinitions['Service failures'], $now->subDays(7)),
        ];

        $dates = collect(range(13, 0))
            ->map(fn (int $offset) => now()->subDays($offset));
        $dailyEvents = ImmutableActivity::query()
            ->where('log_name', 'audit')
            ->whereIn('event', $allEvents)
            ->where('created_at', '>=', $dates->first()->copy()->startOfDay())
            ->selectRaw('DATE(created_at) as activity_date, event, COUNT(*) as total')
            ->groupBy('activity_date', 'event')
            ->get();
        $series = [];

        foreach ($seriesDefinitions as $name => $events) {
            $series[] = [
                'name' => $name,
                'data' => array_values($dates->map(function (CarbonImmutable $date) use ($dailyEvents, $events): int {
                    return (int) $dailyEvents
                        ->where('activity_date', $date->format('Y-m-d'))
                        ->whereIn('event', $events)
                        ->sum('total');
                })->all()),
            ];
        }

        $recentActivity = ImmutableActivity::query()
            ->where('log_name', 'audit')
            ->whereIn('event', $allEvents)
            ->where('created_at', '>=', $dates->first()->copy()->startOfDay())
            ->with('causer')
            ->latest()
            ->limit(8)
            ->get();

        return [
            'stats' => $stats,
            'chart' => [
                'labels' => array_values($dates->map(fn (CarbonImmutable $date): string => $date->format('M j'))->all()),
                'series' => $series,
            ],
            'recent_activity' => $recentActivity,
        ];
    }

    /**
     * @param  class-string<Model>  $modelClass
     * @param  (Closure(Builder<Model>): mixed)|null  $condition
     * @return list<int>
     */
    protected function getTrend(string $modelClass, ?Closure $condition = null): array
    {
        $startDate = now()->subDays(6)->startOfDay();
        $query = $modelClass::where('created_at', '>=', $startDate)
            ->selectRaw('DATE(created_at) as date, COUNT(*) as count')
            ->groupBy('date');

        if ($condition) {
            $condition($query);
        }

        $results = $query->pluck('count', 'date');

        $trend = [];
        for ($i = 6; $i >= 0; $i--) {
            $date = now()->subDays($i)->format('Y-m-d');
            $trend[] = (int) ($results[$date] ?? 0);
        }

        return $trend;
    }

    /**
     * @param  class-string<Model>  $modelClass
     * @param  (Closure(Builder<Model>): mixed)|null  $condition
     * @return list<float>
     */
    protected function getTrendSum(string $modelClass, string $column, ?Closure $condition = null): array
    {
        if (! in_array($column, ['deal_amount'], true)) {
            throw new InvalidArgumentException(sprintf('Unsupported trend sum column [%s].', $column));
        }

        $startDate = now()->subDays(6)->startOfDay();
        $query = $modelClass::where('created_at', '>=', $startDate)
            ->selectRaw('DATE(created_at) as date, SUM('.$column.') as sum')
            ->groupBy('date');

        if ($condition) {
            $condition($query);
        }

        $results = $query->pluck('sum', 'date');

        $trend = [];
        for ($i = 6; $i >= 0; $i--) {
            $date = now()->subDays($i)->format('Y-m-d');
            $trend[] = (float) ($results[$date] ?? 0);
        }

        return $trend;
    }

    /**
     * @param  list<int|float>  $data
     */
    protected function generateSparklinePath(array $data): string
    {
        if (empty($data)) {
            return 'M0 30 L100 30';
        }
        $max = max($data);
        $min = min($data);
        if ($max == $min) {
            $max = $min + 1;
        }

        $points = [];
        $count = count($data);
        $xStep = 100 / max(1, $count - 1);

        foreach ($data as $index => $value) {
            $x = $index * $xStep;
            $y = 28 - (($value - $min) / ($max - $min)) * 26;
            $points[] = ($index === 0 ? 'M' : 'L')."$x $y";
        }

        return implode(' ', $points);
    }

    /**
     * @param  list<int|float>  $data
     */
    protected function generateSparklineFill(array $data): string
    {
        $path = $this->generateSparklinePath($data);
        if ($path === 'M0 30 L100 30') {
            return 'M0 30 L100 30 Z';
        }

        return $path.' L100 30 L0 30 Z';
    }

    /**
     * @return array{labels: list<string>, data: list<mixed>, colors: list<string>}
     */
    protected function unitStatusChart(): array
    {
        $units = Unit::selectRaw('status, COUNT(*) as total')
            ->groupBy('status')
            ->orderBy('status')
            ->pluck('total', 'status');

        return [
            'labels' => array_values($units->keys()->map(fn ($status): string => ucfirst((string) $status))->all()),
            'data' => array_values($units->values()->map(fn ($total): int => (int) $total)->all()),
            'colors' => ['#0F286F', '#3B82F6', '#93C5FD', '#60A5FA'],
        ];
    }

    /**
     * @return array{labels: list<string>, data: list<mixed>, colors: list<string>}
     */
    protected function leadPipelineChart(): array
    {
        $data = Lead::selectRaw('current_stage, COUNT(*) as total')
            ->groupBy('current_stage')
            ->orderBy('current_stage')
            ->pluck('total', 'current_stage');

        return [
            'labels' => array_values($data->keys()->map(fn ($stage): string => ucfirst((string) $stage))->all()),
            'data' => array_values($data->values()->map(fn ($total): int => (int) $total)->all()),
            'colors' => ['#1A365D', '#2B6CB0', '#4299E1', '#63B3ED', '#90CDF4'],
        ];
    }

    /**
     * @return array{labels: list<string>, data: list<int|float>}
     */
    protected function salesTrendChart(): array
    {
        $deals = Deal::where('payment_status', 'fully_paid')->get();

        $salesByMonth = $deals->groupBy(fn (Deal $deal) => $deal->created_at->format('Y-m'))
            ->map(fn ($group) => $group->sum('deal_amount'));

        $months = collect(range(11, 0))->map(fn (int $offset): CarbonImmutable => now()->subMonths($offset));

        return [
            'labels' => array_values($months->map(fn (CarbonImmutable $date): string => $date->format('M Y'))->all()),
            'data' => array_values($months->map(fn (CarbonImmutable $date): int => (int) ($salesByMonth[$date->format('Y-m')] ?? 0))->all()),
        ];
    }

    /**
     * @return array{labels: list<string>, data: list<mixed>, colors: list<string>}
     */
    protected function leadSourcesChart(): array
    {
        $sources = Lead::selectRaw('lead_source, COUNT(*) as total')
            ->groupBy('lead_source')
            ->orderBy('lead_source')
            ->pluck('total', 'lead_source');

        return [
            'labels' => array_values($sources->keys()->map(fn ($source): string => ucfirst((string) $source))->all()),
            'data' => array_values($sources->values()->map(fn ($total): int => (int) $total)->all()),
            'colors' => ['#0F286F', '#2563EB', '#3B82F6', '#60A5FA', '#93C5FD', '#BFDBFE'],
        ];
    }

    /**
     * @return array{labels: list<string>, data: list<int|float>}
     */
    protected function projectProgressChart(): array
    {
        $projects = Project::all();

        return [
            'labels' => array_values($projects->map(
                fn (Project $project): string => $project->completed_floors.'/'.$project->total_floors.' floors'
            )->all()),
            'data' => array_values($projects->map(function (Project $project): int {
                return $project->total_floors > 0
                    ? (int) round(($project->completed_floors / $project->total_floors) * 100)
                    : 0;
            })->all()),
        ];
    }
}
