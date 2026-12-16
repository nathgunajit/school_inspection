<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Models\CrccExtraCluster;
use App\Models\User;
use App\Services\CrccExtraClusters;
use Illuminate\Http\Request;

/**
 * 16-12-2026 (round 59): the "Extra clusters" card of a CRCC's user page. The State Admin, or the District Programmer of
 * the CRCC's district, adds a vacant cluster of that district or removes one (App\Services\CrccExtraClusters).
 */
class CrccExtraClusterController extends Controller
{
    public function __construct(private CrccExtraClusters $extra) {}

    public function store(Request $request, User $user)
    {
        abort_unless($this->extra->canManage($request->user(), $user), 403);
        $data = $request->validate(['cluster_id' => ['required', 'integer', 'min:1']], ['cluster_id.required' => 'Pick a cluster.']);
        $row = $this->extra->add($request->user(), $user, (int) $data['cluster_id']);

        return back()->with('success', $row->cluster->label.' is now an extra cluster of '.$user->name.'.');
    }

    public function destroy(Request $request, User $user, CrccExtraCluster $extra)
    {
        abort_unless($extra->user_id === $user->id && $this->extra->canManage($request->user(), $user), 404);
        $this->extra->end($extra, $request->user());

        return back()->with('success', $extra->cluster?->label.' was removed from '.$user->name.'\'s clusters.');
    }
}
