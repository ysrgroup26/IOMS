<?php

namespace App\Services;

use App\Models\ApprovalFlow;
use App\Models\ApprovalFlowVersion;
use App\Models\Company;
use App\Models\PermitToWork;
use App\Models\Position;
use App\Models\PtwWorkflowSetting;
use App\Models\User;
use App\Services\Approvals\ApprovalFlowValidator;
use Illuminate\Support\Collection;

/**
 * v2.127.0 -- THE TWO GATES ON A PERMIT, AND WHO HOLDS THEM.
 *
 * A Permit to Work now passes through two decisions by two different
 * people: HSE VERIFIES that the work is safe to authorise, and an approver
 * APPROVES it. Only then may it become ACTIVE.
 *
 * Every question about those gates is answered here, and only here:
 *
 *   - may this person verify / approve this permit?
 *   - who should be told that a permit is waiting for them?
 *   - what happens for a company that has configured nothing?
 *
 * ONE SOURCE, ASKED BY BOTH SIDES. The controller gates the write with
 * `canVerify()` / `canApprove()`, and the page decides whether to OFFER
 * the button with the same two methods, shared as props. That is ADR 061's
 * rule: anything that offers an action asks the same question the gate
 * that would refuse it asks, from the same source. A Verify button that
 * answers 403 reads to the person as a broken account.
 *
 * AND THE NOTIFICATION ASKS IT TOO. The recipients of each stage are
 * derived from the same configuration as the authority, so the person who
 * is asked to act is always somebody who may act. Telling a manager to
 * verify a permit they cannot verify is the same defect wearing a
 * different hat.
 */
class PtwWorkflowService
{
    public const STAGE_VERIFY = 'verify';

    public const STAGE_APPROVE = 'approve';

    /**
     * What a company that has configured nothing gets.
     *
     * NOT an empty list. An empty configuration would mean "nobody may
     * approve anything", which would silently stop every yard that has not
     * yet visited Settings -- an upgrade that breaks working installations
     * is worse than one that defers a feature.
     *
     * So the defaults reproduce the behaviour PTW had before this release:
     * verification by whoever could already approve a permit
     * (`canManageHse()` = super_admin + hse), and final approval by the
     * product's existing approver list (`config('workflow.approvers')` =
     * super_admin + manager), which is the same list Material Request has
     * used since v1.6.9.1.
     *
     * @return array{verify_roles: list<string>, approve_roles: list<string>}
     */
    public function defaults(): array
    {
        return [
            'verify_roles' => [User::ROLE_SUPER_ADMIN, User::ROLE_HSE],
            'approve_roles' => array_values(array_unique(
                array_merge([User::ROLE_SUPER_ADMIN], config('workflow.approvers', []))
            )),
        ];
    }

    /**
     * The configuration in force for a company, stored or defaulted.
     *
     * Read through the global scope deliberately: a caller handing in
     * another tenant's company id gets nothing back and therefore gets the
     * defaults, never that tenant's routing.
     *
     * @return array{verify_roles: list<string>, verify_user_ids: list<int>, verify_title: ?string, approve_roles: list<string>, approve_user_ids: list<int>, approve_title: ?string, configured: bool}
     */
    public function settingsFor(?int $companyId): array
    {
        $defaults = $this->defaults();

        $row = $companyId === null
            ? null
            : PtwWorkflowSetting::where('company_id', $companyId)->first();

        if ($row === null) {
            return [
                'verify_roles' => $defaults['verify_roles'],
                'verify_user_ids' => [],
                'verify_title' => null,
                'approve_roles' => $defaults['approve_roles'],
                'approve_user_ids' => [],
                'approve_title' => null,
                'configured' => false,
            ];
        }

        /*
         * A stage the company left entirely empty falls back to the
         * default rather than locking itself out. Saving a row for ONE
         * stage must not silently disable the other -- which is what a
         * bare `?? []` here would do.
         */
        $verifyRoles = array_values(array_filter((array) ($row->verify_roles ?? [])));
        $verifyUsers = array_values(array_filter(array_map('intval', (array) ($row->verify_user_ids ?? []))));
        $approveRoles = array_values(array_filter((array) ($row->approve_roles ?? [])));
        $approveUsers = array_values(array_filter(array_map('intval', (array) ($row->approve_user_ids ?? []))));

        return [
            'verify_roles' => ($verifyRoles === [] && $verifyUsers === []) ? $defaults['verify_roles'] : $verifyRoles,
            'verify_user_ids' => $verifyUsers,
            'verify_title' => $this->cleanTitle($row->verify_title),
            'approve_roles' => ($approveRoles === [] && $approveUsers === []) ? $defaults['approve_roles'] : $approveRoles,
            'approve_user_ids' => $approveUsers,
            'approve_title' => $this->cleanTitle($row->approve_title),
            'configured' => true,
        ];
    }

