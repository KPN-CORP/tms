<?php

namespace Database\Seeders;

use Carbon\Carbon;
use Illuminate\Database\Seeder;
use Illuminate\Support\Facades\DB;
use RuntimeException;

/**
 * Data contoh untuk tim HC Information System (KPN Corporation) — HANYA untuk
 * lokal/staging. Menulis ke tm_system saja; hcis tetap dibaca saja (lookup user).
 *
 *   php artisan db:seed --class=SampleDataSeeder
 *
 * Idempoten: ide/project dengan business ID di bawah dihapus dulu (child table
 * ikut lewat cascade), committee assignment di-upsert by unique key.
 *
 * Skenario:
 *  - Committee idea  : L1 Rolles Herwin Sihombing (Dept Head), L2 Metta Saputra.
 *  - Committee project (proposal/completion/change): L2 Metta Saputra
 *    (L1 selalu Project Sponsor).
 *  - Ide di semua status: draft, submitted, review L2, rejected, approved (belum
 *    ada project), approved + project.
 *  - Project: draft (proposal disusun), submitted (menunggu Sponsor),
 *    committee_review L2, ongoing, completed.
 */
class SampleDataSeeder extends Seeder
{
    private const BU   = 'KPN Corporation';
    private const DEPT = 'HC Information System';
    private const LOC  = 'Corporate Gama Tower';

    /** employee_id hcis yang dipakai skenario. */
    private const PEOPLE = [
        'rolles'   => '01123070004',
        'metta'    => '01124040023',
        'janice'   => '01124090037',
        'fredian'  => '01126010024',
        'dali'     => '01126010010',
        'made'     => '01126010016',
        'alif'     => '01126010018',
        'aditya'   => '01126010019',
        'patricia' => '01126010027',
        'jesslyn'  => '01126010028',
    ];

    /** @var array<string, int> key => users.id hcis */
    private array $u = [];

    /** @var array<string, string> key => company_name hcis */
    private array $company = [];

    private Carbon $today;

    public function run(): void
    {
        $this->today = Carbon::today();
        $this->loadPeople();

        DB::connection('mysql')->transaction(function () {
            [$buId, $deptId] = $this->org();
            $this->cleanup();
            $this->roles();
            $this->committee($buId, $deptId);
            $this->ideas($buId, $deptId);
            $this->projects();
        });

        $this->command?->info('Sample data TMS terisi: 11 ide, 5 project (tim HC Information System).');
    }

    /* ---- Lookup hcis (read-only) ---- */

    private function loadPeople(): void
    {
        $rows = DB::connection('kpncorp')->table('employees as e')
            ->join('users as u', 'u.employee_id', '=', 'e.employee_id')
            ->whereIn('e.employee_id', array_values(self::PEOPLE))
            ->get(['e.employee_id', 'u.id', 'e.company_name']);

        foreach (self::PEOPLE as $key => $empId) {
            $row = $rows->firstWhere('employee_id', $empId);
            if (! $row) {
                throw new RuntimeException("Employee {$empId} ({$key}) tidak ditemukan di hcis.");
            }
            $this->u[$key]       = (int) $row->id;
            $this->company[$key] = (string) $row->company_name;
        }
    }

    /* ---- Master org lokal (find-or-create by nama, sama dgn OrgResolver) ---- */

    private function org(): array
    {
        $db  = DB::connection('mysql');
        $now = now();

        $buId = $db->table('business_units')->where('name', self::BU)->value('id')
            ?? $db->table('business_units')->insertGetId([
                'name' => self::BU, 'code' => 'KPNCORPORA', 'created_at' => $now, 'updated_at' => $now,
            ]);

        $deptId = $db->table('departments')->where(['business_unit_id' => $buId, 'name' => self::DEPT])->value('id')
            ?? $db->table('departments')->insertGetId(['business_unit_id' => $buId, 'name' => self::DEPT]);

        return [$buId, $deptId];
    }

    private function cleanup(): void
    {
        $db = DB::connection('mysql');
        $db->table('projects')->whereIn('project_id', array_column($this->projectDefs(), 'project_id'))->delete();
        $db->table('ideas')->whereIn('idea_id', array_column($this->ideaDefs(), 'idea_id'))->delete();
    }

    /* ---- Role (tm_system) ---- */

