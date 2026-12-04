<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Models\MobileChangeRequest;
use App\Models\User;
use App\Services\AuditLogger;
use App\Services\JurisdictionService;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;

/**
 * Mobile number change approval (PRD 6.3). State Admin: every request. Since 03-12-2026 also the District Programmer
 * (Block and Cluster officers of their district) and the Block MIS (Cluster officers of their block): the same officers
 * as their User List (JurisdictionService::managedUsers() / managesUser()).
 */
class MobileRequestController extends Controller
{
    public function __construct(private JurisdictionService $j) {}

    public function index(Request $request)
    {
        $actor = $request->user();

        return view('admin.mobile-requests', [
            'requests' => MobileChangeRequest::with('user.designation')
                ->when(! $actor->isStateAdmin(), fn ($q) => $q->whereIn('user_id', $this->j->managedUsers($actor)->select('users.id')))
                ->orderByRaw("CASE WHEN status = 'pending' THEN 0 ELSE 1 END")->latest()->latest('id')
                ->paginate(config('inspection.per_page')),
        ]);
    }

    public function decide(Request $request, MobileChangeRequest $mobileRequest)
    {
        $actor = $request->user();
        abort_unless($actor->isStateAdmin() || ($mobileRequest->user && $this->j->managesUser($actor, $mobileRequest->user)), 403);
        abort_unless($mobileRequest->status === 'pending', 422);
        $data = $request->validate(['decision' => ['required', 'in:approved,rejected']]);

        if ($data['decision'] === 'approved' && User::where('mobile', $mobileRequest->new_mobile)->exists()) {
            return back()->with('error', 'That mobile number is already registered to another account.');
        }

        DB::transaction(function () use ($request, $mobileRequest, $data) {
            $mobileRequest->update(['status' => $data['decision'], 'decided_by' => $request->user()->id, 'decided_at' => now()]);
            if ($data['decision'] === 'approved') {
                $mobileRequest->user->update(['mobile' => $mobileRequest->new_mobile]);
            }
        });
        AuditLogger::log('mobile_change_'.$data['decision'], $mobileRequest->user, ['old' => $mobileRequest->old_mobile, 'new' => $mobileRequest->new_mobile]);

        return back()->with('success', 'Mobile change request '.$data['decision'].'.');
    }
}