    /**
     * May this person perform this stage on this permit?
     *
     * Three things must all be true, and the FIRST is the one most easily
     * forgotten: the permit must belong to a company this user's tenant
     * owns. A role check alone would let an HSE officer at one customer
     * verify another customer's permit, because `hse` is a role every
     * tenant has.
     */
    public function canAct(User $user, PermitToWork $permit, string $stage): bool
    {
        if (! $this->sharesTenantWith($user, $permit)) {
            return false;
        }

        $settings = $this->settingsFor($permit->company_id);

        $roles = $stage === self::STAGE_VERIFY ? $settings['verify_roles'] : $settings['approve_roles'];
        $userIds = $stage === self::STAGE_VERIFY ? $settings['verify_user_ids'] : $settings['approve_user_ids'];

        /*
         * The UNION of the two, which is what makes "roles or named
         * people" a usable configuration: a company may name a role, name
         * individuals, or both. A named individual does NOT need to hold
         * the role -- naming somebody is the company saying so explicitly,
         * and requiring both would make the user list decorative.
         */
        return in_array($user->role, $roles, true) || in_array((int) $user->id, $userIds, true);
    }

    public function canVerify(User $user, PermitToWork $permit): bool
    {
        return $this->canAct($user, $permit, self::STAGE_VERIFY);
    }

    public function canApprove(User $user, PermitToWork $permit): bool
    {
        return $this->canAct($user, $permit, self::STAGE_APPROVE);
    }

    /**
     * Who should be told that a permit is waiting at this stage.
     *
     * Derived from the SAME configuration as the authority, so a
     * notification can never ask somebody for a decision they are not
     * allowed to make.
     *
     * Scoped to the permit's own TENANT, not to its company: a yard's
     * permits are routinely approved by a manager who sits at head office
     * and belongs to no single operating unit, and scoping recipients to
     * `company_id` would silently exclude exactly that person. Tenant is
     * the real boundary, and `User`'s own global scope enforces it.
     *
     * @return Collection<int, User>
     */
    public function recipientsFor(PermitToWork $permit, string $stage): Collection
    {
        $settings = $this->settingsFor($permit->company_id);

        $roles = $stage === self::STAGE_VERIFY ? $settings['verify_roles'] : $settings['approve_roles'];
        $userIds = $stage === self::STAGE_VERIFY ? $settings['verify_user_ids'] : $settings['approve_user_ids'];

        $tenantId = $this->tenantIdOf($permit);

        if ($tenantId === null) {
            return collect();
        }

        return User::withoutGlobalScopes()
            ->where('tenant_id', $tenantId)
            ->where('is_active', true)
            /*
             * A My Work account is a field login (ADR 062). It may RAISE a
             * permit; it does not sign one, and `RestrictMyWorkUser`
             * refuses it the pages an approval decision is made on. Telling
             * it to go and approve something would be an offer the server
             * answers 403 for.
             */
            ->where('user_type', '!=', User::TYPE_MY_WORK)
            ->where(function ($query) use ($roles, $userIds) {
                $query->whereIn('role', $roles ?: ['__none__']);

                if ($userIds !== []) {
                    $query->orWhereIn('id', $userIds);
                }
            })
            ->get();
    }

    /** The stage a permit is currently waiting at, or null when it waits for nobody. */
    public function pendingStage(PermitToWork $permit): ?string
    {
        return match ($permit->status) {
            PermitToWork::STATUS_SUBMITTED => self::STAGE_VERIFY,
            PermitToWork::STATUS_VERIFIED => self::STAGE_APPROVE,
            default => null,
        };
    }

    /**
     * v2.128.0 -- THE JOB TITLE THIS COMPANY FILES THIS STAGE UNDER.
     *
     * A ROLE decides who may press the button. A TITLE is what the seal on
     * the paper says, and the two are different kinds of fact: "hse" is an
     * IOMS permission, "HSE Officer" is a job somebody holds. Printing the
     * first where the second belongs is what produced a VERIFIED seal
     * reading `HSE`, and it is what this configuration replaces.
     *
     * Null when the company has configured none -- callers then fall back
     * to the signer's own position and, failing that, print no title line.
     * Never a role, and never an invented word.
     */
    public function stageTitle(?int $companyId, string $stage): ?string
    {
        $settings = $this->settingsFor($companyId);

        return $stage === self::STAGE_VERIFY ? $settings['verify_title'] : $settings['approve_title'];
    }