    private function roles(): void
    {
        $db    = DB::connection('mysql');
        $roles = $db->table('roles')->pluck('id', 'name');

        $grant = [
            'Employee'        => array_keys(self::PEOPLE),
            'Committee'       => ['rolles', 'metta'],
            'Project Sponsor' => ['rolles'],
            'Project Leader'  => ['fredian', 'janice', 'dali', 'aditya'],
            'Project Team'    => ['janice', 'dali', 'patricia', 'jesslyn', 'made', 'alif', 'metta'],
        ];

        foreach ($grant as $role => $keys) {
            if (! isset($roles[$role])) {
                continue;
            }
            foreach ($keys as $key) {
                $row = ['role_id' => $roles[$role], 'model_type' => 'App\\Models\\User', 'model_id' => $this->u[$key]];
                if (! $db->table('model_has_roles')->where($row)->exists()) {
                    $db->table('model_has_roles')->insert($row);
                }
            }
        }
    }

    /* ---- Committee assignment ---- */

    private function committee(int $buId, int $deptId): void
    {
        $db  = DB::connection('mysql');
        $now = now();

        $rows = [
            ['idea', null, null, 1, 'rolles'],
            ['idea', null, null, 2, 'metta'],
        ];
        foreach (['project_proposal', 'budget_change'] as $type) {
            $rows[] = [$type, 0, 999999999999999, 2, 'metta'];
        }
        foreach (['project_completion', 'team_change', 'plan_indicator_change'] as $type) {
            $rows[] = [$type, null, null, 2, 'metta'];
        }

        foreach ($rows as [$type, $min, $max, $layer, $who]) {
            $db->table('committee_assignments')->updateOrInsert(
                [
                    'approval_type' => $type, 'business_unit_id' => $buId, 'department_id' => $deptId,
                    'budget_min' => $min, 'budget_max' => $max, 'layer' => $layer,
                ],
                ['user_id' => $this->u[$who], 'created_at' => $now, 'updated_at' => $now],
            );
        }
    }

    /* ---- Ideas ---- */

