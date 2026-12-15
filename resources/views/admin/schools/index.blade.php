<x-layouts.app title="School Master">
    <x-slot:actions>
        <span id="sm-actions" class="d-contents" data-filter-region><x-download-btn kind="excel" :href="route('admin.schools.export', request()->only(\App\Http\Controllers\Admin\SchoolMasterController::FILTERS))" class="d-none d-sm-inline-flex" label="Export Excel" title="The whole state (44,000 schools) takes 2–3 minutes; filter by district for a quicker file" />
        <x-download-btn kind="pdf" check :href="route('admin.schools.export-pdf', request()->only(\App\Http\Controllers\Admin\SchoolMasterController::FILTERS))" class="d-none d-sm-inline-flex" label="Export PDF" title="PDF of the filtered list (up to {{ number_format(config('inspection.master_pdf_max_rows')) }} schools)" /></span>
        @can('manage_masters')<a href="{{ route('admin.schools.create') }}" class="btn btn-primary d-none d-sm-inline-flex"><i class="bi bi-plus-lg"></i>Add school</a>@endcan
    </x-slot:actions>

    {{-- Modification V13 item 2: filters by location, AC and category (04-12-2026: Type, PC, Area and Management removed) --}}
    <form method="GET" id="sm-form" class="filter-bar mb-3 row g-2" data-filter data-filter-region data-loader-text="Loading schools…">
        <div class="col-12 col-md-4"><input name="q" value="{{ request('q') }}" class="form-control" placeholder="UDISE code or school name" aria-label="Search" maxlength="100" data-school-suggest="{{ route('schools.suggest', ['all' => 1]) }}"></div>
        {{-- 15-12-2026 (round 42, user request "All filter should after apply button click"): nothing applies on change; the
             Block / Cluster lists refill on the page (data-cascade-child, app.js); Category is a multi-select (category_id[]),
             plus the Map location and Inspected filters --}}
        <div class="col-6 col-md-2">
            <select name="district_id" id="sm-d" class="form-select" aria-label="District" data-cascade-child="#sm-b" data-cascade-url="{{ route('locations', 'blocks') }}">@unless ($locked)<option value="">All districts</option>@endunless
                @foreach ($districts as $d)<option value="{{ $d->id }}" @selected(request('district_id') == $d->id)>{{ $d->label }}</option>@endforeach</select>
        </div>
        <div class="col-6 col-md-2">
            <select name="block_id" id="sm-b" class="form-select" aria-label="Block" data-placeholder="All blocks" data-cascade-child="#sm-c" data-cascade-url="{{ route('locations', 'clusters') }}" @disabled($blocks->isEmpty())><option value="">All blocks</option>
                @foreach ($blocks as $b)<option value="{{ $b->id }}" @selected(request('block_id') == $b->id)>{{ $b->label }}</option>@endforeach</select>
        </div>
        <div class="col-6 col-md-2">
            <select name="cluster_id" id="sm-c" class="form-select" aria-label="Cluster" data-placeholder="All clusters" @disabled($clusters->isEmpty())><option value="">All clusters</option>
                @foreach ($clusters as $c)<option value="{{ $c->id }}" @selected(request('cluster_id') == $c->id)>{{ $c->label }}</option>@endforeach</select>
        </div>
        <div class="col-6 col-md-2">
            <select name="status" class="form-select" aria-label="Status"><option value="">Any status</option>
                @foreach (\App\Models\School::STATUSES as $v => $l)<option value="{{ $v }}" @selected(request('status') === $v)>{{ $l }}</option>@endforeach</select>{{-- round 28b: + Inactive --}}
        </div>
        <div class="col-6 col-md-2">
            <select name="ac_id" class="form-select" aria-label="Assembly (AC)"><option value="">All ACs</option>
                @foreach ($acs as $a)<option value="{{ $a->id }}" @selected(request('ac_id') == $a->id)>{{ $a->name }} · {{ $a->code }}</option>@endforeach</select>
        </div>
        <div class="col-6 col-md-2">
            <x-multi-select name="category_id" id="sm-cat" size="" :options="$categories" :selected="$categoryIds" all="Any category" many="categories" aria-label="Category" />
        </div>
        <div class="col-6 col-md-2">
            <select name="location" class="form-select" aria-label="Map location"><option value="">Any map location</option>
                @foreach (\App\Http\Controllers\Admin\SchoolMasterController::LOCATION as $v => $l)<option value="{{ $v }}" @selected(request('location') === $v)>{{ $l }}</option>@endforeach</select>
        </div>
        <div class="col-6 col-md-2">
            <select name="inspected" class="form-select" aria-label="Inspected"><option value="">Any inspection</option>
                @foreach (\App\Http\Controllers\Admin\SchoolMasterController::INSPECTED as $v => $l)<option value="{{ $v }}" @selected(request('inspected') === $v)>{{ $l }}</option>@endforeach</select>
        </div>
        <div class="col-12 col-md-auto ms-md-auto"><x-filter-buttons :reset="route('admin.schools.index')" /></div>
    </form>
    <div id="sm-results" data-filter-region data-filter-results>
    <div class="d-flex flex-wrap gap-2 mb-3 d-sm-none">
        @can('manage_masters')<a href="{{ route('admin.schools.create') }}" class="btn btn-primary flex-grow-1"><i class="bi bi-plus-lg"></i>Add school</a>@endcan
        <x-download-btn kind="excel" :href="route('admin.schools.export', request()->only(\App\Http\Controllers\Admin\SchoolMasterController::FILTERS))" block />
        <x-download-btn kind="pdf" check :href="route('admin.schools.export-pdf', request()->only(\App\Http\Controllers\Admin\SchoolMasterController::FILTERS))" block />
    </div>

    <div class="text-sm text-secondary mb-2" data-school-count>
        @if ($filtered)
            <strong class="text-body">{{ number_format($schools->total()) }}</strong> of {{ number_format($total) }} schools match
        @else
            <strong class="text-body">{{ number_format($total) }}</strong> schools in the School Master
        @endif
    </div>

    <div class="card">
        <div class="table-responsive">
            <table class="table align-middle mb-0">
                <thead><tr><th>UDISE</th><th>School</th><th class="d-none d-md-table-cell">Block / Cluster</th><th class="d-none d-lg-table-cell">Category</th><th class="d-none d-xl-table-cell">AC</th><th>Status</th><th></th></tr></thead>
                <tbody>
                @forelse ($schools as $s)
                    <tr>
                        <td class="font-monospace text-sm">{{ $s->udise_code }}</td>
                        <td><div class="fw-semibold">{{ $s->name }}</div><div class="text-xs text-secondary">{{ $s->district?->label }}</div></td>
                        <td class="d-none d-md-table-cell text-sm">{{ $s->block?->label }}<div class="text-xs text-secondary">{{ $s->cluster?->label }}</div></td>
                        <td class="d-none d-lg-table-cell text-sm">{{ $s->category?->label ?? '—' }}</td>
                        <td class="d-none d-xl-table-cell text-sm">{{ $s->ac?->name ?? '—' }}</td>
                        <td><span class="badge-soft badge-soft-{{ $s->status === 'active' ? 'success' : 'secondary' }}">{{ ucfirst($s->status) }}</span></td>
                        <td class="text-end">
                            @can('manage_masters'){{-- V16: read-only for District Programmers / Block MIS --}}
                            <div class="dropdown">
                                <button class="btn btn-sm btn-light btn-icon" data-bs-toggle="dropdown" data-bs-popper-config='{"strategy":"fixed"}' aria-label="Actions for {{ $s->name }}"><i class="bi bi-three-dots-vertical"></i></button>
                                <ul class="dropdown-menu dropdown-menu-end shadow border-0 row-actions">
                                    <li><a class="dropdown-item" href="{{ route('admin.schools.edit', $s) }}"><i class="bi bi-pencil-square text-primary"></i>Edit</a></li>
                                    <li><hr class="dropdown-divider"></li>
                                    <li>
                                        <form method="POST" action="{{ route('admin.schools.destroy', $s) }}" data-confirm="Delete {{ $s->name }} ({{ $s->udise_code }})? This cannot be undone. It works only if the school has no inspection.">
                                            @csrf @method('DELETE')
                                            <button class="dropdown-item text-danger"><i class="bi bi-trash"></i>Delete</button>
                                        </form>
                                    </li>
                                </ul>
                            </div>
                            @endcan
                        </td>
                    </tr>
                @empty
                    <tr><td colspan="6"><x-empty-state icon="bi-building" title="No schools found" text="{{ $filtered ? 'No school matches these filters.' : 'Upload the School Master from Excel to get started.' }}" /></td></tr>
                @endforelse
                </tbody>
            </table>
        </div>
    </div>
    <div class="mt-3">{{ $schools->links() }}</div>
    </div>
</x-layouts.app>
