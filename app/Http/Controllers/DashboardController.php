<?php

namespace App\Http\Controllers;

use App\Models\Idea;
use App\Models\Project;
use App\Services\Dashboard\MetricScopeService;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Inertia\Inertia;
use Inertia\Response;

/**
 * Dashboard = landing page TMS untuk semua user yang login.
 *
 * Tujuannya mengajak orang mengajukan ide, bukan memantau angka — kartu metrik
 * yang lama pindah ke Report > Statistic (StatisticController, khusus pemegang
 * 'statistic.view').
 *
 * Angka "impact" sengaja SELURUH ORGANISASI (MetricScopeService dengan
 * $mine = false, tanpa filter) supaya terasa besar dan memotivasi. Yang dikirim
 * hanya cacah agregat — tidak ada baris yang bisa dibuka dari sini, jadi role
 * scope tidak dilanggar. Definisi metriknya tetap satu: MetricScopeService.
 */
class DashboardController extends Controller
{
    /** Jumlah project selesai yang ditampilkan di bagian "Recently delivered". */
    private const FEATURED_LIMIT = 3;

    public function __construct(private readonly MetricScopeService $metrics)
    {
    }

    public function index(Request $request): Response
    {
        $user = $request->user();

        return Inertia::render('Dashboard', [
            'impact' => fn () => $this->impact($user),
            'featured' => fn () => $this->featured(),
            'mine' => fn () => $this->mine($user),
            'links' => [
                'createIdea' => $user->can('idea.create') ? route('ideas.create') : null,
                'myIdeas' => $user->can('idea.create') ? route('ideas.index') : null,
                'projects' => route('projects.index'),
                'guidelines' => $user->can('guideline.view') || $user->can('guideline.upload')
                    ? route('guidelines.index')
                    : null,
            ],
        ]);
    }

    /* ---- Angka organisasi --------------------------------------------------- */

    private function impact($user): array
    {
        $none = ['bu' => null, 'unit' => null, 'from' => null, 'to' => null];
        $c = $this->metrics->counts($user, false, $none);

        return [
            // Ide yang benar-benar diajukan (draft tidak dihitung).
            'ideas' => $c['idea_cumulative_submit'] ?? 0,
            'approvedIdeas' => $c['idea_approved'] ?? 0,
            'running' => ($c['project_ongoing'] ?? 0) + ($c['project_delayed'] ?? 0),
            'delivered' => $c['project_completed'] ?? 0,
            'avgImprovement' => $this->metrics->averageImprovement($user, false, $none),
            // Jumlah unit bisnis yang pernah mengajukan ide — "lintas organisasi".
            'businessUnits' => Idea::query()
                ->whereNotIn('status', ['draft'])
                ->whereNotNull('business_unit_name')
                ->distinct()
                ->count('business_unit_name'),
        ];
    }

    /**
     * Project yang paling baru selesai. Hanya nama, kategori, BU, tanggal dan
     * rata-rata improvement — tanpa tautan, karena detail project tetap tunduk
     * pada aturan akses masing-masing.
     */
    private function featured(): array
    {
        $completedAt = DB::table('project_status_logs')
            ->selectRaw('max(created_at)')
            ->whereColumn('project_status_logs.project_id', 'projects.id')
            ->where('new_status', 'completed');

        return Project::query()
            ->where('status', 'completed')
            ->select(['id', 'project_id', 'project_name', 'project_category_id', 'idea_id', 'updated_at'])
            ->selectSub($completedAt, 'completed_at')
            ->with(['category:id,name', 'idea:idea_id,business_unit_name'])
            ->withAvg('indicators', 'improvement')
            ->orderByDesc('completed_at')
            ->orderByDesc('updated_at')
            ->limit(self::FEATURED_LIMIT)
            ->get()
            ->map(fn (Project $p) => [
                'id' => $p->id,
                'name' => $p->project_name,
                'category' => $p->category?->name,
                'businessUnit' => $p->idea?->business_unit_name,
                'completedAt' => $p->completed_at ?? $p->updated_at?->toIso8601String(),
                'improvement' => $p->indicators_avg_improvement !== null
                    ? round((float) $p->indicators_avg_improvement, 1)
                    : null,
            ])
            ->all();
    }

    /* ---- Ringkasan pribadi -------------------------------------------------- */

    private function mine($user): array
    {
        $perStatus = Idea::query()
            ->where('user_id', $user->id)
            ->select('status', DB::raw('count(*) as c'))
            ->groupBy('status')
            ->pluck('c', 'status');

        $sum = fn (array $statuses) => (int) collect($statuses)->sum(fn ($s) => (int) $perStatus->get($s, 0));

        return [
            'draft' => $sum(['draft']),
            'inReview' => $sum(['submitted', 'review']),
            'approved' => $sum(['approved', 'project_created']),
            'projects' => $this->metrics->projectScope($user, true, [])->count(),
        ];
    }
}