    private function ideaDefs(): array
    {
        return [
            [
                'idea_id' => 'I-CORP-20261020-00001', 'by' => 'fredian', 'days_ago' => 51, 'status' => 'approved', 'layer' => 2,
                'name' => 'Automated SLA Reminder for Pending Approvals',
                'problem' => 'Approvals in TMS often sit untouched for weeks because approvers are never reminded.',
                'description' => 'Send scheduled email reminders to the current approver when an item nears or passes its SLA, using the existing SLA settings and email notification templates.',
                'outcome' => 'Average approval lead time drops below 5 working days.',
                'approvals' => [[1, 'rolles', 'approve', 'Good initiative, aligned with our SLA targets.'], [2, 'metta', 'approve', 'Approved. Please coordinate with the Darwinbox team for email.']],
            ],
            [
                'idea_id' => 'I-CORP-20261023-00001', 'by' => 'janice', 'days_ago' => 48, 'status' => 'approved', 'layer' => 2,
                'name' => 'Digital Employee Onboarding Checklist',
                'problem' => 'New-hire onboarding is tracked in spreadsheets, so tasks get missed between HC, IT and GA.',
                'description' => 'One onboarding checklist per new hire, with tasks assigned to HC, IT and GA, deadlines, and progress visible to the hiring manager.',
                'outcome' => 'Every new hire has laptop, email and access on day one.',
                'approvals' => [[1, 'rolles', 'approve', 'Approved.'], [2, 'metta', 'approve', 'Proceed, align with GA on asset handover.']],
            ],
            [
                'idea_id' => 'I-CORP-20261002-00001', 'by' => 'metta', 'days_ago' => 69, 'status' => 'approved', 'layer' => 2,
                'name' => 'HCIS Master Data Quality Monitoring',
                'problem' => 'Missing or inconsistent employee master data (unit, manager, job level) breaks downstream approvals.',
                'description' => 'A daily job that scores master data completeness per business unit and lists records that need fixing.',
                'outcome' => 'Master data completeness above 98% for all active employees.',
                'approvals' => [[1, 'rolles', 'approve', 'Very much needed.'], [2, 'metta', 'approve', 'Auto-approved: submitter is the layer committee.']],
            ],
            [
                'idea_id' => 'I-CORP-20261105-00001', 'by' => 'aditya', 'days_ago' => 35, 'status' => 'approved', 'layer' => 2,
                'name' => 'Mobile Leave Request Approval',
                'problem' => 'Managers approving leave on the go have to open the full HCIS web page on a phone.',
                'description' => 'A lightweight mobile view for approving and rejecting leave requests from a notification link.',
                'outcome' => 'Leave approval time under 24 hours.',
                'approvals' => [[1, 'rolles', 'approve', 'OK.'], [2, 'metta', 'approve', 'Approved.']],
            ],
            [
                'idea_id' => 'I-CORP-20261112-00001', 'by' => 'patricia', 'days_ago' => 28, 'status' => 'approved', 'layer' => 2,
                'name' => 'HCIS Design System Refresh',
                'problem' => 'Each HC application uses different colours, buttons and layouts, so users relearn every screen.',
                'description' => 'One shared component library and style guide for all HC internal applications.',
                'outcome' => 'All new HC screens built from the shared library.',
                'approvals' => [[1, 'rolles', 'approve', 'Approved.'], [2, 'metta', 'approve', 'Approved, start with TMS as the pilot.']],
            ],
            [
                'idea_id' => 'I-CORP-20261125-00001', 'by' => 'metta', 'days_ago' => 15, 'status' => 'approved', 'layer' => 2,
                'name' => 'Single Sign-On for HC Internal Apps',
                'problem' => 'Employees keep separate passwords for every HC internal application.',
                'description' => 'Use the Darwinbox SSO handoff as the single login for TMS, COI and TMP.',
                'outcome' => 'One login for all HC internal applications.',
                'approvals' => [[1, 'rolles', 'approve', 'Approved.'], [2, 'metta', 'approve', 'Auto-approved: submitter is the layer committee.']],
            ],
            [
                'idea_id' => 'I-CORP-20261201-00001', 'by' => 'janice', 'days_ago' => 9, 'status' => 'review', 'layer' => 2,
                'name' => 'Employee Self-Service Payslip Archive',
                'problem' => 'Employees ask HC for old payslips by email, which takes up to a week.',
                'description' => 'Let employees download payslips from the last 5 years themselves.',
                'outcome' => 'Payslip requests to HC reduced by 80%.',
                'approvals' => [[1, 'rolles', 'approve', 'Approved at L1, please check with Payroll on data retention.']],
            ],
            [
                'idea_id' => 'I-CORP-20261204-00001', 'by' => 'fredian', 'days_ago' => 6, 'status' => 'submitted', 'layer' => 1,
                'name' => 'Real-time Attendance Monitoring Dashboard',
                'problem' => 'Unit heads only see attendance at month end, too late to act on absenteeism.',
                'description' => 'A dashboard showing daily attendance, late arrivals and leave per unit, refreshed every hour.',
                'outcome' => 'Unit heads act on attendance issues within the same week.',
                'approvals' => [],
            ],
            [
                'idea_id' => 'I-CORP-20261208-00001', 'by' => 'made', 'days_ago' => 2, 'status' => 'submitted', 'layer' => 1,
                'name' => 'Automated Org Chart Export',
                'problem' => 'Org charts are drawn by hand in PowerPoint and are outdated within weeks.',
                'description' => 'Generate an org chart per business unit straight from the HCIS hierarchy.',
                'outcome' => 'Org charts always match HCIS.',
                'approvals' => [],
            ],
            [
                'idea_id' => 'I-CORP-20261110-00001', 'by' => 'janice', 'days_ago' => 30, 'status' => 'rejected', 'layer' => 1,
                'name' => 'HR FAQ Chatbot on WhatsApp',
                'problem' => 'HC receives the same policy questions repeatedly through personal WhatsApp.',
                'description' => 'A WhatsApp chatbot answering common HR policy questions.',
                'outcome' => 'Fewer repetitive questions to HC staff.',
                'feedback' => 'Not now: WhatsApp Business API cost is not budgeted for 2026. Please resubmit next year.',
                'approvals' => [[1, 'rolles', 'reject', 'Not now: WhatsApp Business API cost is not budgeted for 2026. Please resubmit next year.']],
            ],
            [
                'idea_id' => 'I-CORP-20261209-00001', 'by' => 'fredian', 'days_ago' => 1, 'status' => 'draft', 'layer' => 1,
                'name' => 'Bulk Import for Implementation Plan',
                'problem' => 'Leaders retype long implementation plans row by row.',
                'description' => null,
                'outcome' => null,
                'approvals' => [],
            ],
        ];
    }

