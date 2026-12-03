@extends('layouts.app')

@section('title', 'Audit Log · NovaCRM')

@section('content')
    <div class="p-4 md:p-6 lg:p-10">
        <div class="mb-6">
            <h1 class="text-2xl md:text-3xl font-bold text-slate-900">Audit Log</h1>
            <p class="mt-2 text-sm text-slate-500">Read-only record of authentication, access, administration, and data changes.</p>
        </div>

        <form method="GET" action="{{ route('admin.activity-log') }}" class="mb-6 flex flex-col gap-4 rounded-2xl bg-white p-4 shadow sm:flex-row sm:items-end">
            <div class="sm:flex-1">
                <label for="search" class="mb-1 block text-sm font-medium text-slate-700">Search logs</label>
                <input type="search" id="search" name="search" value="{{ request('search') }}" placeholder="Username, action, details, or IP address" class="w-full rounded-lg border border-slate-300 px-3 py-2 text-sm">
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
                            <th class="px-6 py-4 text-left text-xs font-semibold uppercase tracking-wider text-slate-600">Timestamp</th>
                            <th class="px-6 py-4 text-left text-xs font-semibold uppercase tracking-wider text-slate-600">Username</th>
                            <th class="px-6 py-4 text-left text-xs font-semibold uppercase tracking-wider text-slate-600">IP address</th>
                            <th class="px-6 py-4 text-left text-xs font-semibold uppercase tracking-wider text-slate-600">Action performed</th>
                            <th class="px-6 py-4 text-left text-xs font-semibold uppercase tracking-wider text-slate-600">Details</th>
                        </tr>
                    </thead>
                    <tbody class="divide-y divide-slate-100">
                        @forelse ($activities as $activity)
                            <tr>
                                <td class="whitespace-nowrap px-6 py-4 text-sm text-slate-600">
                                    {{ $activity->created_at?->format('Y-m-d H:i:s') }}
                                </td>
                                <td class="px-6 py-4 text-sm text-slate-700">
                                    {{ $activity->actor_username ?? $activity->causer?->email ?? $activity->causer?->full_name ?? 'Unauthenticated' }}
                                </td>
                                <td class="whitespace-nowrap px-6 py-4 text-sm text-slate-600">
                                    {{ $activity->ip_address ?? '—' }}
                                </td>
                                <td class="px-6 py-4 text-sm font-medium text-slate-900">
                                    {{ $activity->description }}
                                </td>
                                <td class="max-w-xl break-words px-6 py-4 text-sm text-slate-600">
                                    <span class="font-medium">{{ $activity->event ?? $activity->log_name }}</span>
                                    @if ($activity->properties && $activity->properties->isNotEmpty())
                                        <pre class="mt-1 whitespace-pre-wrap font-sans text-xs">{{ $activity->properties->toJson(JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE) }}</pre>
                                    @endif
                                </td>
                            </tr>
                        @empty
                            <tr>
                                <td colspan="5" class="px-6 py-10 text-center text-sm text-slate-500">
                                    No audit activity has been recorded.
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
