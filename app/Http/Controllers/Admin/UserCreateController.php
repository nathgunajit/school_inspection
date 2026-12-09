<?php

namespace App\Http\Controllers\Admin;

use App\Enums\UserLevel;
use App\Enums\UserStatus;
use App\Http\Controllers\Controller;
use App\Models\Block;
use App\Models\Cluster;
use App\Models\District;
use App\Models\MasterValue;
use App\Models\RegistrationRequest;
use App\Models\State;
use App\Models\User;
use App\Models\UserJurisdiction;
use App\Services\AreaOfficerGuard;
use App\Services\AuditLogger;
use App\Support\DesignationMaster;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Illuminate\Validation\Rule;

/**
 * 09-12-2026 (user request "Admin can add all type of user"): the State Admin adds a user of any type (State, District,
 * Block, Cluster, VSK) directly, with no approval step. The account is Active with a temporary password, changed at the
 * first sign-in. Same rules as registration and transfer: the areas must belong together and AreaOfficerGuard keeps one
 * CRCC per cluster, one District Programmer per district and one Block MIS per block. A VSK user may cover several
 * districts (vsk_districts; the first is the jurisdiction row). Officers can still register themselves.
 */
class UserCreateController extends Controller
{
    public function __construct(private AreaOfficerGuard $guard) {}

    /** @return list<UserLevel> */
    public static function levels(): array
    {
        return [...UserLevel::registrable(), UserLevel::Vsk];
    }

    public function create(Request $request)
    {
        $level = UserLevel::tryFrom((string) $request->query('level', ''));

        return view('admin.users.create', [
            'levels' => self::levels(),
            'selectedLevel' => in_array($level, self::levels(), true) ? $level->value : null,
            'states' => State::query()->where('is_active', true)->orderBy('name')->get(['id', 'name']),
            'districts' => District::query()->where('is_active', true)->orderBy('name')->get(['id', 'name', 'code', 'state_id']),
            'designations' => MasterValue::ofType('designation')->where('is_active', true)->get(),
            'otherDesignationId' => MasterValue::idFor('designation', User::OTHER_DESIGNATION),
            'genders' => User::GENDERS,
        ]);
    }

