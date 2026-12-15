<?php

namespace App\Http\Controllers;

use App\Http\Controllers\Concerns\HasListQuery;
use App\Models\Idea;
use App\Models\KpnBusinessUnit;
use App\Models\Project;
use App\Models\ProjectUpdate;
use App\Models\User;
use App\Services\Idea\IdeaWorkflowService;
use App\Services\Project\ProjectApprovalWorkflowService;
use App\Services\Project\ProjectChangeStagingService;
use App\Services\SlaService;
use App\Services\TaskBox\TaskBoxService;
use App\Support\Navigation\InertiaRoutes;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Http\Request;
use Illuminate\Support\Collection;
use Inertia\Inertia;
use Inertia\Response;

/**
 * Task Box terpadu: kolom kiri = jenis approval (TaskBoxService::TYPES) beserta
 * jumlah yang menunggu keputusan user; kolom kanan = baris jenis yang dipilih.
 *
 * Menggantikan dua Task Box lama (Idea Task Box & Project Task Box). Halaman ini
 * hanya MENAMPILKAN antrean; keputusan tetap diambil di halaman review masing-
 * masing (Review Idea, detail project, form Create Project Shell), yang
 * memeriksa ulang haknya sendiri.
 *
 * Semua jenis dikirim dalam SATU bentuk baris (row()) supaya Vue cukup punya
 * satu tabel. Kolom sortir disamakan: code, name, layer, date.
 */
class TaskBoxController extends Controller
{
    use HasListQuery;

    private const SORTS = ['code', 'name', 'layer', 'date'];

    /** Tab status khusus jenis Idea Submission (riwayat seperti Task Box ide lama). */
    private const IDEA_TABS = [
        'pending' => 'Waiting for You',
        'all' => 'All',
        'submitted' => 'Submitted',
        'review' => 'On Review',
        'approved' => 'Approved',
        'rejected' => 'Rejected',
    ];

    public function __construct(
        private readonly TaskBoxService $taskBox,
        private readonly IdeaWorkflowService $ideaWorkflow,
        private readonly SlaService $sla,
    ) {
    }

    public function index(Request $request): Response
    {
        $user = $request->user();
        $counts = $this->taskBox->counts($user);

        // Jenis aktif: dari URL, atau jenis pertama yang punya tugas.
        $type = $request->get('type');
        if (! TaskBoxService::exists($type)) {
            $type = collect($counts)->filter()->keys()->first() ?? 'idea_submission';
        }

        $sort = in_array($request->get('sort'), self::SORTS, true) ? $request->get('sort') : 'date';
        $dir = $request->get('dir') === 'asc' ? 'asc' : 'desc';
        $perPage = $this->listPerPage($request);

        $tab = null;
        $tabs = [];

        if ($type === 'idea_submission') {
            [$tasks, $tab, $tabs] = $this->ideaRows($request, $user, $sort, $dir, $perPage);
        } elseif ($type === 'shell_submission') {
            $tasks = $this->shellRows($request, $user, $sort, $dir, $perPage);
        } elseif (in_array($type, TaskBoxService::CHANGE_TYPES, true)) {
            $tasks = $this->changeRows($request, $user, $type, $sort, $dir, $perPage);
        } else {
            $tasks = $this->projectRows($request, $user, $type, $sort, $dir, $perPage);
        }

        return Inertia::render('TaskBox/Index', [
            'types' => collect(TaskBoxService::TYPES)->map(fn (string $label, string $key) => [
                'key' => $key,
                'label' => $label,
                'count' => $counts[$key] ?? 0,
            ])->values(),
            'type' => $type,
            'tasks' => $tasks,
            'tabs' => $tabs,
            'filters' => [
                'type' => $type,
                'tab' => $tab,
                'q' => $request->get('q'),
                'bu' => $request->get('bu'),
                'unit' => $request->get('unit'),
                'per_page' => $perPage,
                'sort' => $sort,
                'dir' => $dir,
            ],
            'businessUnits' => fn () => KpnBusinessUnit::names()->values(),
        ]);
    }

    /* ---- Idea Submission -------------------------------------------------------- */