    private function ideas(int $buId, int $deptId): void
    {
        $db = DB::connection('mysql');

        foreach ($this->ideaDefs() as $d) {
            $at = $this->today->copy()->subDays($d['days_ago'])->setTime(9, 15);

            $id = $db->table('ideas')->insertGetId([
                'user_id' => $this->u[$d['by']],
                'idea_id' => $d['idea_id'],
                'idea_name' => $d['name'],
                'problem' => $d['problem'],
                'description' => $d['description'],
                'expected_outcome' => $d['outcome'],
                'business_unit_id' => $buId,
                'business_unit_name' => self::BU,
                'company_name' => $this->company[$d['by']],
                'location_name' => self::LOC,
                'department_id' => $deptId,
                'department_name' => self::DEPT,
                'status' => $d['status'],
                'current_layer' => $d['layer'],
                'feedback' => $d['feedback'] ?? null,
                'created_at' => $at,
                'modified_at' => $at->copy()->addDays(count($d['approvals']) * 2),
            ]);

            foreach ($d['approvals'] as $i => [$layer, $who, $decision, $note]) {
                $when = $at->copy()->addDays(($i + 1) * 2)->setTime(14, 0);
                $db->table('idea_approvals')->insert([
                    'idea_id' => $id, 'layer' => $layer, 'user_id' => $this->u[$who],
                    'decision' => $decision, 'note' => $note, 'created_at' => $when, 'updated_at' => $when,
                ]);
            }
        }
    }

    /* ---- Projects ---- */