    /**
     * The title to FILE with an action that is being performed right now.
     *
     * The signer's own position first, because a position is a configured
     * job title too and it is the more specific one -- it says what THIS
     * person is, not what whoever signs this stage is usually called. The
     * company's stage title second, for an account with no Employee record
     * behind it (an administrator, a head-office approver), which is the
     * case that was printing a system role.
     *
     * Snapshotted by the caller into the activity row, so that re-wording
     * the configuration afterwards cannot rewrite a permit already filed.
     */
    public function titleForActor(User $user, ?int $companyId, string $stage): ?string
    {
        $position = $this->cleanTitle($user->employee?->position?->name);

        return $position ?? $this->stageTitle($companyId, $stage);
    }

    /** Trim to null: a column holding '' is not a configured title. */
    private function cleanTitle(?string $value): ?string
    {
        $value = trim((string) $value);

        return $value === '' ? null : $value;
    }

    /**
     * The roles a company may choose from, for the Settings UI.
     *
     * Deliberately excludes the platform roles: `platform_admin` and
     * `account` are not operational staff and must never appear as an
     * approver a customer can pick.
     *
     * @return array<string, string> role => label
     */
    public function assignableRoles(): array
    {
        return [
            User::ROLE_SUPER_ADMIN => 'Super Admin',
            User::ROLE_HSE => 'HSE',
            User::ROLE_MANAGER => 'Manager',
            User::ROLE_HRD => 'HRD',
            User::ROLE_WAREHOUSE => 'Warehouse',
        ];
    }

    private function sharesTenantWith(User $user, PermitToWork $permit): bool
    {
        $tenantId = $this->tenantIdOf($permit);

        return $tenantId !== null && (int) $user->tenant_id === $tenantId;
    }

    /** The tenant a permit belongs to, through its operating unit. */
    private function tenantIdOf(PermitToWork $permit): ?int
    {
        $companyId = $permit->company_id;

        if ($companyId === null) {
            return null;
        }

        $tenantId = Company::withoutGlobalScopes()->whereKey($companyId)->value('tenant_id');

        return $tenantId === null ? null : (int) $tenantId;
    }

    // ------------------------------------------------------------------
    // v2.141.0 -- THE PERMIT ON THE COMPANY'S OWN APPROVAL FLOW (A8, A8b)
    //
    // Created -> Approval 1..N -> Final Verification -> (ready) -> Active.
    // Chosen per operating unit (`ptw_workflow_settings.approval_mode`),
    // 'legacy' by default: the gates above keep running every permit until
    // a company switches, and a permit already submitted keeps the route it
    // was submitted on either way.
    // ------------------------------------------------------------------

    public const MODE_LEGACY = 'legacy';

    public const MODE_FLOW = 'flow';

    public function modeFor(?int $companyId): string
    {
        if ($companyId === null) {
            return self::MODE_LEGACY;
        }

        $mode = PtwWorkflowSetting::where('company_id', $companyId)->value('approval_mode');

        return $mode === self::MODE_FLOW ? self::MODE_FLOW : self::MODE_LEGACY;
    }

    /**
     * Whether THIS permit runs on a flow: a permit already in a flow stays
     * on it even if the company switched back, and one submitted under the
     * gates stays on the gates.
     */
    public function usesApprovalFlow(PermitToWork $permit): bool
    {
        if ($permit->exists && $permit->approvals()->exists()) {
            return true;
        }

        if (in_array($permit->status, [PermitToWork::STATUS_DRAFT, PermitToWork::STATUS_REJECTED], true) || ! $permit->exists) {
            return $this->modeFor($permit->company_id) === self::MODE_FLOW;
        }

        return false;
    }

    public function flowFor(PermitToWork $permit): ?ApprovalFlow
    {
        return app(ApprovalFlowResolver::class)->resolve(ApprovalFlowValidator::PTW_MODULE, $permit);
    }

