<?php

namespace App\Http\Controllers\Admin;

use App\Enums\UserLevel;
use App\Enums\UserStatus;
use App\Http\Controllers\Controller;
use App\Models\Block;
use App\Models\Cluster;
use App\Models\District;
use App\Models\MasterValue;
use App\Models\Permission;
use App\Models\State;
use App\Models\User;
use App\Models\UserJurisdiction;
use App\Services\AreaOfficerGuard;
use App\Services\AuditLogger;
use App\Services\JurisdictionService;
use App\Services\PermissionService;
use App\Support\DesignationMaster;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Illuminate\Validation\Rule;

/** User management (PRD 6.1). */
class UserController extends Controller
{
    public function __construct(private JurisdictionService $j, private AreaOfficerGuard $guard) {}

    public function index(Request $request)
    {
        $f = $request->only(['q', 'level', 'status', 'district_id', 'block_id']);

        // V16: a District Programmer lists the Block / Cluster officers of their district, a Block MIS the Cluster officers of their block
        $users = $this->j->managedUsers($request->user())
            ->with(['designation', 'currentJurisdiction.district', 'currentJurisdiction.block', 'currentJurisdiction.cluster', 'currentJurisdiction.state',
                'vskDistricts:districts.id,districts.name,districts.code']) // 09-12-2026: a VSK user's districts (one or more)
            ->when($f['q'] ?? null, fn ($q, $s) => $q->where(fn ($w) => $w->where('name', 'like', "%$s%")->orWhere('mobile', 'like', "%$s%")->orWhere('employee_id', 'like', "%$s%")))
            ->when($f['level'] ?? null, fn ($q, $v) => $q->where('level', $v))
            ->when($f['status'] ?? null, fn ($q, $v) => $q->where('status', $v))
            ->when($f['district_id'] ?? null, fn ($q, $v) => $q->where(fn ($x) => $x->whereHas('currentJurisdiction', fn ($w) => $w->where('district_id', $v))
                ->orWhereHas('vskDistricts', fn ($w) => $w->where('districts.id', $v)))) // 09-12-2026: also VSK users covering it
            ->when($f['block_id'] ?? null, fn ($q, $v) => $q->whereHas('currentJurisdiction', fn ($w) => $w->where('block_id', $v)))
            ->orderBy('name')
            ->paginate(config('inspection.per_page'))->withQueryString();

        return view('admin.users.index', [
            'users' => $users,
            'filters' => $f,
            'districts' => District::orderBy('name')->get(),
            // Block filter: blocks of the chosen district, or of the manager's own district
            'blocks' => ($districtId = ($f['district_id'] ?? null) ?: $this->j->current($request->user())?->district_id)
                ? Block::where('district_id', $districtId)->orderBy('name')->get()
                : collect(),
            'levels' => [...UserLevel::registrable(), UserLevel::Vsk], // 09-12-2026: VSK users are created by the State Admin
            'statuses' => UserStatus::cases(),
        ]);
    }

    public function show(Request $request, User $user)
    {
        $this->authorizeManage($request->user(), $user);
        $user->load(['designation', 'directPermissions', 'jurisdictions.state', 'jurisdictions.district', 'jurisdictions.block', 'jurisdictions.cluster', 'registrationRequests.approver']);

        return view('admin.users.show', [
            'user' => $user,
            'designations' => MasterValue::ofType('designation')->get(),
            'otherDesignationId' => MasterValue::idFor('designation', User::OTHER_DESIGNATION),
            'states' => State::orderBy('name')->get(),
            'grantable' => Permission::whereIn('slug', PermissionService::grantableFor($user->level))->get(),
            'inspectionCount' => $user->inspections()->count(),
            // 09-12-2026: a VSK user's districts (edited on this page instead of Transfer)
            'allDistricts' => $user->level === UserLevel::Vsk ? District::query()->where('is_active', true)->orderBy('name')->get(['id', 'name', 'code']) : collect(),
            'vskDistrictIds' => $user->vskDistrictIds(),
            // 16-12-2026 (round 59): a CRCC's extra clusters (vacant clusters of the district), added by the State Admin / DP
            'extraClusters' => $user->level === UserLevel::Cluster ? $user->extraClusters()->with('cluster:id,name,code,block_id', 'cluster.block:id,name,code', 'assigner:id,name')->get() : collect(),
            'canExtra' => $canExtra = app(\App\Services\CrccExtraClusters::class)->canManage($request->user(), $user),
            'extraCandidates' => $canExtra ? app(\App\Services\CrccExtraClusters::class)->candidates($user) : collect(),
            'extraHistory' => $user->level === UserLevel::Cluster ? \App\Models\CrccExtraCluster::query()->where('user_id', $user->id)->whereNotNull('end_date')->with('cluster:id,name,code')->latest('end_date')->limit(10)->get() : collect(),
        ]);
    }

