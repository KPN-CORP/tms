<?php

namespace App\Services\Project;

use App\Models\CommitteeAssignment;
use App\Models\Project;
use App\Models\ProjectUpdate;
use App\Models\User;
use Illuminate\Support\Collection;

/**
 * Routing & audit untuk Project Update Request (T-260-268).
 *
 * Aturan approver:
 *  - Budget      -> Committee (project_proposal, layer terakhir)     [T-268]
 *  - Planning    -> Sponsor bila diajukan Team; Committee bila Sponsor [T-266/267]
 *  - Team/General-> Sponsor bila diajukan Team; auto-approved bila Sponsor [T-261/262]
 */
class ProjectUpdateService
{
    /**
     * Total budget project sebagai subquery, dipakai reviewQueueFor().
     * Alias 'px' karena tabel project di-join ke dalam subquery, bukan terluar.
     */
    private const TOTAL_BUDGET_SQL = '(SELECT COALESCE(SUM(pb.qty * pb.unit_price), 0) FROM project_budgets pb WHERE pb.project_id = px.id)';

    public function resolveApprover(string $changeType, bool $requesterIsSponsor): string
    {
        return match ($changeType) {
            'budget'   => 'committee',
            'planning' => $requesterIsSponsor ? 'committee' : 'sponsor',
            default    => $requesterIsSponsor ? 'auto' : 'sponsor', // team, general
        };
    }

    /** Snapshot seluruh section proposal untuk before/after (T-78). */
    public function snapshot(Project $project): array
    {
        return [
            'indicators'     => $project->indicators()->get(['indicator', 'baseline', 'achievement', 'uom', 'weightage', 'type', 'improvement'])->toArray(),
            'implementation' => $project->implementationPlans()->get(['activity', 'planning_start', 'planning_end', 'actual_start', 'actual_end', 'pic_user_ids', 'remarks'])->toArray(),
            'budget'         => $project->budgets()->get(['item', 'qty', 'uom', 'unit_price'])->toArray(),
            'team'           => $project->members()->get(['user_id', 'role'])->toArray(),
        ];
    }

    /** User committee project_proposal di layer terakhir untuk BU project. */
    public function proposalCommitteeLastLayer(Project $project): Collection
    {
        $buId = $project->businessUnitId();
        if (! $buId) {
            return collect();
        }

        $total = $project->budgetTotal();

        // Cocokkan range budget (min–max) terhadap total budget project.
        $budgetMatch = fn ($q) => $q->where('budget_min', '<=', $total)->where('budget_max', '>=', $total);

        $maxLayer = CommitteeAssignment::where('approval_type', 'project_proposal')
            ->where('business_unit_id', $buId)
            ->tap($budgetMatch)
            ->max('layer');

        if (! $maxLayer) {
            return collect();
        }

        return CommitteeAssignment::where('approval_type', 'project_proposal')
            ->where('business_unit_id', $buId)
            ->tap($budgetMatch)
            ->where('layer', $maxLayer)
            ->pluck('user_id');
    }

    /**
     * Jenis update request yang keputusannya masih memakai service ini —
     * yaitu SEMUA jenis kecuali yang sudah pindah ke ProjectChangeStagingService
     * (team_change / plan_indicator_change / budget_change).
     */
    public function legacyTypes(): array
    {
        return array_values(array_diff(
            array_keys(ProjectUpdate::CHANGE_TYPES),
            array_keys(ProjectChangeStagingService::TYPE_LABEL)
        ));
    }

    /**
     * Antrean update request (jenis lama) yang MENUNGGU KEPUTUSAN $user —
     * Sponsor maupun committee layer terakhir. Dipakai Task Box project agar
     * permintaan yang jatuh ke Sponsor tidak hanya terlihat di halaman detail.
     */
    public function reviewQueueFor(User $user)
    {
        return ProjectUpdate::query()
            ->where('project_updates.status', 'pending')
            ->whereIn('project_updates.change_type', $this->legacyTypes())
            // Menjaga perilaku lama "$u->project": relasi project membawa global
            // scope excludeShellDrafts, jadi draft shell tetap tidak ikut.
            ->whereHas('project')
            ->where(function ($outer) use ($user) {
                // approver_role 'sponsor' -> Project Sponsor project ybs.
                $outer->orWhere(fn ($q) => $q
                    ->where('project_updates.approver_role', 'sponsor')
                    ->whereExists(fn ($s) => $s
                        ->selectRaw('1')
                        ->from('projects as px')
                        ->whereColumn('px.id', 'project_updates.project_id')
                        ->where('px.project_sponsor_id', $user->id)));

                // approver_role 'committee' -> proposalCommitteeLastLayer():
                // committee project_proposal pada layer TERTINGGI yang range
                // budgetnya memuat total budget project. Sengaja TIDAK memakai
                // dimensi department maupun aturan "range tersempit" — aturan
                // alur lama ini memang lebih longgar, dan menyamakannya di sini
                // akan diam-diam mengubah siapa yang boleh memutus.
                $outer->orWhere(fn ($q) => $q
                    ->where('project_updates.approver_role', 'committee')
                    ->whereExists(fn ($s) => $s
                        ->selectRaw('1')
                        ->from('committee_assignments as ca')
                        ->join('projects as px', 'px.id', '=', 'project_updates.project_id')
                        ->join('ideas as ix', 'ix.idea_id', '=', 'px.idea_id')
                        ->where('ca.approval_type', 'project_proposal')
                        ->whereColumn('ca.business_unit_id', 'ix.business_unit_id')
                        ->whereRaw(self::TOTAL_BUDGET_SQL . ' BETWEEN ca.budget_min AND ca.budget_max')
                        ->where('ca.user_id', $user->id)
                        // Layer tertinggi = tak ada layer di atasnya pada himpunan yang sama.
                        ->whereNotExists(fn ($n) => $n
                            ->selectRaw('1')
                            ->from('committee_assignments as cn')
                            ->where('cn.approval_type', 'project_proposal')
                            ->whereColumn('cn.business_unit_id', 'ix.business_unit_id')
                            ->whereRaw(self::TOTAL_BUDGET_SQL . ' BETWEEN cn.budget_min AND cn.budget_max')
                            ->whereColumn('cn.layer', '>', 'ca.layer'))));

                // 'auto' / 'idea_committee' / 'unassigned' tidak pernah masuk antrean
                // siapa pun — sama seperti cabang default isReviewer().
            });
    }

    public function isReviewer(ProjectUpdate $update, User $user): bool
    {
        if ($update->status !== 'pending') {
            return false;
        }

        $project = $update->project;

        return match ($update->approver_role) {
            'sponsor'   => $project->project_sponsor_id === $user->id,
            'committee' => $this->proposalCommitteeLastLayer($project)->contains($user->id),
            default     => false,
        };
    }
}