    /**
     * Riwayat ide yang pernah mencapai layer user, disaring di PHP seperti Task
     * Box ide lama. Tab bawaan "pending" = yang menunggu keputusan user sekarang
     * — himpunannya sama dengan hitungan di kolom kiri.
     */
    private function ideaRows(Request $request, User $user, string $sort, string $dir, int $perPage): array
    {
        $pendingIds = $this->taskBox->ideaPending($user)->pluck('ideas.id')->flip();

        $universe = $this->taskBox->ideaHistory($user)->with(['businessUnit', 'department', 'user'])->get();

        if (($q = mb_strtolower(trim((string) $request->get('q')))) !== '') {
            $universe = $universe->filter(fn (Idea $i) => str_contains(mb_strtolower((string) $i->idea_id), $q)
                || str_contains(mb_strtolower((string) $i->idea_name), $q));
        }
        if ($request->filled('bu')) {
            $universe = $universe->where('business_unit_name', $request->get('bu'));
        }
        if ($request->filled('unit')) {
            $universe = $universe->where('department_name', $request->get('unit'));
        }
        $universe = $universe->values();

        $inTab = fn (string $tab) => match ($tab) {
            'pending' => $universe->filter(fn (Idea $i) => $pendingIds->has($i->id)),
            'all' => $universe,
            default => $universe->where('status', $tab),
        };

        $tab = array_key_exists($request->get('tab'), self::IDEA_TABS) ? $request->get('tab') : 'pending';

        $column = ['code' => 'idea_id', 'name' => 'idea_name', 'layer' => 'current_layer', 'date' => 'modified_at'][$sort];
        $list = $inTab($tab)->sortBy(fn (Idea $i) => $i->{$column}, SORT_REGULAR, $dir === 'desc')->values();

        $isAdminView = $user->hasAnyRole(['Admin', 'Super Admin']);

        $page = $this->paginateListCollection($list, $request, $perPage)->through(function (Idea $idea) use ($user, $isAdminView, $pendingIds) {
            $canReview = $pendingIds->has($idea->id);
            $canCreateShell = $idea->status === 'approved' && $this->ideaWorkflow->isLastLayerCommittee($idea, $user);
            $chain = $this->ideaWorkflow->layerParticipants($idea);

            return $this->row([
                'id' => 'idea-' . $idea->id,
                'code' => $idea->idea_id,
                'name' => $idea->idea_name,
                'person' => $idea->user?->name,
                'business_unit' => $idea->business_unit_name ?: $idea->businessUnit?->name,
                'unit' => $idea->department_name ?: $idea->department?->name,
                'layer' => $idea->current_layer,
                'layer_chain' => ($isAdminView ? $chain : $chain->where('layer', $idea->current_layer))->values()->all(),
                'status' => ['kind' => 'idea', 'key' => $idea->status, 'label' => $idea->status_label],
                'date' => $idea->modified_at,
                'sla' => $this->sla->evaluate($idea->slaApprovalType(), $idea->reviewSince()),
                'action' => match (true) {
                    $canReview => ['type' => 'review', 'href' => route('ideas.review.show', $idea), 'route' => 'ideas.review.show'],
                    $canCreateShell => ['type' => 'create', 'href' => route('projects.create', ['idea_id' => $idea->idea_id]), 'route' => 'projects.create'],
                    default => ['type' => 'detail', 'href' => route('ideas.review.show', $idea), 'route' => 'ideas.review.show'],
                },
            ]);
        });

        $tabs = collect(self::IDEA_TABS)->map(fn (string $label, string $key) => [
            'key' => $key,
            'label' => $label,
            'count' => $inTab($key)->count(),
        ])->values()->all();

        return [$page, $tab, $tabs];
    }

    /* ---- Project Shell Submission ---------------------------------------------- */

    private function shellRows(Request $request, User $user, string $sort, string $dir, int $perPage)
    {
        $query = $this->taskBox->shellPending($user);
        $this->filterIdeas($query, $request, 'ideas.');

        $column = ['code' => 'ideas.idea_id', 'name' => 'ideas.idea_name', 'layer' => 'ideas.modified_at', 'date' => 'ideas.modified_at'][$sort];

        return $query->orderBy($column, $dir)->with('user')->paginate($perPage)->withQueryString()
            ->through(fn (Idea $idea) => $this->row([
                'id' => 'shell-' . $idea->id,
                'code' => $idea->idea_id,
                'name' => $idea->idea_name,
                'person' => $idea->user?->name,
                'business_unit' => $idea->business_unit_name,
                'unit' => $idea->department_name,
                'layer' => null,
                'status' => $idea->shell_pk
                    ? ['kind' => 'shell', 'key' => 'draft', 'label' => 'Draft']
                    : ['kind' => 'shell', 'key' => 'not_assigned', 'label' => 'Not Assigned'],
                'date' => $idea->modified_at,
                'action' => ['type' => 'create', 'href' => route('projects.create', ['idea_id' => $idea->idea_id]), 'route' => 'projects.create'],
            ]));
    }

    /* ---- Project Proposal & Completion ----------------------------------------- */

    private function projectRows(Request $request, User $user, string $type, string $sort, string $dir, int $perPage)
    {
        $query = $this->taskBox->projectPending($user, $type);
        $this->filterProjects($query, $request);

        $column = ['code' => 'projects.project_id', 'name' => 'projects.project_name', 'layer' => 'projects.current_layer', 'date' => 'projects.updated_at'][$sort];

        return $query->orderBy($column, $dir)->with(['idea', 'leader'])->paginate($perPage)->withQueryString()
            ->through(function (Project $project) {
                $asSponsor = $project->status === ProjectApprovalWorkflowService::SPONSOR_PENDING_STATUS;

                return $this->row([
                    'id' => 'project-' . $project->id,
                    'code' => $project->project_id,
                    'name' => $project->project_name,
                    'person' => $project->leader?->name,
                    'business_unit' => $project->idea?->business_unit_name,
                    'unit' => $project->idea?->department_name,
                    'layer' => $project->current_layer,
                    'status' => ['kind' => 'project', 'key' => $project->status, 'label' => $project->statusBadge()[0]],
                    'note' => $asSponsor ? 'as_sponsor' : null,
                    'date' => $project->updated_at,
                    'sla' => $this->sla->evaluate($project->slaApprovalType(), $project->reviewSince()),
                    'action' => ['type' => 'review', 'href' => route('projects.show', $project), 'route' => 'projects.show'],
                ]);
            });
    }

