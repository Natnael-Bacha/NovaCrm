@extends('layouts.app')

@section('title', 'Team Activity · NovaCRM')

@section('content')
    <div class="p-4 md:p-6 lg:p-10">
        <div class="mb-6">
            <h1 class="text-2xl md:text-3xl font-bold text-slate-900">Team Activity</h1>
            <p class="mt-2 text-sm text-slate-500">A read-only history of team role changes, registrations, and removals.</p>
        </div>

        <form method="GET" action="{{ route('admin.activity-log') }}" class="mb-6 flex flex-col gap-4 rounded-2xl bg-white p-4 shadow sm:flex-row sm:items-end">
            <div class="sm:flex-1">
                <label for="search" class="mb-1 block text-sm font-medium text-slate-700">Search logs</label>
                <input type="search" id="search" name="search" value="{{ request('search') }}" placeholder="Name, email, role, reason, or IP address" class="w-full rounded-lg border border-slate-300 px-3 py-2 text-sm">
            </div>
            <div>
                <label for="from_date" class="mb-1 block text-sm font-medium text-slate-700">From date</label>
                <input type="date" id="from_date" name="from_date" value="{{ request('from_date') }}" class="rounded-lg border border-slate-300 px-3 py-2 text-sm">
            </div>
            <div>
                <label for="to_date" class="mb-1 block text-sm font-medium text-slate-700">To date</label>
                <input type="date" id="to_date" name="to_date" value="{{ request('to_date') }}" class="rounded-lg border border-slate-300 px-3 py-2 text-sm">
            </div>
            <div class="flex gap-2">
                <button type="submit" class="rounded-lg bg-blue-600 px-4 py-2 text-sm font-medium text-white hover:bg-blue-700">Apply</button>
                <a href="{{ route('admin.activity-log') }}" class="rounded-lg border border-slate-300 px-4 py-2 text-sm font-medium text-slate-700 hover:bg-slate-50">Clear</a>
            </div>
        </form>

        <div class="overflow-hidden rounded-2xl bg-white shadow">
            <div class="overflow-x-auto">
                <table class="w-full min-w-[950px]">
                    <thead class="bg-slate-50">
                        <tr>
                            <th class="px-6 py-4 text-left text-xs font-semibold uppercase tracking-wider text-slate-600">Date</th>
                            <th class="px-6 py-4 text-left text-xs font-semibold uppercase tracking-wider text-slate-600">Changed by</th>
                            <th class="px-6 py-4 text-left text-xs font-semibold uppercase tracking-wider text-slate-600">Team member</th>
                            <th class="px-6 py-4 text-left text-xs font-semibold uppercase tracking-wider text-slate-600">Reason</th>
                            <th class="px-6 py-4 text-left text-xs font-semibold uppercase tracking-wider text-slate-600">Previous role</th>
                            <th class="px-6 py-4 text-left text-xs font-semibold uppercase tracking-wider text-slate-600">New role</th>
                            <th class="px-6 py-4 text-left text-xs font-semibold uppercase tracking-wider text-slate-600">IP address</th>
                        </tr>
                    </thead>
                    <tbody class="divide-y divide-slate-100">
                        @forelse ($activities as $activity)
                            <tr>
                                <td class="whitespace-nowrap px-6 py-4 text-sm text-slate-600">
                                    {{ $activity->created_at?->format('M j, Y H:i') }}
                                </td>
                                <td class="px-6 py-4 text-sm text-slate-700">
                                    {{ $activity->causer?->full_name ?? 'Unknown user' }}
                                </td>
                                <td class="px-6 py-4 text-sm text-slate-700">
                                    {{ $activity->subject?->full_name ?? $activity->getExtraProperty('full_name', 'Deleted user') }}
                                </td>
                                <td class="px-6 py-4 text-sm text-slate-700">
                                    {{ ucfirst($activity->reason ?? '') }}
                                </td>
                                <td class="px-6 py-4 text-sm text-slate-600">
                                    {{ $activity->reason === 'role update' ? ucfirst($activity->getExtraProperty('from', '')) : '' }}
                                </td>
                                <td class="px-6 py-4 text-sm font-medium text-slate-900">
                                    {{ $activity->reason === 'role update'
                                        ? ucfirst($activity->getExtraProperty('to', ''))
                                        : ($activity->reason === 'registration' ? ucfirst($activity->getExtraProperty('role', '')) : '') }}
                                </td>
                                <td class="whitespace-nowrap px-6 py-4 text-sm text-slate-600">
                                    {{ $activity->ip_address ?? '—' }}
                                </td>
                            </tr>
                        @empty
                            <tr>
                                <td colspan="7" class="px-6 py-10 text-center text-sm text-slate-500">
                                    No team activity has been recorded.
                                </td>
                            </tr>
                        @endforelse
                    </tbody>
                </table>
            </div>

            <div class="border-t border-slate-100 px-4 py-3">
                {{ $activities->links('vendor.pagination.custom') }}
            </div>
        </div>
    </div>
@endsection
