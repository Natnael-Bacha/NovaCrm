<?php

namespace App\Http\Controllers;

use App\Actions\RecordRoleChange;
use App\Http\Requests\ApproveRoleChangeRequest;
use App\Http\Requests\StoreRoleChangeRequest;
use App\Models\RoleChangeRequest;
use App\Models\User;
use Illuminate\Http\RedirectResponse;
use Illuminate\Support\Facades\DB;
use Illuminate\View\View;

class RoleChangeRequestController extends Controller
{
    public function supervisorIndex(): View
    {
        $supervisor = request()->user();
        $teamMembers = $supervisor->agents()
            ->where('role', '!=', 'admin')
            ->orderBy('full_name')
            ->get(['id', 'full_name', 'role']);

        $requests = RoleChangeRequest::query()
            ->where('requested_by', $supervisor->id)
            ->with(['user', 'reviewer'])
            ->latest()
            ->paginate(15);

        return view('supervisor.role-change-requests', compact('teamMembers', 'requests'));
    }

    public function store(StoreRoleChangeRequest $request): RedirectResponse
    {
        $validated = $request->validated();
        $supervisor = $request->user();

        DB::transaction(function () use ($validated, $supervisor) {
            $teamMember = User::query()
                ->whereKey($validated['user_id'])
                ->where('supervisor_id', $supervisor->id)
                ->where('role', '!=', 'admin')
                ->lockForUpdate()
                ->firstOrFail();

            if ($teamMember->role === $validated['role']) {
                abort(422, 'The requested role is already assigned.');
            }

            if ($teamMember->role === 'supervisor'
                && $validated['role'] !== 'supervisor'
                && $teamMember->agents()->exists()) {
                abort(422, "Reassign this team member's agents before requesting a different role.");
            }

            $hasPendingRequest = RoleChangeRequest::query()
                ->where('user_id', $teamMember->id)
                ->where('status', 'pending')
                ->exists();

            if ($hasPendingRequest) {
                abort(422, 'A pending role change request already exists for this team member.');
            }

            RoleChangeRequest::create([
                'requested_by' => $supervisor->id,
                'user_id' => $teamMember->id,
                'requested_role' => $validated['role'],
                'status' => 'pending',
            ]);
        });

        return back()->with('success', 'Role change request sent to an administrator.');
    }

    public function adminIndex(): View
    {
        $requests = RoleChangeRequest::query()
            ->with(['requester', 'user'])
            ->latest()
            ->paginate(25);

        return view('admin.role-change-requests', compact('requests'));
    }

    public function approve(
        ApproveRoleChangeRequest $request,
        RoleChangeRequest $roleChangeRequest,
        RecordRoleChange $recordRoleChange,
    ): RedirectResponse {
        DB::transaction(function () use ($request, $roleChangeRequest, $recordRoleChange) {
            $roleChangeRequest = RoleChangeRequest::query()
                ->lockForUpdate()
                ->findOrFail($roleChangeRequest->id);

            if ($roleChangeRequest->status !== 'pending') {
                abort(422, 'This role change request has already been reviewed.');
            }

            $teamMember = User::query()
                ->lockForUpdate()
                ->findOrFail($roleChangeRequest->user_id);

            if ($teamMember->role === 'admin'
                || ! in_array($roleChangeRequest->requested_role, ['supervisor', 'agent', 'collector'], true)) {
                abort(422, 'A supervisor cannot request an admin role.');
            }

            if ($teamMember->role === 'supervisor'
                && $roleChangeRequest->requested_role !== 'supervisor'
                && $teamMember->agents()->exists()) {
                abort(422, "Reassign this supervisor's agents before approving the request.");
            }

            $previousRole = $teamMember->role;
            $teamMember->update([
                'role' => $roleChangeRequest->requested_role,
                'supervisor_id' => $roleChangeRequest->requested_role === 'agent'
                    ? $teamMember->supervisor_id
                    : null,
            ]);

            $recordRoleChange($teamMember, $previousRole);

            $roleChangeRequest->update([
                'status' => 'approved',
                'reviewed_by' => $request->user()->id,
                'reviewed_at' => now(),
            ]);
        });

        return back()->with('success', 'Role change request approved.');
    }

    public function reject(
        ApproveRoleChangeRequest $request,
        RoleChangeRequest $roleChangeRequest,
    ): RedirectResponse {
        DB::transaction(function () use ($request, $roleChangeRequest) {
            $roleChangeRequest = RoleChangeRequest::query()
                ->lockForUpdate()
                ->findOrFail($roleChangeRequest->id);

            if ($roleChangeRequest->status !== 'pending') {
                abort(422, 'This role change request has already been reviewed.');
            }

            $roleChangeRequest->update([
                'status' => 'rejected',
                'reviewed_by' => $request->user()->id,
                'reviewed_at' => now(),
            ]);
        });

        return back()->with('success', 'Role change request rejected.');
    }
}