    /** Edit name, designation, employee ID: State Admin only. */
    public function update(Request $request, User $user)
    {
        $this->authorizeAdmin($request->user(), $user);
        if (is_string($request->input('email'))) {
            $request->merge(['email' => mb_strtolower(trim($request->input('email'))) ?: null]);
        }
        $data = $request->validate([
            'name' => ['required', 'string', 'min:3', 'max:120', "regex:/^[\pL][\pL\pM .'\-]*$/u"],
            'gender' => ['nullable', Rule::in(array_keys(User::GENDERS))], // Modification V13
            'date_of_birth' => User::dobRules(false), // 27-11-2026
            'designation_id' => [$user->level->isVsk() ? 'nullable' : 'required', Rule::exists('master_values', 'id')->where('type', 'designation')], // 09-12-2026: VSK may have none
            'designation_other' => [Rule::requiredIf(fn () => (int) $request->input('designation_id') === MasterValue::idFor('designation', User::OTHER_DESIGNATION)), 'nullable', 'string', 'max:120', "regex:/^[\pL][\pL\pM .,()\/&'\-]*$/u",
                fn ($a, $v, $fail) => DesignationMaster::isJustOther($v) ? $fail('Please type the actual designation.') : null],
            'employee_id' => ['nullable', 'string', 'max:40', 'regex:/^[A-Za-z0-9\/\-_.]+$/', Rule::unique('users', 'employee_id')->ignore($user->id)],
            'email' => ['nullable', 'email', 'max:150', Rule::unique('users', 'email')->ignore($user->id)],
        ], ['email.unique' => 'This email address is already registered.'] + User::dobMessages());
        if ((int) $data['designation_id'] === MasterValue::idFor('designation', User::OTHER_DESIGNATION)) {
            // 27-11-2026: the typed designation joins the master list (an existing one is reused)
            [$data['designation_id']] = DesignationMaster::resolve($data['designation_other'], $request->user());
        }
        $data['designation_other'] = null;
        // V16: making an officer the District Programmer / Block MIS must not give the area a second one
        $loc = $user->currentJurisdiction()->first()?->only(['district_id', 'block_id', 'cluster_id']) ?? [];
        if (in_array($user->status, [UserStatus::Active, UserStatus::Locked], true)
            && in_array($this->guard->rule($user->level, (int) $data['designation_id']), ['district', 'block'], true)
            && ($holder = $this->guard->holder($user->level, $loc, $user->id, (int) $data['designation_id']))) {
            return back()->with('error', $this->guard->message($holder, $loc, false))->withInput();
        }
        $before = $user->only(array_keys($data));
        $user->update($data);
        AuditLogger::log('user_updated', $user, ['before' => $before, 'after' => $data]);

        return back()->with('success', 'User details updated.');
    }

    /** Activate / deactivate: State Admin only (V16: District Programmers and Block MIS list, approve and reset passwords only). */
    public function toggleStatus(Request $request, User $user)
    {
        $this->authorizeAdmin($request->user(), $user);
        abort_if($user->id === $request->user()->id, 403, 'You cannot change your own status.');
        abort_unless(in_array($user->status, [UserStatus::Active, UserStatus::Inactive, UserStatus::Locked], true), 422);

        $new = $user->status === UserStatus::Inactive ? UserStatus::Active : UserStatus::Inactive;

        // Modification V9: re-activating must not give a cluster a second active officer
        if ($new === UserStatus::Active && ($holder = $this->guard->holderFor($user))) {
            return back()->with('error', $this->guard->message($holder, $user->currentJurisdiction->only(['district_id', 'block_id', 'cluster_id']), false));
        }
        $user->update(['status' => $new, 'failed_login_attempts' => 0, 'locked_until' => null]);
        AuditLogger::log($new === UserStatus::Active ? 'user_activated' : 'user_deactivated', $user);

        return back()->with('success', $user->name.' is now '.$new->label().'.');
    }

    /** Transfer: end the old jurisdiction and assign a new one from a date (PRD 6.1). */
    public function transfer(Request $request, User $user)
    {
        $this->authorizeAdmin($request->user(), $user);
        $level = $user->level;
        $data = $request->validate([
            'state_id' => ['required', 'exists:states,id'],
            'district_id' => [$level->needsDistrict() ? 'required' : 'nullable', 'nullable', 'exists:districts,id'],
            'block_id' => [$level->needsBlock() ? 'required' : 'nullable', 'nullable', 'exists:blocks,id'],
            'cluster_id' => [$level->needsCluster() ? 'required' : 'nullable', 'nullable', 'exists:clusters,id'],
            'effective_date' => ['required', 'date', 'after_or_equal:today'],
        ]);

        // Hierarchy consistency
        if ($level->needsDistrict() && District::find($data['district_id'])?->state_id != $data['state_id']
            || $level->needsBlock() && Block::find($data['block_id'])?->district_id != $data['district_id']
            || $level->needsCluster() && Cluster::find($data['cluster_id'])?->block_id != $data['block_id']) {
            return back()->withErrors(['district_id' => 'The selected locations do not belong together.']);
        }

        // Modification V9: the new cluster must not already have an active officer (V16: nor the new district / block its DP / MIS)
        if (in_array($user->status, [UserStatus::Active, UserStatus::Locked], true)
            && ($holder = $this->guard->holder($level, $data, $user->id, $user->designation_id ? (int) $user->designation_id : null))) {
            return back()->with('error', $this->guard->message($holder, $data, false))->withInput();
        }

        DB::transaction(function () use ($request, $user, $level, $data) {
            $old = $user->currentJurisdiction()->first();
            $old?->update(['end_date' => \Carbon\Carbon::parse($data['effective_date'])->subDay()->max($old->start_date)]);
            UserJurisdiction::create([
                'user_id' => $user->id,
                'state_id' => $data['state_id'],
                'district_id' => $level->needsDistrict() ? $data['district_id'] : null,
                'block_id' => $level->needsBlock() ? $data['block_id'] : null,
                'cluster_id' => $level->needsCluster() ? $data['cluster_id'] : null,
                'start_date' => $data['effective_date'],
                'assigned_by' => $request->user()->id,
            ]);
            AuditLogger::log('user_transferred', $user, ['from' => $old?->only(['district_id', 'block_id', 'cluster_id']), 'to' => $data]);
        });

        return back()->with('success', 'Jurisdiction changed. Past inspections remain with the old jurisdiction.');
    }