    /* ---- Change request --------------------------------------------------------- */

    private function changeRows(Request $request, User $user, string $type, string $sort, string $dir, int $perPage)
    {
        $query = $this->taskBox->changePending($user, $type);

        $query->whereHas('project', fn ($p) => $this->filterProjects($p, $request));

        $projectColumn = fn (string $col) => Project::query()
            ->select($col)
            ->whereColumn('projects.id', 'project_updates.project_id')
            ->limit(1);

        match ($sort) {
            'code' => $query->orderBy($projectColumn('project_id'), $dir),
            'name' => $query->orderBy($projectColumn('project_name'), $dir),
            'layer' => $query->orderBy('project_updates.current_layer', $dir),
            default => $query->orderBy('project_updates.created_at', $dir),
        };

        return $query->with(['project.idea', 'requester'])->paginate($perPage)->withQueryString()
            ->through(function (ProjectUpdate $update) use ($type) {
                $project = $update->project;

                return $this->row([
                    'id' => 'change-' . $update->id,
                    'code' => $project?->project_id,
                    'name' => $project?->project_name,
                    'person' => $update->requester?->name,
                    'business_unit' => $project?->idea?->business_unit_name,
                    'unit' => $project?->idea?->department_name,
                    'layer' => $update->approver_role === 'idea_committee' ? null : $update->current_layer,
                    'status' => ['kind' => 'change', 'key' => 'pending', 'label' => 'Pending'],
                    // Jenis lama yang dipetakan ke jenis ini diberi keterangan
                    // aslinya supaya tidak tertukar dengan change request baru.
                    'note' => in_array($update->change_type, TaskBoxService::CHANGE_TYPES, true)
                        ? null
                        : (ProjectUpdate::CHANGE_TYPES[$update->change_type] ?? $update->change_type),
                    'description' => $update->description,
                    'date' => $update->created_at,
                    'sla' => $this->sla->evaluate($type, $update->updated_at),
                    'action' => $project
                        ? ['type' => 'review', 'href' => route('projects.show', $project), 'route' => 'projects.show']
                        : null,
                ]);
            });
    }

    /* ---- Bantuan ------------------------------------------------------------------ */

    /** Filter q / BU / Unit pada query ide (BU/Unit memakai snapshot nama). */
    private function filterIdeas(Builder $query, Request $request, string $prefix = ''): void
    {
        $term = trim((string) $request->get('q'));

        $query
            ->when($term !== '', fn ($q) => $q->where(fn ($w) => $w
                ->where("{$prefix}idea_id", 'like', "%{$term}%")
                ->orWhere("{$prefix}idea_name", 'like', "%{$term}%")))
            ->when($request->filled('bu'), fn ($q) => $q->where("{$prefix}business_unit_name", $request->get('bu')))
            ->when($request->filled('unit'), fn ($q) => $q->where("{$prefix}department_name", $request->get('unit')));
    }

    /** Filter q / BU / Unit pada query project (BU/Unit mengikuti ide asal). */
    private function filterProjects(Builder $query, Request $request): Builder
    {
        $term = trim((string) $request->get('q'));

        return $query
            ->when($term !== '', fn ($q) => $q->where(fn ($w) => $w
                ->where('projects.project_id', 'like', "%{$term}%")
                ->orWhere('projects.project_name', 'like', "%{$term}%")))
            ->when($request->filled('bu'), fn ($q) => $q->whereHas('idea', fn ($i) => $i->where('business_unit_name', $request->get('bu'))))
            ->when($request->filled('unit'), fn ($q) => $q->whereHas('idea', fn ($i) => $i->where('department_name', $request->get('unit'))));
    }

    /** Bentuk baris tunggal untuk semua jenis. */
    private function row(array $r): array
    {
        $sla = $r['sla'] ?? null;
        $action = $r['action'] ?? null;

        return [
            'id' => $r['id'],
            'code' => $r['code'],
            'name' => $r['name'],
            'person' => $r['person'] ?? null,
            'business_unit' => $r['business_unit'] ?? null,
            'unit' => $r['unit'] ?? null,
            'layer' => $r['layer'] ?? null,
            'layer_chain' => $r['layer_chain'] ?? [],
            'status' => $r['status'],
            'note' => $r['note'] ?? null,
            'description' => $r['description'] ?? null,
            'date' => $r['date']?->toIso8601String(),
            'sla' => [
                'state' => $sla['state'] ?? 'none',
                'due' => isset($sla['due']) ? $sla['due']->toIso8601ZuluString() : null,
                'left' => $sla['left'] ?? null,
            ],
            'action' => $action ? [
                'type' => $action['type'],
                'href' => $action['href'],
                'external' => ! InertiaRoutes::has($action['route']),
            ] : null,
        ];
    }
}
