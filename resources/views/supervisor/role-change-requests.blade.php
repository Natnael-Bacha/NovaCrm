@extends('layouts.supervisorSideBar')

@section('title', 'Role Change Requests · NovaCRM')

@section('content')
    <main class="flex-1 p-4 md:p-8">
        <div class="mx-auto max-w-6xl">
            <header class="mb-6">
                <h1 class="text-2xl font-bold text-slate-900">Team Role Change Requests</h1>
                <p class="mt-1 text-sm text-slate-600">Requests are sent to an administrator and only take effect after approval.</p>
            </header>

            @if (session('success'))
                <div role="status" class="mb-5 rounded-lg bg-emerald-50 p-4 text-sm text-emerald-800">{{ session('success') }}</div>
            @endif
            @if ($errors->any())
                <div role="alert" class="mb-5 rounded-lg bg-red-50 p-4 text-sm text-red-800">{{ $errors->first() }}</div>
            @endif

            <section class="mb-8 rounded-xl bg-white p-5 shadow-sm">
                <h2 class="mb-4 text-lg font-semibold text-slate-900">Submit a request</h2>
                @if ($teamMembers->isEmpty())
                    <p class="text-sm text-slate-600">There are no team members assigned to you.</p>
                @else
                    @php($selectedTeamMember = $teamMembers->firstWhere('id', old('user_id')))
                    <form method="POST" action="{{ route('supervisor.role-change-requests.store') }}" class="grid gap-4 md:grid-cols-2">
                        @csrf
                        <div>
                            <label for="requestUser" class="mb-1 block text-sm font-medium text-slate-700">Team member</label>
                            <select id="requestUser" name="user_id" required class="w-full rounded-lg border border-slate-300 px-3 py-2">
                                <option value="">Select a team member</option>
                                @foreach ($teamMembers as $teamMember)
                                    <option value="{{ $teamMember->id }}" data-current-role="{{ $teamMember->role }}" @selected(old('user_id') == $teamMember->id)>
                                        {{ $teamMember->full_name }} ({{ ucfirst($teamMember->role) }})
                                    </option>
                                @endforeach
                            </select>
                        </div>
                        <div>
                            <label for="requestedRole" class="mb-1 block text-sm font-medium text-slate-700">Requested role</label>
                            <select id="requestedRole" name="role" required class="w-full rounded-lg border border-slate-300 px-3 py-2">
                                <option value="">Select a role</option>
                                @foreach (['supervisor', 'agent', 'collector'] as $role)
                                    @if ($selectedTeamMember?->role !== $role)
                                    <option value="{{ $role }}" @selected(old('role') === $role)>{{ ucfirst($role) }}</option>
                                    @endif
                                @endforeach
                            </select>
                        </div>
                        <div>
                            <label for="requestPassword" class="mb-1 block text-sm font-medium text-slate-700">Your password</label>
                            <input id="requestPassword" type="password" name="current_password" required autocomplete="current-password" class="w-full rounded-lg border border-slate-300 px-3 py-2">
                        </div>
                        <div class="flex items-end">
                            <button type="submit" class="rounded-lg bg-blue-800 px-5 py-2 font-medium text-white hover:bg-blue-900">Send request</button>
                        </div>
                    </form>
                @endif
                <p class="mt-3 text-xs text-slate-500">Admin cannot be requested. Your password is used only to verify this request and is never stored.</p>
            </section>

            <section class="overflow-hidden rounded-xl bg-white shadow-sm">
                <div class="border-b border-slate-200 px-5 py-4">
                    <h2 class="text-lg font-semibold text-slate-900">Your requests</h2>
                </div>
                <div class="overflow-x-auto">
                    <table class="w-full min-w-[680px]">
                        <thead class="bg-slate-50 text-left text-xs uppercase tracking-wide text-slate-600">
                            <tr>
                                <th class="px-5 py-3">Submitted</th>
                                <th class="px-5 py-3">Team member</th>
                                <th class="px-5 py-3">Requested role</th>
                                <th class="px-5 py-3">Status</th>
                                <th class="px-5 py-3">Reviewed by</th>
                            </tr>
                        </thead>
                        <tbody class="divide-y divide-slate-100 text-sm">
                            @forelse ($requests as $roleChangeRequest)
                                <tr>
                                    <td class="px-5 py-4 text-slate-600">{{ $roleChangeRequest->created_at->format('M j, Y H:i') }}</td>
                                    <td class="px-5 py-4 font-medium text-slate-800">{{ $roleChangeRequest->user?->full_name ?? 'Deleted user' }}</td>
                                    <td class="px-5 py-4 text-slate-700">{{ ucfirst($roleChangeRequest->requested_role) }}</td>
                                    <td class="px-5 py-4">
                                        <span class="rounded-full px-3 py-1 text-xs font-medium {{ $roleChangeRequest->status === 'approved' ? 'bg-emerald-100 text-emerald-800' : ($roleChangeRequest->status === 'rejected' ? 'bg-red-100 text-red-800' : 'bg-amber-100 text-amber-800') }}">
                                            {{ ucfirst($roleChangeRequest->status) }}
                                        </span>
                                    </td>
                                    <td class="px-5 py-4 text-slate-600">{{ $roleChangeRequest->reviewer?->full_name ?? '—' }}</td>
                                </tr>
                            @empty
                                <tr><td colspan="5" class="px-5 py-8 text-center text-slate-500">No role change requests yet.</td></tr>
                            @endforelse
                        </tbody>
                    </table>
                </div>
                <div class="border-t border-slate-100 px-5 py-3">{{ $requests->links('vendor.pagination.custom') }}</div>
            </section>
        </div>
    </main>
    <script>
        const requestUserSelect = document.getElementById('requestUser');
        const requestedRoleSelect = document.getElementById('requestedRole');
        const availableRoles = ['supervisor', 'agent', 'collector'];

        function updateAvailableRoles() {
            const selectedUser = requestUserSelect.options[requestUserSelect.selectedIndex];
            const currentRole = selectedUser ? selectedUser.dataset.currentRole : null;
            const previouslySelectedRole = requestedRoleSelect.value;

            requestedRoleSelect.replaceChildren(new Option('Select a role', ''));

            for (const role of availableRoles) {
                if (role === currentRole) {
                    continue;
                }

                requestedRoleSelect.add(new Option(
                    role.charAt(0).toUpperCase() + role.slice(1),
                    role
                ));
            }

            if (previouslySelectedRole !== currentRole && availableRoles.includes(previouslySelectedRole)) {
                requestedRoleSelect.value = previouslySelectedRole;
            }
        }

        requestUserSelect.addEventListener('change', updateAvailableRoles);
        updateAvailableRoles();
    </script>
@endsection
