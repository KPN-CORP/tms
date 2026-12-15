<?php

namespace App\Services\TaskBox;

use App\Models\Idea;
use App\Models\Project;
use App\Models\ProjectUpdate;
use App\Models\User;
use App\Services\Idea\IdeaWorkflowService;
use App\Services\Project\ProjectApprovalWorkflowService;
use App\Services\Project\ProjectChangeStagingService;
use App\Services\Project\ProjectUpdateService;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Facades\DB;

/**
 * Definisi TUNGGAL antrean Task Box — dipakai halaman Task Box (daftar baris)
 * dan SidebarBuilder (badge), sehingga angka badge selalu sama dengan jumlah
 * baris yang menunggu keputusan di halaman.
 *
 * Task Box dibagi per JENIS approval (kolom kiri halaman). Semua antrean di sini
 * hanya membungkus query yang sudah ada di service workflow masing-masing —
 * aturan "siapa memutus apa" tidak diulang di kelas ini.
 */
class TaskBoxService
{
    /** Urutan = urutan kolom kiri Task Box. Label Inggris = cadangan terjemahan. */
    public const TYPES = [
        'idea_submission' => 'Idea Submission',
        'shell_submission' => 'Project Shell Submission',
        'project_proposal' => 'Project Proposal',
        'team_change' => 'Team Change',
        'plan_indicator_change' => 'Plan & Indicator Change',
        'budget_change' => 'Budget Change',
        'leadership_change' => 'Leadership Change',
        'project_completion' => 'Project Completion',
    ];

    /** Jenis yang barisnya adalah project_updates (change request). */
    public const CHANGE_TYPES = ['team_change', 'plan_indicator_change', 'budget_change', 'leadership_change'];

    /** Status project per jenis yang barisnya adalah project. */
    public const PROJECT_TYPE_STATUSES = [
        'project_proposal' => [ProjectApprovalWorkflowService::SPONSOR_PENDING_STATUS, 'committee_review'],
        'project_completion' => ['completion_review'],
    ];

    /**
     * Update request jenis LAMA (ProjectUpdateService) dimasukkan ke jenis baru
     * yang paling dekat, supaya tidak ada tugas yang tak terlihat. 'general' tidak
     * punya padanan; ia paling dekat dengan perubahan rencana.
     */
    public const LEGACY_MAP = [
        'team' => 'team_change',
        'planning' => 'plan_indicator_change',
        'general' => 'plan_indicator_change',
        'budget' => 'budget_change',
    ];

    public function __construct(
        private readonly IdeaWorkflowService $ideas,
        private readonly ProjectApprovalWorkflowService $projects,
        private readonly ProjectChangeStagingService $staging,
        private readonly ProjectUpdateService $legacy,
    ) {
    }

    /* ---- Hitungan per jenis ------------------------------------------------ */

    /** @return array<string, int> jenis => jumlah yang menunggu keputusan $user */
    public function counts(User $user): array
    {
        $counts = array_fill_keys(array_keys(self::TYPES), 0);

        $counts['idea_submission'] = $this->ideaPending($user)->count();
        $counts['shell_submission'] = $this->shellPending($user)->count();

        // Proposal & completion: satu GROUP BY status atas antrean review project.
        $perStatus = $this->projects->reviewQueueFor($user)
            ->reorder()
            ->select('status', DB::raw('count(*) as c'))
            ->groupBy('status')
            ->pluck('c', 'status');

        foreach (self::PROJECT_TYPE_STATUSES as $type => $statuses) {
            $counts[$type] = (int) collect($statuses)->sum(fn ($s) => (int) $perStatus->get($s, 0));
        }

        // Change request (baru + lama): satu GROUP BY change_type.
        $perChange = $this->changePending($user)
            ->select('change_type', DB::raw('count(*) as c'))
            ->groupBy('change_type')
            ->pluck('c', 'change_type');

        foreach ($perChange as $changeType => $c) {
            $type = self::typeOfChange((string) $changeType);
            if ($type !== null) {
                $counts[$type] += (int) $c;
            }
        }

        return $counts;
    }

    /* ---- Antrean per jenis --------------------------------------------------- */

    /** Ide yang menunggu keputusan $user di layernya. */
    public function ideaPending(User $user): Builder
    {
        return $this->ideas->reviewQueueFor($user);
    }

    /** Riwayat Task Box ide: semua ide yang pernah mencapai layer $user. */
    public function ideaHistory(User $user): Builder
    {
        return $this->ideas->taskBoxQueueFor($user);
    }

    /**
     * Ide approved yang shell-nya belum dibuat (atau masih draft) dan $user adalah
     * committee layer terakhirnya — padanan tab Not Assigned + Draft di menu
     * Project Shell. Tidak ada approval atas shell; "submission" di sini berarti
     * committee masih harus membuat/menyelesaikan shell-nya.
     */
    public function shellPending(User $user): Builder
    {
        $query = Idea::query()
            ->where('ideas.status', 'approved')
            ->leftJoin('projects as ps', 'ps.idea_id', '=', 'ideas.idea_id')
            ->where(fn ($q) => $q->whereNull('ps.id')->orWhere('ps.is_shell_draft', true))
            ->select(['ideas.*', 'ps.id as shell_pk', 'ps.is_shell_draft as shell_is_draft']);

        return $this->ideas->whereLastLayerCommittee($query, $user);
    }

    /** Project yang menunggu keputusan $user untuk jenis proposal / completion. */
    public function projectPending(User $user, string $type): Builder
    {
        return $this->projects->reviewQueueFor($user)
            ->whereIn('projects.status', self::PROJECT_TYPE_STATUSES[$type] ?? []);
    }

    /**
     * Semua change request (staging + jenis lama) yang menunggu keputusan $user.
     * Digabung lewat subquery id agar aturan masing-masing service tetap utuh.
     */
    public function changePending(User $user, ?string $type = null): Builder
    {
        $staged = $this->staging->reviewQueueFor($user)->select('project_updates.id');
        $legacy = $this->legacy->reviewQueueFor($user)->select('project_updates.id');

        return ProjectUpdate::query()
            ->where(fn ($q) => $q->whereIn('project_updates.id', $staged)->orWhereIn('project_updates.id', $legacy))
            ->when($type !== null, fn ($q) => $q->whereIn('project_updates.change_type', self::changeTypesOf($type)));
    }

    /* ---- Pemetaan jenis -------------------------------------------------------- */

    /** change_type di project_updates → jenis Task Box. */
    public static function typeOfChange(string $changeType): ?string
    {
        if (in_array($changeType, self::CHANGE_TYPES, true)) {
            return $changeType;
        }

        return self::LEGACY_MAP[$changeType] ?? null;
    }

    /** Jenis Task Box → daftar change_type yang termasuk di dalamnya. */
    public static function changeTypesOf(string $type): array
    {
        return array_merge([$type], array_keys(array_filter(self::LEGACY_MAP, fn ($t) => $t === $type)));
    }

    public static function exists(?string $type): bool
    {
        return $type !== null && array_key_exists($type, self::TYPES);
    }
}