    private function projectDefs(): array
    {
        return [
            // Fredian memimpin project yang sedang berjalan.
            [
                'project_id' => 'P-CORP-20261026-QCP-00001', 'idea' => 'I-CORP-20261020-00001', 'cat' => 'QCP',
                'status' => 'ongoing', 'layer' => 2, 'created_days_ago' => 45,
                'name' => 'Automated SLA Reminder', 'leader' => 'fredian', 'sponsor' => 'rolles',
                'members' => [['janice', 'Business Analyst'], ['dali', 'Backend Developer'], ['patricia', 'UI/UX Designer']],
                'statuses' => [[45, null, 'draft'], [38, 'draft', 'submitted'], [36, 'submitted', 'committee_review'], [33, 'committee_review', 'approved'], [20, 'approved', 'ongoing']],
                'approvals' => [[36, 1, 'rolles', 'Approved as sponsor.'], [33, 2, 'metta', 'Proposal approved.']],
                'plans' => [
                    ['Requirement gathering with approvers', -40, -33, -40, -32],
                    ['Design email templates and reminder rules', -30, -21, -30, -20],
                    ['Build scheduler and reminder job', -20, 5, -20, null],
                    ['UAT with HC Business Partners', 6, 15, null, null],
                    ['Go-live and monitoring', 16, 25, null, null],
                ],
                'indicators' => [
                    ['Approval lead time', 'Average days from submit to final approval', 12, 5, null, 'Days', 60, 'Lower Better'],
                    ['Overdue approvals', 'Items past SLA at month end', 35, 5, null, 'Items', 40, 'Lower Better'],
                ],
                'budgets' => [
                    ['SMTP relay service (12 months)', 12, 'Month', 750000],
                    ['UAT session consumption', 2, 'Session', 1500000],
                ],
            ],
            // Janice memimpin project yang menunggu committee L2 (Metta).
            [
                'project_id' => 'P-CORP-20261028-QCC-00001', 'idea' => 'I-CORP-20261023-00001', 'cat' => 'QCC',
                'status' => 'committee_review', 'layer' => 2, 'created_days_ago' => 43,
                'name' => 'Digital Onboarding Checklist', 'leader' => 'janice', 'sponsor' => 'rolles',
                'members' => [['fredian', 'Backend Developer'], ['jesslyn', 'Mobile Developer'], ['alif', 'Business Analyst']],
                'statuses' => [[43, null, 'draft'], [6, 'draft', 'submitted'], [4, 'submitted', 'committee_review']],
                'approvals' => [[4, 1, 'rolles', 'Approved, please make sure GA is involved in UAT.']],
                'plans' => [
                    ['Map current onboarding process with HC, IT, GA', 10, 20, null, null],
                    ['Build checklist module', 21, 50, null, null],
                    ['Pilot with Corporate new hires', 51, 70, null, null],
                ],
                'indicators' => [
                    ['Day-one readiness', 'New hires with laptop, email and access on day one', 60, 100, null, '%', 70, 'Higher Better'],
                    ['Onboarding satisfaction', 'New-hire survey score', 3.2, 4.5, null, 'Score', 30, 'Higher Better'],
                ],
                'budgets' => [
                    ['Push notification service', 12, 'Month', 500000],
                    ['Pilot training material', 1, 'Lot', 2500000],
                ],
            ],
            // Dali memimpin project yang sudah selesai; Metta anggota tim.
            [
                'project_id' => 'P-CORP-20261006-QCP-00001', 'idea' => 'I-CORP-20261002-00001', 'cat' => 'QCP',
                'status' => 'completed', 'layer' => 2, 'created_days_ago' => 65,
                'name' => 'Master Data Quality Monitoring', 'leader' => 'dali', 'sponsor' => 'rolles',
                'members' => [['metta', 'Product Owner'], ['made', 'Fullstack Developer']],
                'statuses' => [[65, null, 'draft'], [60, 'draft', 'submitted'], [59, 'submitted', 'committee_review'], [57, 'committee_review', 'approved'], [55, 'approved', 'ongoing'], [12, 'ongoing', 'completion_review'], [8, 'completion_review', 'completed']],
                'approvals' => [[59, 1, 'rolles', 'Approved.'], [57, 2, 'metta', 'Approved.'], [10, 1, 'rolles', 'Completion accepted.'], [8, 2, 'metta', 'Targets met, project closed.']],
                'plans' => [
                    ['Define data quality rules', -55, -48, -55, -47],
                    ['Build daily scoring job', -46, -30, -46, -28],
                    ['Dashboard per business unit', -29, -15, -27, -14],
                ],
                'indicators' => [
                    ['Master data completeness', 'Active employees with complete unit, manager and job level', 91, 98, 98.6, '%', 100, 'Higher Better'],
                ],
                'budgets' => [
                    ['Server resource upgrade', 1, 'Lot', 4000000, 1, 3800000],
                ],
            ],
            // Aditya memimpin project yang menunggu keputusan Sponsor (Rolles).
            [
                'project_id' => 'P-CORP-20261110-SS-00001', 'idea' => 'I-CORP-20261105-00001', 'cat' => 'SS',
                'status' => 'submitted', 'layer' => 1, 'created_days_ago' => 30,
                'name' => 'Mobile Leave Approval', 'leader' => 'aditya', 'sponsor' => 'rolles',
                'members' => [['jesslyn', 'Mobile Developer'], ['fredian', 'Backend Developer']],
                'statuses' => [[30, null, 'draft'], [3, 'draft', 'submitted']],
                'approvals' => [],
                'plans' => [
                    ['API for leave approval', 7, 20, null, null],
                    ['Mobile approval screen', 14, 30, null, null],
                ],
                'indicators' => [
                    ['Leave approval time', 'Hours from request to decision', 72, 24, null, 'Hours', 100, 'Lower Better'],
                ],
                'budgets' => [],
            ],
            // Fredian memimpin proposal yang masih disusun (draft).
            [
                'project_id' => 'P-CORP-20261116-QCC-00001', 'idea' => 'I-CORP-20261112-00001', 'cat' => 'QCC',
                'status' => 'draft', 'layer' => 1, 'created_days_ago' => 24,
                'name' => 'HCIS Design System Refresh', 'leader' => 'fredian', 'sponsor' => 'rolles',
                'members' => [['patricia', 'UI/UX Designer'], ['janice', 'Business Analyst']],
                'statuses' => [[24, null, 'draft']],
                'approvals' => [],
                'plans' => [
                    ['Audit existing HC application screens', 5, 15, null, null],
                ],
                'indicators' => [],
                'budgets' => [],
            ],
        ];
    }