    /**
     * Why this person may not submit this permit on the flow now, or null.
     * Asked BEFORE the permit is created or re-submitted, so a permit that
     * nobody could verify is never charged for or sent on its way.
     */
    public function submissionProblem(PermitToWork $permit, User $requester): ?string
    {
        $flow = $this->flowFor($permit);
        if (! $flow) {
            return 'Belum ada Approval Flow PTW yang aktif untuk unit operasi ini. Silakan hubungi admin IOMS di perusahaan Anda untuk mengaturnya.';
        }

        $version = ApprovalFlowVersion::currentFor($flow);
        $errors = app(ApprovalFlowValidator::class)->errors(ApprovalFlowValidator::PTW_MODULE, $version->steps ?? [], $flow->tenant_id);
        if ($errors !== []) {
            return 'Approval Flow PTW perusahaan belum lengkap: '.$errors[0];
        }

        if (app(ApprovalEngine::class)->eligibleFinalVerifiers($permit, $version, $requester->id)->isEmpty()) {
            return 'Belum ada Final Verifier yang dapat dipilih untuk PTW Anda. Final Verifier tidak boleh pemohon atau pihak yang telah menyetujui pada tahap sebelumnya. Silakan hubungi admin IOMS di perusahaan Anda.';
        }

        return null;
    }

    public function startFlow(PermitToWork $permit, User $requester): void
    {
        app(ApprovalEngine::class)->start($permit, $requester);
    }

    /**
     * The flow as the permit page shows it: every stage of the version the
     * permit runs on, who it names, what was decided, and what -- if
     * anything -- THIS person can decide now.
     */
    public function flowProgress(PermitToWork $permit, User $viewer): ?array
    {
        $approvals = $permit->approvals()->orderBy('id')->get();
        $approvals->each->setRelation('approvable', $permit);
        if ($approvals->isEmpty()) {
            return null;
        }

        // The latest submission is the run that matters.
        $runStart = $approvals->where('step_number', 1)->max('id');
        $run = $approvals->filter(fn ($a) => $a->id >= $runStart)->values();
        $versionId = $run->first()->approval_flow_version_id;
        $version = $versionId ? ApprovalFlowVersion::withoutGlobalScopes()->find($versionId) : null;
        if (! $version) {
            return null;
        }

        $engine = app(ApprovalEngine::class);
        $actionable = $run->first(fn ($a) => $a->status === 'pending' && $engine->authorize($a, $viewer));
        $positions = Position::query()->pluck('name', 'id');
        $users = User::query()->whereIn('id', $version->stepModels()->pluck('approver_user_id')->filter())->pluck('name', 'id');
        $roles = $this->assignableRoles();

        $stages = $version->stepModels()->groupBy('step_number')->sortKeys()->map(function ($rows, $number) use ($run, $positions, $users, $roles) {
            $decisions = $run->where('step_number', (int) $number);
            $state = match (true) {
                $decisions->contains('status', 'rejected') => 'rejected',
                $decisions->isNotEmpty() && $decisions->every(fn ($a) => $a->status === 'approved') => 'done',
                $decisions->contains('status', 'pending') => 'current',
                $decisions->contains('status', 'approved') => 'done',
                default => 'waiting',
            };

            return [
                'step_number' => (int) $number,
                'kind' => $rows->first()->kind ?: 'approval',
                'mode' => $rows->first()->mode,
                'state' => $state,
                'approvers' => $rows->map(fn ($row) => match (true) {
                    (bool) $row->approver_user_id => $users[$row->approver_user_id] ?? 'Pengguna',
                    (bool) $row->approver_position_id => 'Posisi: '.($positions[$row->approver_position_id] ?? '-'),
                    default => 'Role: '.($roles[$row->approver_role] ?? $row->approver_role),
                })->values()->all(),
                // Only real decisions: a `skipped` row (P4) was never decided.
                'decisions' => $decisions->whereIn('status', ['approved', 'rejected'])->map(fn ($a) => [
                    'by' => $a->approver_name,
                    'status' => $a->status,
                    'at' => $a->decided_at?->toIso8601String(),
                    'comments' => $a->comments,
                ])->values()->all(),
            ];
        })->values()->all();

        // v2.141.0 -- what happens after the Final Verification (ADR 083).
        $activation = match (true) {
            $permit->status === PermitToWork::STATUS_APPROVED && $permit->start_datetime?->isFuture() => ['state' => 'scheduled', 'at' => $permit->start_datetime->toIso8601String()],
            $permit->status === PermitToWork::STATUS_APPROVED && $permit->end_datetime?->isPast() => ['state' => 'window_passed', 'at' => $permit->end_datetime->toIso8601String()],
            $permit->status === PermitToWork::STATUS_APPROVED => ['state' => 'due', 'at' => $permit->start_datetime?->toIso8601String()],
            $permit->status === PermitToWork::STATUS_ACTIVE => ['state' => 'active', 'at' => null],
            default => null,
        };

        return [
            'version' => $version->version,
            'activation' => $activation,
            'stages' => $stages,
            'actionable' => $actionable ? ['id' => $actionable->id, 'status' => 'pending', 'step_number' => $actionable->step_number] : null,
        ];
    }
}
