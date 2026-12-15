<x-layouts.app title="User List">
    @can('state_admin'){{-- 09-12-2026: the State Admin adds a user of any type (VSK users only this way) --}}
        <x-slot:actions><a href="{{ route('admin.users.create') }}" class="btn btn-primary"><i class="bi bi-person-plus"></i>Add user</a></x-slot:actions>
    @endcan
    <form method="GET" id="us-form" class="filter-bar mb-3" data-filter data-filter-region data-loader-text="Loading officers…">
        <div class="row g-2">
            <div class="col-12 col-md">
                <div class="input-group">
                    <span class="input-group-text bg-white"><i class="bi bi-search"></i></span>
                    <input name="q" id="us-q" value="{{ $filters['q'] ?? '' }}" class="form-control" placeholder="Name, mobile or employee ID" autocomplete="off" aria-label="Search users">
                </div>
            </div>
            <div class="col-6 col-md-2">
                <select name="level" class="form-select" aria-label="Level">
                    <option value="">All levels</option>
                    @foreach ($levels as $l)<option value="{{ $l->value }}" @selected(($filters['level'] ?? '') === $l->value)>{{ $l->label() }}</option>@endforeach
                </select>
            </div>
            <div class="col-6 col-md-2">
                <select name="status" class="form-select" aria-label="Status">
                    <option value="">All statuses</option>
                    @foreach ($statuses as $s)<option value="{{ $s->value }}" @selected(($filters['status'] ?? '') === $s->value)>{{ $s->label() }}</option>@endforeach
                </select>
            </div>
            @if (auth()->user()->level->isStateWide())
                <div class="col-6 col-md-2">
                    {{-- 15-12-2026 (round 42): filters apply on Apply only; the Block list refills on the page --}}
                    <select name="district_id" id="us-d" class="form-select" aria-label="District" data-cascade-child="#us-b" data-cascade-url="{{ route('locations', 'blocks') }}">
                        <option value="">All districts</option>
                        @foreach ($districts as $d)<option value="{{ $d->id }}" @selected(($filters['district_id'] ?? '') == $d->id)>{{ $d->label }}</option>@endforeach
                    </select>
                </div>
            @endif
            @if ($blocks->isNotEmpty() || auth()->user()->level->isStateWide())
                <div class="col-6 col-md-2">
                    <select name="block_id" id="us-b" class="form-select" aria-label="Block" data-placeholder="All blocks" @disabled($blocks->isEmpty())>
                        <option value="">All blocks</option>
                        @foreach ($blocks as $b)<option value="{{ $b->id }}" @selected(($filters['block_id'] ?? '') == $b->id)>{{ $b->label }}</option>@endforeach
                    </select>
                </div>
            @endif
            <div class="col-12 col-md-auto"><x-filter-buttons /></div>
        </div>
    </form>

    <div id="us-results" data-filter-region data-filter-results>
    {{-- 09-12-2026: one colour per user type; each badge filters the list by that type --}}
    <div class="d-flex flex-wrap align-items-center gap-2 mb-2" aria-label="User types">
        <span class="text-xs text-secondary">User type:</span>
        @foreach ($levels as $l)
            <x-level-badge :level="$l" :href="request()->fullUrlWithQuery(['level' => ($filters['level'] ?? '') === $l->value ? null : $l->value, 'page' => null])"
                :off="($filters['level'] ?? '') !== '' && ($filters['level'] ?? '') !== $l->value" />
        @endforeach
    </div>
    <div class="card">
        <div class="table-responsive d-none d-md-block">
            <table class="table align-middle mb-0">
                <thead><tr><th>Officer</th><th>Level</th><th>Jurisdiction</th><th>Mobile</th><th>Status</th><th class="text-end">Manage</th></tr></thead>
                <tbody>
                @forelse ($users as $u)
                    <tr class="lvl-row-{{ $u->level->tone() }}">
                        <td><div class="d-flex align-items-center gap-2"><x-user-avatar :user="$u" /><div><div class="fw-semibold">{{ $u->name }}</div><div class="text-xs text-secondary">{{ $u->designation_label }}@if ($u->employee_id) · {{ $u->employee_id }}@endif</div></div></div></td>
                        <td><x-level-badge :level="$u->level" /></td>
                        <td class="text-sm">@include('admin.users.partials.area', ['u' => $u])</td>
                        <td class="text-sm text-nowrap">{{ $u->mobile }}</td>
                        <td class="text-nowrap"><x-status-badge :status="$u->status" class="text-nowrap d-inline-block" /></td>
                        {{-- 09-12-2026: an icon button (the whole button is the link) --}}
                        <td class="text-end"><a href="{{ route('admin.users.show', $u) }}" class="btn btn-sm btn-soft-primary" title="Manage {{ $u->name }}" aria-label="Manage {{ $u->name }}"><i class="bi bi-pencil-square"></i><span>Manage</span></a></td>
                    </tr>
                @empty
                    <tr><td colspan="6"><x-empty-state icon="bi-people" title="No users found" /></td></tr>
                @endforelse
                </tbody>
            </table>
        </div>
        <div class="list-card d-md-none">
            @forelse ($users as $u)
                <a href="{{ route('admin.users.show', $u) }}" class="list-item text-decoration-none lvl-row-{{ $u->level->tone() }}">
                    <x-user-avatar :user="$u" />
                    <div class="flex-grow-1 min-w-0">
                        <div class="fw-semibold text-truncate">{{ $u->name }}</div>
                        <div class="text-xs text-secondary text-truncate"><x-level-badge :level="$u->level" class="me-1" />@include('admin.users.partials.area', ['u' => $u])</div>
                    </div>
                    <x-status-badge :status="$u->status" class="text-nowrap flex-shrink-0" />
                    <i class="bi bi-chevron-right text-secondary flex-shrink-0" aria-hidden="true"></i>
                </a>
            @empty
                <x-empty-state icon="bi-people" title="No users found" />
            @endforelse
        </div>
    </div>
    <div class="mt-3">{{ $users->links() }}</div>
    </div>
</x-layouts.app>
