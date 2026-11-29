@extends('layouts.app')

@section('title', 'Role Change Requests · NovaCRM')

@section('content')
    <div class="p-4 md:p-6 lg:p-10">
        <div class="mb-6">
            <h1 class="text-2xl font-bold text-slate-900">Role Change Requests</h1>
            <p class="mt-1 text-sm text-slate-600">Review supervisor requests. Approval applies the requested role immediately.</p>
        </div>

        @if (session('success'))
            <div role="status" class="mb-5 rounded-lg bg-emerald-50 p-4 text-sm text-emerald-800">{{ session('success') }}</div>
        @endif
        @if ($errors->any())
            <div role="alert" class="mb-5 rounded-lg bg-red-50 p-4 text-sm text-red-800">{{ $errors->first() }}</div>
        @endif

        <div class="overflow-hidden rounded-xl bg-white shadow-sm">
            <div class="overflow-x-auto">
                <table class="w-full min-w-[900px]">
                    <thead class="bg-slate-50 text-left text-xs uppercase tracking-wide text-slate-600">
                        <tr>
                            <th class="px-5 py-3">Submitted</th>
                            <th class="px-5 py-3">Requested by</th>
                            <th class="px-5 py-3">Team member</th>
                            <th class="px-5 py-3">Current role</th>
                            <th class="px-5 py-3">Requested role</th>
                            <th class="px-5 py-3">Status / action</th>
                        </tr>
                    </thead>
                    <tbody class="divide-y divide-slate-100 text-sm">
                        @forelse ($requests as $roleChangeRequest)
                            <tr>
                                <td class="px-5 py-4 text-slate-600">{{ $roleChangeRequest->created_at->format('M j, Y H:i') }}</td>
                                <td class="px-5 py-4 text-slate-700">{{ $roleChangeRequest->requester?->full_name ?? 'Deleted user' }}</td>
                                <td class="px-5 py-4 font-medium text-slate-800">{{ $roleChangeRequest->user?->full_name ?? 'Deleted user' }}</td>
                                <td class="px-5 py-4 text-slate-600">{{ ucfirst($roleChangeRequest->user?->role ?? 'unknown') }}</td>
                                <td class="px-5 py-4 text-slate-700">{{ ucfirst($roleChangeRequest->requested_role) }}</td>
                                <td class="px-5 py-4">
                                    @if ($roleChangeRequest->status === 'pending')
                                        <form method="POST" action="{{ route('admin.role-change-requests.approve', $roleChangeRequest) }}" class="min-w-[20rem]">
                                            @csrf
                                            @method('PUT')
                                            <label class="sr-only" for="approvalPassword-{{ $roleChangeRequest->id }}">Your password</label>
                                            <input id="approvalPassword-{{ $roleChangeRequest->id }}" type="password" name="current_password" required autocomplete="current-password" aria-label="Your password to review the request" placeholder="Your password" class="w-full rounded-lg border border-slate-300 px-3 py-2">
                                            <div class="mt-2 flex items-center gap-3">
                                                <button type="submit" formaction="{{ route('admin.role-change-requests.approve', $roleChangeRequest) }}" class="rounded-lg bg-emerald-700 px-3 py-2 font-medium text-white hover:bg-emerald-800">Approve</button>
                                                <button type="submit" formaction="{{ route('admin.role-change-requests.reject', $roleChangeRequest) }}" class="text-sm font-medium text-red-700 hover:text-red-900">Reject</button>
                                            </div>
                                        </form>
                                    @else
                                        <span class="font-medium {{ $roleChangeRequest->status === 'approved' ? 'text-emerald-700' : 'text-red-700' }}">
                                            {{ ucfirst($roleChangeRequest->status) }}
                                        </span>
                                        <span class="ml-1 text-xs text-slate-500">
                                            {{ $roleChangeRequest->reviewed_by ? 'by '.($roleChangeRequest->reviewer?->full_name ?? 'Deleted user') : '' }}
                                        </span>
                                    @endif
                                </td>
                            </tr>
                        @empty
                            <tr><td colspan="6" class="px-5 py-10 text-center text-slate-500">No role change requests have been submitted.</td></tr>
                        @endforelse
                    </tbody>
                </table>
            </div>
            <div class="border-t border-slate-100 px-5 py-3">{{ $requests->links('vendor.pagination.custom') }}</div>
        </div>
    </div>
@endsection