    public function store(Request $request)
    {
        if (is_string($request->input('email'))) {
            $request->merge(['email' => mb_strtolower(trim($request->input('email'))) ?: null]);
        }
        $level = UserLevel::tryFrom((string) $request->input('level'));
        $vsk = $level === UserLevel::Vsk;
        $otherId = MasterValue::idFor('designation', User::OTHER_DESIGNATION);

        $data = $request->validate([
            'level' => ['required', Rule::in(array_map(fn ($l) => $l->value, self::levels()))],
            'name' => ['required', 'string', 'min:3', 'max:120', "regex:/^[\pL][\pL\pM .'\-]*$/u"],
            'gender' => ['required', Rule::in(array_keys(User::GENDERS))],
            'date_of_birth' => User::dobRules(false),
            'designation_id' => [$vsk ? 'nullable' : 'required', Rule::exists('master_values', 'id')->where('type', 'designation')->where('is_active', true)],
            'designation_other' => [Rule::requiredIf(fn () => (int) $request->input('designation_id') === $otherId), 'nullable', 'string', 'max:120', "regex:/^[\pL][\pL\pM .,()\/&'\-]*$/u",
                fn ($a, $v, $fail) => DesignationMaster::isJustOther($v) ? $fail('Please type the actual designation.') : null],
            'mobile' => ['required', 'digits:10', 'regex:/^[6-9]\d{9}$/', Rule::unique('users', 'mobile')],
            'email' => ['required', 'email:rfc', 'max:150', Rule::unique('users', 'email')],
            'employee_id' => ['nullable', 'string', 'max:40', 'regex:/^[A-Za-z0-9\/\-_.]+$/', Rule::unique('users', 'employee_id')],
            'state_id' => [$vsk ? 'nullable' : 'required', 'nullable', 'integer', Rule::exists('states', 'id')],
            'district_id' => [! $vsk && $level?->needsDistrict() ? 'required' : 'nullable', 'nullable', 'integer', Rule::exists('districts', 'id')],
            'block_id' => [$level?->needsBlock() ? 'required' : 'nullable', 'nullable', 'integer', Rule::exists('blocks', 'id')],
            'cluster_id' => [$level?->needsCluster() ? 'required' : 'nullable', 'nullable', 'integer', Rule::exists('clusters', 'id')],
            // 09-12-2026: a VSK user covers one or more districts
            'district_ids' => [$vsk ? 'required' : 'nullable', 'array', 'min:1', 'max:50'],
            'district_ids.*' => ['integer', 'distinct', Rule::exists('districts', 'id')],
        ], User::dobMessages() + [
            'mobile.regex' => 'Mobile number must be 10 digits starting with 6, 7, 8 or 9.',
            'mobile.unique' => 'This mobile number is already registered.',
            'email.unique' => 'This email address is already registered.',
            'employee_id.unique' => 'This Employee ID is already registered.',
            'district_ids.required' => 'Tick at least one district for the VSK user.',
            'designation_id.required' => 'Please choose the designation.',
        ]);

        // The areas must belong together (as on Transfer); a VSK user's state follows its first district
        $loc = ['state_id' => $data['state_id'] ?? null, 'district_id' => null, 'block_id' => null, 'cluster_id' => null];
        if ($vsk) {
            $districtIds = array_values(array_map('intval', $data['district_ids']));
            $loc['district_id'] = $districtIds[0];
            $loc['state_id'] = District::find($districtIds[0])->state_id;
        } else {
            $districtIds = [];
            $loc['district_id'] = $level->needsDistrict() ? (int) $data['district_id'] : null;
            $loc['block_id'] = $level->needsBlock() ? (int) $data['block_id'] : null;
            $loc['cluster_id'] = $level->needsCluster() ? (int) $data['cluster_id'] : null;
            if ($level->needsDistrict() && District::find($loc['district_id'])?->state_id != $loc['state_id']
                || $level->needsBlock() && Block::find($loc['block_id'])?->district_id != $loc['district_id']
                || $level->needsCluster() && Cluster::find($loc['cluster_id'])?->block_id != $loc['block_id']) {
                return back()->withErrors(['district_id' => 'The selected locations do not belong together.'])->withInput();
            }
        }

        $designationId = filled($data['designation_id'] ?? null) ? (int) $data['designation_id'] : null;
        if ($designationId && $designationId === $otherId) {
            // the typed designation joins the master list (an existing one is reused), as on the user page
            [$designationId] = DesignationMaster::resolve($data['designation_other'], $request->user());
        }

        // Domain rule 15: one CRCC per cluster, one District Programmer per district, one Block MIS per block
        if (! $vsk && ($holder = $this->guard->holder($level, $loc, null, $designationId))) {
            return back()->with('error', $this->guard->message($holder, $loc, false))->withInput();
        }

        $temp = 'Usr@'.Str::upper(Str::random(3)).random_int(1000, 9999).Str::lower(Str::random(2));
        $user = DB::transaction(function () use ($request, $data, $level, $vsk, $loc, $districtIds, $designationId, $temp) {
            $user = new User([
                'name' => $data['name'], 'gender' => $data['gender'], 'date_of_birth' => $data['date_of_birth'] ?? null,
                'designation_id' => $designationId, 'mobile' => $data['mobile'], 'email' => $data['email'],
                'employee_id' => $data['employee_id'] ?? null, 'password' => $temp,
            ]);
            $user->forceFill(['level' => $level, 'status' => UserStatus::Active, 'must_change_password' => true])->save();
            UserJurisdiction::create($loc + ['user_id' => $user->id, 'start_date' => today()->toDateString(), 'assigned_by' => $request->user()->id]);
            if ($vsk) {
                $user->vskDistricts()->sync(collect($districtIds)->mapWithKeys(fn ($id) => [$id => ['assigned_by' => $request->user()->id]])->all());
            } else {
                // the user page's registration history: added directly, approved by the State Admin
                RegistrationRequest::create(['user_id' => $user->id, 'approver_id' => $request->user()->id, 'status' => 'approved',
                    'reason' => 'Added by the State Administrator', 'decided_at' => now()]);
            }
            AuditLogger::log('user_created_by_admin', $user, ['level' => $level->value, 'area' => $loc, 'districts' => $districtIds ?: null,
                'designation_id' => $designationId]);

            return $user;
        });

        return redirect()->route('admin.users.show', $user)
            ->with('success', "{$user->name} added as {$level->label()}. Temporary password: {$temp}. Share it securely; it must be changed at the first sign-in.");
    }
}
