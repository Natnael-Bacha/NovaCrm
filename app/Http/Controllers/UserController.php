<?php

namespace App\Http\Controllers;

use App\Actions\RecordRoleChange;
use App\Actions\RecordTeamActivity;
use App\Http\Requests\ChangeSupervisorRequest;
use App\Http\Requests\DeleteUserRequest;
use App\Http\Requests\StoreUserRequest;
use App\Http\Requests\UpdateUserRequest;
use App\Http\Requests\UpdateUserRoleRequest;
use App\Models\Lead;
use App\Models\User;
use App\Services\AuditLogger;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\RedirectResponse;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Hash;
use Illuminate\View\View;

class UserController extends Controller
{
    public function showCreateUser(): View
    {
        $this->authorize('create', User::class);

        return view('user.createUser');
    }

    public function createUser(StoreUserRequest $request): RedirectResponse
    {
        $this->authorize('create', User::class);
        $validated = $request->validated();

        if ($validated['role'] !== 'agent') {
            $validated['supervisor_id'] = null;
        }

        $validated['password'] = Hash::make($validated['password']);
        $validated['must_change_password'] = true;

        $user = DB::transaction(function () use ($validated) {
            $user = User::create($validated);
            app(RecordTeamActivity::class)($user, 'registration', 'Team member registered');

            return $user;
        });

        $user->sendEmailVerificationNotification();

        return back()->with('success', 'User created successfully. A verification email has been sent.');
    }

    public function updateRole(UpdateUserRoleRequest $request, User $user): RedirectResponse
    {
        $this->authorize('update', $user);

        $validated = $request->validated();

        if ($user->role === 'supervisor' && $validated['role'] !== 'supervisor') {

            $agents = $user->agents;

            if ($agents->count() > 0) {
                return redirect()->back()->with([
                    'error' => 'This supervisor has assigned agents. Please reassign them first.',
                    'supervisor_id' => $user->id,
                    'agents' => $agents,
                ]);
            }
        }

        DB::transaction(function () use ($user, $validated) {
            $previousRole = $user->role;
            $attributes = ['role' => $validated['role']];

            $attributes['supervisor_id'] = $validated['role'] === 'agent'
                ? $validated['supervisor_id']
                : null;

            $user->update($attributes);
            app(RecordRoleChange::class)($user, $previousRole);
        });

        return redirect()->back()->with('success', 'Role updated successfully');
    }

    public function updateUser(UpdateUserRequest $request, User $user): RedirectResponse
    {
        $this->authorize('update', $user);

        $validated = $request->validated();
        unset($validated['current_password']);

        if (($validated['role'] ?? null) !== 'agent') {
            $validated['supervisor_id'] = null;
        }

        if (! empty($validated['password'])) {
            $validated['password'] = Hash::make($validated['password']);
        } else {
            unset($validated['password']);
        }

        DB::transaction(function () use ($user, $validated) {
            $previousRole = $user->role;

            $user->update($validated);
            app(RecordRoleChange::class)($user, $previousRole);
        });

        return back()->with('success', 'User updated successfully.');
    }

    public function deleteUser(DeleteUserRequest $request, User $user): RedirectResponse|JsonResponse
    {

        $this->authorize('delete', $user);
        $isAjax = $request->ajax() || $request->wantsJson();

        if ($user->leads()->exists()) {
            if (! $request->new_agent) {
                if ($isAjax) {
                    return response()->json([
                        'requires_reassignment' => true,
                    ]);
                }

                return redirect()->back()->with('warning', 'This user has leads. Please select a new agent to reassign them.');
            }

            $newAgent = User::find($request->new_agent);
            if (! $newAgent) {
                if ($isAjax) {
                    return response()->json([
                        'error' => 'Selected agent does not exist',
                    ], 422);
                }

                return redirect()->back()->with('error', 'Selected agent does not exist.');
            }

            DB::transaction(function () use ($user, $request) {
                $reassignedLeadCount = $user->leads()->count();
                $user->leads()->update(['agent_id' => $request->new_agent]);
                app(AuditLogger::class)->record(
                    'data.bulk_updated',
                    [
                        'model' => Lead::class,
                        'affected_count' => $reassignedLeadCount,
                        'changes' => [
                            'agent_id' => [
                                'old' => $user->id,
                                'new' => (int) $request->new_agent,
                            ],
                        ],
                    ],
                    $user,
                );
                app(RecordTeamActivity::class)($user, 'removal', 'Team member removed');
                $user->delete();
            });

            if ($isAjax) {
                return response()->json([
                    'success' => true,
                    'message' => 'User deleted and leads reassigned successfully',
                ]);
            }

            return redirect()->back()->with('success', 'User deleted and leads reassigned successfully');
        }

        DB::transaction(function () use ($user) {
            app(RecordTeamActivity::class)($user, 'removal', 'Team member removed');
            $user->delete();
        });

        if ($isAjax) {
            return response()->json([
                'success' => true,
                'message' => 'User deleted successfully',
            ]);
        }

        return redirect()->back()->with('success', 'User deleted successfully');
    }

    public function deleteInactiveUser(DeleteUserRequest $request, User $user): RedirectResponse|JsonResponse
    {
        $this->authorize('delete', $user);

        if (! $user->isInactiveForThreeMonths()) {
            $message = 'Only team members inactive for at least 3 months can be removed with this action.';

            if ($request->ajax() || $request->wantsJson()) {
                return response()->json(['error' => $message], 422);
            }

            return redirect()->back()->with('error', $message);
        }

        return $this->deleteUser($request, $user);
    }

    public function changeSupervisors(ChangeSupervisorRequest $request): RedirectResponse
    {

        $this->authorize('changeSupervisor', User::class);
        $validated = $request->validated();

        DB::transaction(function () use ($validated) {
            $affectedAgentCount = User::where('supervisor_id', $validated['old_supervisor'])->count();
            User::where('supervisor_id', $validated['old_supervisor'])
                ->update([
                    'supervisor_id' => $validated['new_supervisor'],
                ]);
            app(AuditLogger::class)->record('data.bulk_updated', [
                'model' => User::class,
                'affected_count' => $affectedAgentCount,
                'changes' => [
                    'supervisor_id' => [
                        'old' => (int) $validated['old_supervisor'],
                        'new' => (int) $validated['new_supervisor'],
                    ],
                ],
            ]);
            app(AuditLogger::class)->record('configuration.changed', [
                'scope' => 'access_control',
                'affected_count' => $affectedAgentCount,
                'changes' => [
                    'supervisor_id' => [
                        'old' => (int) $validated['old_supervisor'],
                        'new' => (int) $validated['new_supervisor'],
                    ],
                ],
            ]);
            app(AuditLogger::class)->record('security.alert', [
                'alert_type' => 'bulk_access_control_changed',
                'changed_fields' => ['supervisor_id'],
                'affected_count' => $affectedAgentCount,
            ]);

            $supervisor = User::findOrFail((int) $validated['old_supervisor']);
            $previousRole = $supervisor->role;

            $supervisor->update([
                'role' => $validated['new_role'],
            ]);

            app(RecordRoleChange::class)($supervisor, $previousRole);
        });

        return redirect()
            ->route('team.index')
            ->with('success', 'Agents reassigned and role updated.');
    }
}