    /**
     * 09-12-2026: the districts a VSK user covers (one or more). The current jurisdiction row keeps one of them; when
     * that district is dropped, the row is ended and a new one starts today on the first district of the list (rule 2).
     */
    public function vskDistricts(Request $request, User $user)
    {
        $this->authorizeAdmin($request->user(), $user);
        abort_unless($user->level === UserLevel::Vsk, 404);
        $data = $request->validate([
            'district_ids' => ['required', 'array', 'min:1', 'max:50'],
            'district_ids.*' => ['integer', 'distinct', Rule::exists('districts', 'id')],
        ], ['district_ids.required' => 'Tick at least one district.']);
        $ids = array_values(array_map('intval', $data['district_ids']));
        $before = $user->vskDistrictIds();

        DB::transaction(function () use ($request, $user, $ids, $before) {
            $user->vskDistricts()->sync(collect($ids)->mapWithKeys(fn ($id) => [$id => ['assigned_by' => $request->user()->id]])->all());
            $current = $user->currentJurisdiction()->first();
            if (! $current || ! in_array((int) $current->district_id, $ids, true)) {
                $current?->update(['end_date' => today()->subDay()->max($current->start_date)]);
                UserJurisdiction::create(['user_id' => $user->id, 'state_id' => District::find($ids[0])->state_id, 'district_id' => $ids[0],
                    'start_date' => today()->toDateString(), 'assigned_by' => $request->user()->id]);
            }
            AuditLogger::log('vsk_districts_changed', $user, ['before' => $before, 'after' => $ids]);
        });
        \App\Support\RequestMemo::forget('vsk-districts.');

        return back()->with('success', 'Districts of '.$user->name.' updated.');
    }

    /** Reset: temporary password, forced change at next login. V16: also a District Programmer, and since 03-12-2026 a Block MIS, for the officers they list. */
    public function resetPassword(Request $request, User $user)
    {
        $this->authorizeManage($request->user(), $user);
        abort_if($user->id === $request->user()->id, 403, 'Use Change password for your own account.');
        $temp = 'Si@'.Str::upper(Str::random(3)).random_int(1000, 9999).Str::lower(Str::random(2));
        $user->forceFill([
            'password' => $temp, 'must_change_password' => true,
            'failed_login_attempts' => 0, 'locked_until' => null,
            'status' => $user->status === UserStatus::Locked ? UserStatus::Active : $user->status,
        ])->save();
        AuditLogger::log('password_reset_by_admin', $user);

        return back()->with('success', "Temporary password for {$user->name}: {$temp}. Share it securely; the user must change it at next sign-in.");
    }

    /** Grant "If permitted" rights (PRD 3.2). */
    public function permissions(Request $request, User $user)
    {
        $this->authorizeAdmin($request->user(), $user);
        $allowed = PermissionService::grantableFor($user->level);
        $data = $request->validate(['permissions' => ['array'], 'permissions.*' => [Rule::in($allowed)]]);

        $ids = Permission::whereIn('slug', $data['permissions'] ?? [])->pluck('id');
        \Illuminate\Support\Facades\DB::transaction(function () use ($user, $ids, $request, $data) { // 04-12-2026: the sync (deletes + inserts) and the audit entry together
            $user->directPermissions()->sync($ids->mapWithKeys(fn ($id) => [$id => ['granted_by' => $request->user()->id, 'granted_at' => now()]])->all());
            AuditLogger::log('permissions_changed', $user, ['permissions' => $data['permissions'] ?? []]);
        });

        return back()->with('success', 'Permissions updated.');
    }

    /** View a user / reset their password: the State Admin, or a District Programmer / Block MIS for an officer below them in their area. */
    private function authorizeManage(User $actor, User $target): void
    {
        abort_unless($this->j->managesUser($actor, $target), 403);
    }

    private function authorizeAdmin(User $actor, User $target): void
    {
        abort_unless($actor->isStateAdmin() && ! $target->isStateAdmin(), 403);
    }
}
