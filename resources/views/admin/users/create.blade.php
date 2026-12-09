{{-- 09-12-2026 (user request "Admin can add all type of user"): the State Admin adds a user of any type; VSK users cover one or more districts --}}
<x-layouts.app title="Add User" :back="route('admin.users.index')">
    <form method="POST" action="{{ route('admin.users.store') }}" id="user-create-form" data-user-create novalidate>
        @csrf
        <div class="row g-4">
            <div class="col-12 col-xl-7">
                <div class="card mb-4">
                    <div class="card-header"><i class="bi bi-diagram-3 me-2 text-primary"></i>User type and area</div>
                    <div class="card-body">
                        <label class="form-label">User type <span class="req">*</span></label>
                        <div class="level-pills" role="radiogroup" aria-label="User type">
                            @foreach ($levels as $l)
                                <input type="radio" name="level" id="level_{{ $l->value }}" value="{{ $l->value }}" @checked(old('level', $selectedLevel) === $l->value)
                                       data-needs-district="{{ $l->needsDistrict() && ! $l->isVsk() ? 1 : 0 }}" data-needs-block="{{ $l->needsBlock() ? 1 : 0 }}"
                                       data-needs-cluster="{{ $l->needsCluster() ? 1 : 0 }}" data-vsk="{{ $l->isVsk() ? 1 : 0 }}">
                                <label for="level_{{ $l->value }}"><i class="bi {{ $l->icon() }}" aria-hidden="true"></i><span>{{ str_replace(' Level', '', $l->label()) }}</span></label>
                            @endforeach
                        </div>
                        @error('level')<div class="invalid-feedback d-block">{{ $message }}</div>@enderror

                        {{-- Officers: State → District → Block → Cluster --}}
                        <div class="row g-3 mt-1" data-uc-officer>
                            <div class="col-md-6">
                                <label class="form-label" for="state_id">State</label>
                                <select id="state_id" name="state_id" class="form-select @error('state_id') is-invalid @enderror"
                                        data-cascade-child="#district_id" data-cascade-url="{{ route('locations', 'districts') }}">
                                    <option value="">Select state</option>
                                    @foreach ($states as $s)<option value="{{ $s->id }}" @selected(old('state_id', $states->count() === 1 ? $s->id : null) == $s->id)>{{ $s->name }}</option>@endforeach
                                </select>
                                @error('state_id')<div class="invalid-feedback">{{ $message }}</div>@enderror
                            </div>
                            <div class="col-md-6" data-loc="district">
                                <label class="form-label" for="district_id">District</label>
                                <select id="district_id" name="district_id" class="form-select @error('district_id') is-invalid @enderror" data-placeholder="Select district" data-old="{{ old('district_id') }}"
                                        data-cascade-child="#block_id" data-cascade-url="{{ route('locations', 'blocks') }}" disabled><option value="">Select district</option></select>
                                @error('district_id')<div class="invalid-feedback">{{ $message }}</div>@enderror
                            </div>
                            <div class="col-md-6" data-loc="block">
                                <label class="form-label" for="block_id">Block</label>
                                <select id="block_id" name="block_id" class="form-select @error('block_id') is-invalid @enderror" data-placeholder="Select block" data-old="{{ old('block_id') }}"
                                        data-cascade-child="#cluster_id" data-cascade-url="{{ route('locations', 'clusters') }}" disabled><option value="">Select block</option></select>
                                @error('block_id')<div class="invalid-feedback">{{ $message }}</div>@enderror
                            </div>
                            <div class="col-md-6" data-loc="cluster">
                                <label class="form-label" for="cluster_id">Cluster</label>
                                <select id="cluster_id" name="cluster_id" class="form-select @error('cluster_id') is-invalid @enderror" data-placeholder="Select cluster" data-old="{{ old('cluster_id') }}" disabled><option value="">Select cluster</option></select>
                                @error('cluster_id')<div class="invalid-feedback">{{ $message }}</div>@enderror
                            </div>
                        </div>

                        {{-- VSK: one or more districts --}}
                        <div class="mt-3 d-none" data-uc-vsk>
                            <div class="form-label">Districts <span class="req">*</span> <span class="text-secondary fw-normal text-sm">(tick one or more)</span></div>
                            <div class="row g-2" role="group" aria-label="Districts">
                                @foreach ($districts as $d)
                                    <div class="col-12 col-sm-6 col-lg-4"><div class="form-check">
                                        <input class="form-check-input" type="checkbox" name="district_ids[]" value="{{ $d->id }}" id="uc-d-{{ $d->id }}" @checked(in_array($d->id, array_map('intval', (array) old('district_ids', []))))>
                                        <label class="form-check-label text-sm" for="uc-d-{{ $d->id }}">{{ $d->label }}</label>
                                    </div></div>
                                @endforeach
                            </div>
                            @error('district_ids')<div class="text-danger text-sm mt-1">{{ $message }}</div>@enderror
                        </div>
                    </div>
                </div>
            </div>

            <div class="col-12 col-xl-5">
                <div class="card mb-4">
                    <div class="card-header"><i class="bi bi-person-vcard me-2 text-primary"></i>Personal and sign-in details</div>
                    <div class="card-body">
                        <div class="row g-3">
                            <div class="col-12">
                                <label class="form-label" for="uc-name">Full name</label>
                                <input id="uc-name" name="name" value="{{ old('name') }}" maxlength="120" class="form-control @error('name') is-invalid @enderror" required>
                                @error('name')<div class="invalid-feedback">{{ $message }}</div>@enderror
                            </div>
                            <div class="col-md-6">
                                <label class="form-label" for="uc-gender">Gender</label>
                                <select id="uc-gender" name="gender" class="form-select @error('gender') is-invalid @enderror" required>
                                    <option value="">Select</option>
                                    @foreach ($genders as $k => $g)<option value="{{ $k }}" @selected(old('gender') === $k)>{{ $g }}</option>@endforeach
                                </select>
                                @error('gender')<div class="invalid-feedback">{{ $message }}</div>@enderror
                            </div>
                            <div class="col-md-6">
                                <label class="form-label" for="uc-dob">Date of birth <span class="text-secondary fw-normal">(optional)</span></label>
                                <input id="uc-dob" type="date" name="date_of_birth" value="{{ old('date_of_birth') }}" class="form-control @error('date_of_birth') is-invalid @enderror">
                                @error('date_of_birth')<div class="invalid-feedback">{{ $message }}</div>@enderror
                            </div>
                            <div class="col-12">
                                <label class="form-label" for="uc-desig">Designation <span class="text-secondary fw-normal d-none" data-uc-desig-opt>(optional for VSK)</span></label>
                                <select id="uc-desig" name="designation_id" class="form-select @error('designation_id') is-invalid @enderror" required
                                        data-other-value="{{ $otherDesignationId }}" data-other-target="#uc-desig-other-wrap">
                                    <option value="">Select designation</option>
                                    @foreach ($designations as $d)<option value="{{ $d->id }}" @selected(old('designation_id') == $d->id)>{{ $d->label }}</option>@endforeach
                                </select>
                                @error('designation_id')<div class="invalid-feedback">{{ $message }}</div>@enderror
                                <div id="uc-desig-other-wrap" class="mt-2 d-none">
                                    <label class="form-label" for="uc-desig-other">Type the designation</label>
                                    <input id="uc-desig-other" name="designation_other" value="{{ old('designation_other') }}" maxlength="120" class="form-control @error('designation_other') is-invalid @enderror">
                                    @error('designation_other')<div class="invalid-feedback">{{ $message }}</div>@enderror
                                </div>
                            </div>
                            <div class="col-md-6">
                                <label class="form-label" for="uc-mobile">Mobile number (login ID)</label>
                                <input id="uc-mobile" name="mobile" type="tel" inputmode="numeric" maxlength="10" value="{{ old('mobile') }}" class="form-control @error('mobile') is-invalid @enderror" required>
                                @error('mobile')<div class="invalid-feedback">{{ $message }}</div>@enderror
                            </div>
                            <div class="col-md-6">
                                <label class="form-label" for="uc-email">Email</label>
                                <input id="uc-email" name="email" type="email" maxlength="150" value="{{ old('email') }}" class="form-control @error('email') is-invalid @enderror" required>
                                @error('email')<div class="invalid-feedback">{{ $message }}</div>@enderror
                            </div>
                            <div class="col-12">
                                <label class="form-label" for="uc-emp">Employee ID <span class="text-secondary fw-normal">(optional)</span></label>
                                <input id="uc-emp" name="employee_id" maxlength="40" value="{{ old('employee_id') }}" class="form-control @error('employee_id') is-invalid @enderror">
                                @error('employee_id')<div class="invalid-feedback">{{ $message }}</div>@enderror
                            </div>
                        </div>
                        <p class="text-xs text-secondary mt-3 mb-0"><i class="bi bi-key me-1"></i>The account is active at once. A temporary password is shown after saving; it must be changed at the first sign-in.</p>
                    </div>
                </div>
                <div class="d-flex gap-2 justify-content-end">
                    <a href="{{ route('admin.users.index') }}" class="btn btn-light">Cancel</a>
                    <button class="btn btn-primary"><i class="bi bi-person-plus"></i>Add user</button>
                </div>
            </div>
        </div>
    </form>

    @push('scripts')
        @vite('resources/js/user-create.js')
    @endpush
</x-layouts.app>
