<x-layouts.app title="Excel Upload">
    @php
        $type = old('type', 'school');
        // School Master: All districts is the default choice
        $districtId = old('district_id', $pending['district_id'] ?? request('district', \App\Http\Controllers\Admin\ImportController::ALL));
        $tab = $preview ? 'upload' : request('tab', 'upload');
        $tot = fn ($k) => $report->sum($k);
        $ALL = \App\Http\Controllers\Admin\ImportController::ALL;
        $maxMb = round(config('inspection.import_max_kb', 51200) / 1024);
        if (! empty($pending['all'])) { $districtId = $ALL; }
    @endphp

    <div data-imports data-max-bytes="{{ config('inspection.import_max_kb', 51200) * 1024 }}" data-template-url="{{ route('admin.imports.template', 'school') }}" data-blocks-url="{{ route('admin.imports.district') }}">
    <ul class="nav imp-tabs mb-3" role="tablist">
        <li><button class="{{ $tab === 'upload' ? 'active' : '' }}" data-bs-toggle="tab" data-bs-target="#tab-upload" type="button" role="tab"><i class="bi bi-cloud-upload"></i>Upload</button></li>
        <li><button class="{{ $tab === 'report' ? 'active' : '' }}" data-bs-toggle="tab" data-bs-target="#tab-report" type="button" role="tab"><i class="bi bi-bar-chart"></i>District report <span class="imp-count">{{ number_format($tot('schools')) }}</span></button></li>
        <li><button class="{{ $tab === 'history' ? 'active' : '' }}" data-bs-toggle="tab" data-bs-target="#tab-history" type="button" role="tab"><i class="bi bi-clock-history"></i>History</button></li>
    </ul>

    <div class="tab-content">
    {{-- ================= Upload ================= --}}
    <div class="tab-pane fade {{ $tab === 'upload' ? 'show active' : '' }}" id="tab-upload" role="tabpanel">
        @if ($working)
            {{-- 26-11-2026: the check / save runs on the queue; imports.js reloads the page when it moves on --}}
            @php $stalled = in_array($working->status, ['checking', 'queued'], true) && $working->updated_at->lt(now()->subSeconds(30)); @endphp
            <div class="imp-card imp-working mb-4 d-flex gap-3 align-items-center" data-import-status="{{ route('admin.imports.status') }}" data-import-state="{{ $working->status }}" role="status" aria-live="polite">
                <span class="spinner-border text-primary flex-shrink-0" aria-hidden="true"></span>
                <div class="min-w-0">
                    <h2 class="imp-title mb-1">{{ $working->statusLabel() }}</h2>
                    <div class="text-sm text-secondary"><i class="bi bi-file-earmark-excel me-1"></i>{{ $working->file_name }}
                        · {{ $working->type === 'location' ? 'Location Master' : ($working->district_all ? 'All districts' : ($working->district?->label ?? 'School Master')) }}</div>
                    <div class="text-xs text-secondary mt-1">This runs in the background: you can leave this page. A state-wide file takes 2–3 minutes for each step.</div>
                    @if ($stalled)
                        <div class="text-xs text-danger mt-1"><i class="bi bi-exclamation-triangle me-1"></i>Still waiting to start: the background worker may not be running (php artisan queue:work).</div>
                    @endif
                </div>
            </div>
        @endif
        @if ($preview && $pending)
            @php $isLoc = ($pending['type'] ?? 'school') === 'location'; @endphp
            {{-- Preview of the checked file (nothing saved yet) --}}
            <div class="imp-card imp-preview mb-4">
                <div class="d-flex flex-wrap justify-content-between align-items-start gap-2 mb-3">
                    <div>
                        <h2 class="imp-title"><i class="bi bi-clipboard-check"></i>File checked: nothing is saved yet</h2>
                        <div class="text-sm text-secondary"><i class="bi bi-file-earmark-excel me-1"></i>{{ $pending['name'] }} ·
                            @if ($isLoc) <b>Location Master</b> @elseif (! empty($pending['all'])) <b>All districts</b> (district from each cluster code) @else <b>{{ $pending['district'] }}</b> district @endif</div>
                    </div>
                </div>
                <div class="imp-tiles mb-3">
                    <div class="t-total"><b>{{ $preview['total'] }}</b><span>Rows found</span></div>
                    <div class="t-new"><b>{{ $preview['added'] }}</b><span>{{ $isLoc ? 'New locations' : 'New schools' }}</span></div>
                    @if ($isLoc)
                        <div class="t-upd"><b>{{ $preview['summary']['renamed_count'] ?? 0 }}</b><span>Names corrected</span></div>
                    @else
                        <div class="t-upd"><b>{{ $preview['updated'] }}</b><span>Will be updated</span></div>
                    @endif
                    <div class="t-err"><b>{{ $preview['rejected'] }}</b><span>Errors</span></div>
                </div>
                @if ($isLoc && ($preview['summary']['renamed'] ?? []))
                    <div class="fw-semibold text-sm mb-1"><i class="bi bi-pencil-square text-primary me-1"></i>Name corrections (the ID and all linked schools, users and inspections stay the same)</div>
                    <div class="table-responsive mb-3">
                        <table class="table table-sm imp-table mb-0">
                            <thead><tr><th>Type</th><th>Code</th><th>Old name</th><th></th><th>New name</th></tr></thead>
                            <tbody>
                                @foreach ($preview['summary']['renamed'] as $r)
                                    <tr><td class="text-capitalize">{{ $r['type'] }}</td><td><span class="rs-code">{{ $r['code'] }}</span></td>
                                        <td class="imp-old">{{ $r['old'] }}</td><td class="text-secondary"><i class="bi bi-arrow-right"></i></td><td class="imp-new">{{ $r['new'] }}</td></tr>
                                @endforeach
                            </tbody>
                        </table>
                    </div>
                @endif
                @if ($isLoc && ($preview['summary']['added_items'] ?? []))
                    <div class="fw-semibold text-sm mb-1"><i class="bi bi-plus-circle text-success me-1"></i>New locations</div>
                    <div class="d-flex flex-wrap gap-1 mb-3">
                        @foreach ($preview['summary']['added_items'] as $a)
                            <span class="imp-chip text-capitalize">{{ $a['type'] }} {{ $a['code'] }} · {{ $a['name'] }}</span>
                        @endforeach
                    </div>
                @endif
                @if (! empty($preview['summary']['new_constituencies']))
                    {{-- AC / PC Master: constituencies in the file that are not in the master yet --}}
                    <div class="fw-semibold text-sm mb-1"><i class="bi bi-bank text-primary me-1"></i>New in the AC / PC Master ({{ count($preview['summary']['new_constituencies']) }})</div>
                    <div class="d-flex flex-wrap gap-1 mb-3">
                        @foreach (array_slice($preview['summary']['new_constituencies'], 0, 30) as $c)<span class="imp-chip">{{ $c }}</span>@endforeach
                    </div>
                @endif
                @if ($isLoc && ($preview['summary']['unchanged'] ?? 0))
                    <div class="text-xs text-secondary mb-3"><i class="bi bi-check2 me-1"></i>{{ $preview['summary']['unchanged'] }} rows are the same as the saved data and will not change.</div>
                @endif
                @if (count($preview['summary']['districts'] ?? []) > 1 || ! empty($pending['all']))
                    {{-- V12 item 6: district-wise count of the records in the file --}}
                    @php $dsum = collect($preview['summary']['districts'] ?? []); @endphp
                    <div class="fw-semibold text-sm mb-1"><i class="bi bi-map text-primary me-1"></i>District-wise ({{ $dsum->count() }} {{ \Illuminate\Support\Str::plural('district', $dsum->count()) }})</div>
                    <div class="table-responsive mb-3">
                        <table class="table table-sm imp-table mb-0">
                            <thead><tr><th>District</th><th class="text-end">New</th><th class="text-end">Updated</th><th class="text-end">Errors</th><th class="text-end">Total</th></tr></thead>
                            <tbody>
                                @foreach ($dsum as $d)
                                    <tr><td>{{ $d['name'] }}@if ($d['code'])<span class="rs-code ms-1">{{ $d['code'] }}</span>@endif</td><td class="text-end text-success fw-semibold">{{ $d['added'] }}</td><td class="text-end text-primary fw-semibold">{{ $d['updated'] }}</td>
                                        <td class="text-end {{ $d['rejected'] ? 'text-danger fw-semibold' : 'text-secondary' }}">{{ $d['rejected'] }}</td><td class="text-end fw-semibold">{{ $d['added'] + $d['updated'] + $d['rejected'] }}</td></tr>
                                @endforeach
                            </tbody>
                            <tfoot><tr class="fw-semibold"><td>Total</td><td class="text-end">{{ $dsum->sum('added') }}</td><td class="text-end">{{ $dsum->sum('updated') }}</td><td class="text-end">{{ $dsum->sum('rejected') }}</td><td class="text-end">{{ $dsum->sum('added') + $dsum->sum('updated') + $dsum->sum('rejected') }}</td></tr></tfoot>
                        </table>
                    </div>
                @endif
                @if ($preview['summary']['blocks'] ?? [])
                    <div class="table-responsive mb-3">
                        <table class="table table-sm imp-table mb-0">
                            <thead><tr><th>Block</th>@if (! empty($pending['all']))<th>District</th>@endif<th class="text-end">New</th><th class="text-end">Updated</th><th class="text-end">Errors</th></tr></thead>
                            <tbody>
                                @foreach (collect($preview['summary']['blocks'])->sortBy(fn ($b) => ($b['district'] ?? '').'|'.$b['name']) as $b)
                                    <tr><td>{{ $b['name'] }}</td>@if (! empty($pending['all']))<td class="text-secondary">{{ $b['district'] ?? '—' }}</td>@endif<td class="text-end text-success fw-semibold">{{ $b['added'] }}</td><td class="text-end text-primary fw-semibold">{{ $b['updated'] }}</td><td class="text-end {{ $b['rejected'] ? 'text-danger fw-semibold' : 'text-secondary' }}">{{ $b['rejected'] }}</td></tr>
                                @endforeach
                            </tbody>
                        </table>
                    </div>
                @endif
                @if ($preview['errors'])
                    <div class="imp-errors mb-3">
                        <div class="fw-semibold text-sm mb-1"><i class="bi bi-exclamation-triangle text-danger me-1"></i>Rows that will be skipped{{ $preview['rejected'] > count($preview['errors']) ? ' (first '.count($preview['errors']).' of '.$preview['rejected'].')' : '' }}</div>
                        <ul>
                            @foreach ($preview['errors'] as $e)
                                <li><span class="imp-row">Row {{ $e['row'] }}</span>@if ($e['udise'])<span class="rs-code me-1">{{ $e['udise'] }}</span>@endif{{ $e['reason'] }}</li>
                            @endforeach
                        </ul>
                        <div class="text-xs text-secondary">After saving, the full list is available as an Excel file under History.</div>
                    </div>
                @endif
                <div class="d-flex flex-wrap gap-2">
                    <form method="POST" action="{{ route('admin.imports.confirm') }}" data-loader="heavy" data-loader-text="Starting the save…">@csrf
                        <button class="btn btn-success" @disabled($preview['added'] + $preview['updated'] === 0)><i class="bi bi-check2-circle"></i>Confirm and save {{ $preview['added'] + $preview['updated'] }} {{ \Illuminate\Support\Str::plural($isLoc ? 'change' : 'school', $preview['added'] + $preview['updated']) }}</button>
                    </form>
                    <form method="POST" action="{{ route('admin.imports.cancel') }}">@csrf
                        <button class="btn btn-outline-secondary"><i class="bi bi-x-lg"></i>Cancel</button>
                    </form>
                </div>
            </div>
        @endif

        <div class="row g-4">
            <div class="col-lg-8">
                <form method="POST" action="{{ route('admin.imports.preview') }}" enctype="multipart/form-data" class="imp-card" id="imp-form" data-loader="heavy" data-loader-text="Uploading the file…"
                      data-preview-url="{{ route('admin.imports.preview') }}" data-store-url="{{ route('admin.imports.store') }}">
                    @csrf
                    {{-- Step 1 --}}
                    <div class="imp-step">
                        <span class="imp-step-no">1</span>
                        <div class="imp-step-body">
                            <h3>Choose what to upload</h3>
                            <div class="choice-group mb-3">
                                <input type="radio" name="type" id="t_school" value="school" @checked($type === 'school')><label for="t_school"><i class="bi bi-building"></i>School Master</label>
                                <input type="radio" name="type" id="t_location" value="location" @checked($type === 'location')><label for="t_location"><i class="bi bi-geo-alt"></i>Location Master</label>
                            </div>
                            <div data-school-only @class(['d-none' => $type !== 'school'])>
                                <label class="form-label" for="district_id">District</label>
                                <select name="district_id" id="district_id" class="form-select @error('district_id') is-invalid @enderror" @required($type === 'school')>
                                    <option value="">Choose a district…</option>
                                    <option value="{{ $ALL }}" @selected((string) $districtId === $ALL)>All districts (one file) · {{ number_format($tot('schools')) }} schools</option>
                                    @foreach ($districts as $d)
                                        @php $r = $report->firstWhere('id', $d->id); @endphp
                                        <option value="{{ $d->id }}" @selected((string) $districtId === (string) $d->id)>{{ $d->name }} ({{ $d->code }}) · {{ $r->schools ?? 0 }} schools</option>
                                    @endforeach
                                </select>
                                @error('district_id')<div class="invalid-feedback">{{ $message }}</div>@enderror
                                <div class="form-text">No District or Block columns are needed: they are taken from each school's cluster code. Choose <b>All districts</b> to upload the whole state in one file; the result is shown district-wise.</div>
                            </div>
                        </div>
                    </div>
                    {{-- Step 2 --}}
                    <div class="imp-step">
                        <span class="imp-step-no">2</span>
                        <div class="imp-step-body">
                            <h3>Download the template</h3>
                            <div data-school-only @class(['d-none' => $type !== 'school'])>
                                <a href="{{ $districtId ? route('admin.imports.template', ['school', 'district' => $districtId]) : '#' }}" class="btn btn-soft-primary btn-sm @if (! $districtId) disabled @endif" data-district-template><i class="bi bi-download"></i><span data-template-label>{{ (string) $districtId === $ALL ? 'School template for all districts' : 'School template for the district' }}</span></a>
                                <div class="form-text">Columns: <code>udise_code</code>, <code>school_name</code>, <code>cluster_code</code> (required), then management, category, address, latitude, longitude, status. The second sheet lists the cluster codes. UDISE+ headings (<code>udise_sch_code</code>, <code>clcode</code>) are also read.</div>
                            </div>
                            <div data-location-only @class(['d-none' => $type === 'school'])>
                                <div class="d-flex flex-wrap gap-2">
                                    <a href="{{ route('admin.imports.template', ['location', 'current' => 1]) }}" class="btn btn-soft-primary btn-sm"><i class="bi bi-download"></i>Current locations (to correct names)</a>
                                    <a href="{{ route('admin.imports.template', 'location') }}" class="btn btn-outline-secondary btn-sm"><i class="bi bi-file-earmark"></i>Blank template</a>
                                </div>
                                <div class="form-text"><b>To correct a District, Block or Cluster name:</b> download the current locations, keep the <code>code</code> and change only the <code>name</code>. The record ID and every linked school, user and inspection stay the same. The parent cannot be changed here. Upload the Location Master before the School Master.</div>
                            </div>
                        </div>
                    </div>
                    {{-- Step 3 --}}
                    <div class="imp-step">
                        <span class="imp-step-no">3</span>
                        <div class="imp-step-body">
                            <h3>Upload the filled file</h3>
                            <label class="imp-drop @error('file') is-invalid @enderror" for="file" data-drop>
                                <input type="file" name="file" id="file" accept=".xlsx,.xls,.csv" required>
                                <i class="bi bi-cloud-arrow-up imp-drop-icon"></i>
                                <span class="imp-drop-text" data-drop-text><b>Drag your Excel file here</b> or <u>browse</u></span>
                                <span class="imp-drop-hint">.xlsx, .xls or .csv · up to {{ $maxMb }} MB</span>
                            </label>
                            @error('file')<div class="text-danger text-sm mt-1">{{ $message }}</div>@enderror
                            <button class="btn btn-primary imp-submit mt-3" data-submit data-loading-text="Checking the file…"><i class="bi bi-search"></i>Check file</button>
                            <div class="form-text">You will see what will be added, updated or renamed before anything is saved.</div>
                        </div>
                    </div>
                </form>
            </div>
            <div class="col-lg-4">
                <div class="imp-card imp-checks">
                    <h3 class="imp-title"><i class="bi bi-shield-check"></i>Checks before saving</h3>
                    <ul>
                        <li>UDISE Code is exactly 11 digits</li>
                        <li>No duplicate UDISE codes in the file</li>
                        <li>The cluster code exists and is in the chosen district (with All districts, the cluster decides the district)</li>
                        <li>School name and cluster code are filled</li>
                        <li>Column order of the template: school (UDISE, name), then location (district, block, cluster), then details, with latitude / longitude last. Any order is read by heading name</li>
                        <li><b>ac</b> / <b>pc</b> are matched to the AC / PC Master by code (or name); a new one is added and listed here</li>
                        <li>Existing UDISE codes are updated, new ones are added; schools missing from the file are <b>not</b> removed</li>
                    </ul>
                </div>
            </div>
        </div>
    </div>

    {{-- ================= District report ================= --}}
    <div class="tab-pane fade {{ $tab === 'report' ? 'show active' : '' }}" id="tab-report" role="tabpanel">
        <div class="imp-card">
            <div class="d-flex flex-wrap justify-content-between align-items-center gap-2 mb-3">
                <h2 class="imp-title mb-0"><i class="bi bi-bar-chart"></i>Schools by district</h2>
                <a href="{{ route('admin.imports.report') }}" class="btn btn-sm btn-soft-success"><i class="bi bi-file-earmark-excel"></i>Export Excel</a>
            </div>
            <div class="imp-tiles mb-3">
                <div class="t-total"><b>{{ number_format($tot('schools')) }}</b><span>Active schools</span></div>{{-- 14-12-2026 (round 28b): inactive / closed not counted --}}
                <div class="t-new"><b>{{ number_format($tot('inactive')) }}</b><span>Inactive</span></div>
                <div class="t-upd"><b>{{ number_format($tot('gps')) }}</b><span>With GPS</span></div>
                <div class="t-err"><b>{{ number_format($tot('closed')) }}</b><span>Closed</span></div>
            </div>
            <div class="table-responsive">
                <table class="table imp-table imp-report mb-0">
                    <thead><tr><th>District</th><th class="text-end">Blocks</th><th class="text-end">Clusters</th><th class="text-end">Active schools</th><th class="text-end">Inactive</th><th class="text-end">Closed</th><th class="text-end">With GPS</th><th>Last upload</th></tr></thead>
                    <tbody>
                        @foreach ($report as $d)
                            <tr class="imp-district" data-district="{{ $d->id }}" tabindex="0" role="button" aria-expanded="false">
                                <td><i class="bi bi-chevron-right imp-caret"></i><b>{{ $d->name }}</b> <span class="text-xs text-secondary">{{ $d->code }}</span></td>
                                <td class="text-end">{{ $d->blocks }}</td><td class="text-end">{{ $d->clusters }}</td>
                                <td class="text-end fw-bold">{{ number_format($d->schools) }}</td>
                                <td class="text-end text-warning">{{ number_format($d->inactive) }}</td><td class="text-end text-secondary">{{ number_format($d->closed) }}</td>
                                <td class="text-end">{{ number_format($d->gps) }} @if ($d->schools)<span class="text-xs text-secondary">({{ round($d->gps / $d->schools * 100) }}%)</span>@endif</td>
                                <td class="text-xs text-secondary">{{ $d->last_upload?->format('d M Y') ?? 'Not yet' }}</td>
                            </tr>
                        @endforeach
                    </tbody>
                    <tfoot><tr><th>Total</th><th class="text-end">{{ $tot('blocks') }}</th><th class="text-end">{{ $tot('clusters') }}</th><th class="text-end">{{ number_format($tot('schools')) }}</th><th class="text-end">{{ number_format($tot('inactive')) }}</th><th class="text-end">{{ number_format($tot('closed')) }}</th><th class="text-end">{{ number_format($tot('gps')) }}</th><th></th></tr></tfoot>
                </table>
            </div>
            <div class="text-xs text-secondary mt-2"><i class="bi bi-hand-index me-1"></i>Tap a district to see its blocks.</div>
        </div>

        {{-- Modification V13 item 3: remove a district's School Master data (schools with inspections are kept) --}}
        <div class="imp-card mt-3 border-danger-subtle" id="remove-schools">
            <h2 class="imp-title text-danger"><i class="bi bi-trash"></i>Remove schools of a district</h2>
            <p class="text-sm text-secondary mb-3">Deletes the district's schools so a corrected file can be uploaded. Schools with an inspection are kept. This cannot be undone.</p>
            <form method="POST" action="{{ route('admin.schools.remove-district') }}" class="row g-2 align-items-end" data-confirm="Remove the schools of this district? This cannot be undone.">
                @csrf
                <div class="col-md-5">
                    <label class="form-label" for="rm-district">District</label>
                    <select id="rm-district" name="district_id" class="form-select" required>
                        <option value="">Select district</option>
                        @foreach ($report as $d)<option value="{{ $d->id }}" @selected(old('district_id') == $d->id)>{{ $d->name }} ({{ $d->code }}) · {{ number_format($d->schools) }} schools</option>@endforeach
                    </select>
                </div>
                <div class="col-md-4">
                    <label class="form-label" for="rm-confirm">Type the district name to confirm</label>
                    <input id="rm-confirm" name="confirm_name" value="{{ old('confirm_name') }}" class="form-control @error('confirm_name', 'remove') is-invalid @enderror" required autocomplete="off">
                    @error('confirm_name', 'remove')<div class="invalid-feedback">{{ $message }}</div>@enderror
                </div>
                <div class="col-md-3 d-grid"><button class="btn btn-danger" data-loading-text="Removing…"><i class="bi bi-trash"></i>Remove schools</button></div>
            </form>
        </div>
    </div>

    {{-- ================= History ================= --}}
    <div class="tab-pane fade {{ $tab === 'history' ? 'show active' : '' }}" id="tab-history" role="tabpanel">
        <div class="imp-card p-0">
            <div class="list-card">
                @forelse ($batches as $b)
                    <div class="list-item flex-wrap {{ session('import_result') == $b->id ? 'bg-primary-subtle' : '' }}">
                        <span class="stat-icon tone-{{ $b->type === 'school' ? 'primary' : 'accent' }}" style="width:40px;height:40px;border-radius:10px;display:grid;place-items:center"><i class="bi bi-{{ $b->type === 'school' ? 'building' : 'geo-alt' }}"></i></span>
                        <div class="flex-grow-1 min-w-0">
                            <div class="fw-semibold text-truncate">{{ $b->file_name }}</div>
                            <div class="text-xs text-secondary">{{ ucfirst($b->type) }} master @if ($b->district)· <span class="imp-chip"><i class="bi bi-geo"></i>{{ $b->district->label }}</span>@elseif ($b->summary['all_districts'] ?? false)· <span class="imp-chip"><i class="bi bi-map"></i>All districts</span>@endif · {{ $b->created_at->format('d M Y, h:i A') }} · {{ $b->uploader?->name }}</div>
                            <div class="d-flex gap-2 mt-1 text-xs flex-wrap">
                                <span class="badge-soft badge-soft-success">{{ $b->added }} added</span>
                                <span class="badge-soft badge-soft-info">{{ $b->updated }} updated</span>
                                <span class="badge-soft badge-soft-{{ $b->rejected ? 'danger' : 'secondary' }}">{{ $b->rejected }} rejected</span>
                                @if (! empty($b->summary['new_constituencies']))
                                    <span class="badge-soft badge-soft-primary" title="{{ implode(', ', $b->summary['new_constituencies']) }}">{{ count($b->summary['new_constituencies']) }} new AC / PC</span>
                                @endif
                                @if ($b->summary['renamed_count'] ?? 0)
                                    <a class="badge-soft badge-soft-primary" data-bs-toggle="collapse" href="#ren-{{ $b->id }}" role="button" aria-expanded="false">{{ $b->summary['renamed_count'] }} renamed <i class="bi bi-chevron-down"></i></a>
                                @endif
                                @if (count($b->summary['districts'] ?? []) > 1 || ($b->summary['all_districts'] ?? false))
                                    <a class="text-xs" data-bs-toggle="collapse" href="#dis-{{ $b->id }}" role="button" aria-expanded="false">By district <i class="bi bi-chevron-down"></i></a>
                                @endif
                                @if ($b->summary['blocks'] ?? [])
                                    <a class="text-xs" data-bs-toggle="collapse" href="#sum-{{ $b->id }}" role="button" aria-expanded="false">By block <i class="bi bi-chevron-down"></i></a>
                                @endif
                            </div>
                            @if ($b->summary['renamed'] ?? [])
                                <div class="collapse" id="ren-{{ $b->id }}">
                                    <table class="table table-sm imp-table mt-2 mb-0">
                                        <thead><tr><th>Type</th><th>Code</th><th>Old name</th><th>New name</th></tr></thead>
                                        <tbody>
                                            @foreach ($b->summary['renamed'] as $r)
                                                <tr><td class="text-capitalize">{{ $r['type'] }}</td><td>{{ $r['code'] }}</td><td class="imp-old">{{ $r['old'] }}</td><td class="imp-new">{{ $r['new'] }}</td></tr>
                                            @endforeach
                                        </tbody>
                                    </table>
                                </div>
                            @endif
                            @if (count($b->summary['districts'] ?? []) > 1 || ($b->summary['all_districts'] ?? false))
                                <div class="collapse" id="dis-{{ $b->id }}">
                                    <table class="table table-sm imp-table mt-2 mb-0">
                                        <thead><tr><th>District</th><th class="text-end">Added</th><th class="text-end">Updated</th><th class="text-end">Rejected</th><th class="text-end">Uploaded</th></tr></thead>
                                        <tbody>
                                            @foreach ($b->summary['districts'] ?? [] as $s)
                                                <tr><td>{{ $s['name'] }}</td><td class="text-end">{{ $s['added'] }}</td><td class="text-end">{{ $s['updated'] }}</td><td class="text-end">{{ $s['rejected'] }}</td><td class="text-end fw-semibold">{{ $s['added'] + $s['updated'] }}</td></tr>
                                            @endforeach
                                        </tbody>
                                    </table>
                                </div>
                            @endif
                            @if ($b->summary['blocks'] ?? [])
                                <div class="collapse" id="sum-{{ $b->id }}">
                                    <table class="table table-sm imp-table mt-2 mb-0">
                                        <thead><tr><th>Block</th><th class="text-end">Added</th><th class="text-end">Updated</th><th class="text-end">Rejected</th></tr></thead>
                                        <tbody>
                                            @foreach (collect($b->summary['blocks'])->sortBy('name') as $s)
                                                <tr><td>{{ $s['name'] }}</td><td class="text-end">{{ $s['added'] }}</td><td class="text-end">{{ $s['updated'] }}</td><td class="text-end">{{ $s['rejected'] }}</td></tr>
                                            @endforeach
                                        </tbody>
                                    </table>
                                </div>
                            @endif
                        </div>
                        @if ($b->error_file_path)
                            <a href="{{ route('admin.imports.errors', $b) }}" class="btn btn-sm btn-soft-danger"><i class="bi bi-file-earmark-excel"></i>Error list</a>
                        @endif
                    </div>
                @empty
                    <x-empty-state icon="bi-file-earmark-spreadsheet" title="No uploads yet" />
                @endforelse
            </div>
        </div>
        <div class="mt-3">{{ $batches->appends(['tab' => 'history'])->links() }}</div>
    </div>
    </div>
    </div>
</x-layouts.app>