    private function projects(): void
    {
        $db   = DB::connection('mysql');
        $cats = $db->table('project_categories')->pluck('id', 'code');

        foreach ($this->projectDefs() as $d) {
            $created = $this->today->copy()->subDays($d['created_days_ago'])->setTime(10, 0);
            $idea    = $db->table('ideas')->where('idea_id', $d['idea'])->first();

            $pid = $db->table('projects')->insertGetId([
                'project_id' => $d['project_id'],
                'idea_id' => $d['idea'],
                'project_name' => $d['name'],
                'project_scope' => self::DEPT . ' — ' . self::BU,
                'expected_outcome' => $idea->expected_outcome,
                'project_summary' => $idea->description,
                'project_category' => $d['cat'],
                'project_category_id' => $cats[$d['cat']] ?? null,
                'status' => $d['status'],
                'is_shell_draft' => false,
                'current_layer' => $d['layer'],
                'project_sponsor_id' => $this->u[$d['sponsor']],
                'project_leader_id' => $this->u[$d['leader']],
                'created_at' => $created,
                'updated_at' => $this->today->copy()->subDays(min(array_column($d['statuses'], 0)))->setTime(11, 0),
            ]);

            foreach ($d['members'] as [$who, $role]) {
                $db->table('project_members')->insert([
                    'project_id' => $pid, 'user_id' => $this->u[$who], 'role' => $role,
                    'joined_at' => $created->toDateString(), 'is_active' => true,
                    'created_at' => $created, 'updated_at' => $created,
                ]);
            }

            foreach ($d['statuses'] as [$ago, $old, $new]) {
                $by = in_array($new, ['approved', 'committee_review', 'completed'], true) ? 'metta' : $d['leader'];
                $db->table('project_status_logs')->insert([
                    'project_id' => $pid, 'old_status' => $old, 'new_status' => $new,
                    'changed_by' => $this->u[$by],
                    'remarks' => $old === null ? 'Project shell created' : null,
                    'created_at' => $this->today->copy()->subDays($ago)->setTime(11, 0),
                ]);
            }

            foreach ($d['approvals'] as [$ago, $layer, $who, $note]) {
                $when = $this->today->copy()->subDays($ago)->setTime(15, 30);
                $db->table('project_approvals')->insert([
                    'project_id' => $pid, 'layer' => $layer, 'user_id' => $this->u[$who],
                    'decision' => 'approve', 'note' => $note, 'created_at' => $when, 'updated_at' => $when,
                ]);
            }

            $team = array_merge([$d['leader']], array_column($d['members'], 0));
            foreach ($d['plans'] as $i => [$activity, $ps, $pe, $as, $ae]) {
                $db->table('implementation_plans')->insert([
                    'project_id' => $pid, 'activity' => $activity, 'sequence_no' => $i + 1,
                    'planning_start' => $this->day($ps), 'planning_end' => $this->day($pe),
                    'actual_start' => $this->day($as), 'actual_end' => $this->day($ae),
                    'pic_user_ids' => json_encode([$this->u[$team[$i % count($team)]]]),
                    'created_at' => $created, 'updated_at' => $created,
                ]);
            }

            foreach ($d['indicators'] as $i => [$name, $desc, $base, $target, $actual, $uom, $weight, $type]) {
                $db->table('implementation_indicators')->insert([
                    'project_id' => $pid, 'indicator' => $name, 'description' => $desc,
                    'baseline' => $base, 'achievement_value' => $target, 'achievement' => $actual,
                    'uom' => $uom, 'weightage' => $weight, 'type' => $type, 'sort_order' => $i + 1,
                    'created_at' => $created, 'updated_at' => $created,
                ]);
            }

            foreach ($d['budgets'] as $b) {
                [$item, $qty, $uom, $price] = $b;
                $aQty   = $b[4] ?? null;
                $aPrice = $b[5] ?? null;
                $db->table('project_budgets')->insert([
                    'project_id' => $pid, 'item' => $item, 'qty' => $qty, 'uom' => $uom, 'unit_price' => $price,
                    'actual_qty' => $aQty, 'actual_price' => $aPrice,
                    'actual_cost' => $aQty !== null ? $aQty * $aPrice : null,
                    'created_at' => $created, 'updated_at' => $created,
                ]);
            }
        }
    }

    private function day(?int $offset): ?string
    {
        return $offset === null ? null : $this->today->copy()->addDays($offset)->toDateString();
    }
}
