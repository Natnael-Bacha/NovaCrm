<?php

namespace App\Http\Controllers;

use App\Models\SecurityAlert;
use App\Models\User;
use App\Services\AuditLogger;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;

final class SecurityAlertController extends Controller
{
    public function acknowledge(
        Request $request,
        SecurityAlert $securityAlert,
        AuditLogger $audit,
    ): RedirectResponse {
        if ($securityAlert->status === 'resolved') {
            return redirect()->route('adminDashboard')
                ->with('status', 'This alert has already been resolved.');
        }

        if ($securityAlert->status === 'open') {
            $securityAlert->update([
                'status' => 'acknowledged',
                'acknowledged_by' => $request->user()->id,
                'acknowledged_at' => now(),
            ]);

            $audit->record(
                'security.alert.acknowledged',
                [
                    'alert_id' => $securityAlert->id,
                    'alert_type' => $securityAlert->alert_type,
                    'severity' => $securityAlert->severity,
                ],
                subject: $securityAlert,
                actor: $request->user() instanceof User ? $request->user() : null,
            );
        }

        return redirect()->route('adminDashboard')
            ->with('status', 'Alert acknowledged. Reminder emails have stopped.');
    }

    public function resolve(
        Request $request,
        SecurityAlert $securityAlert,
        AuditLogger $audit,
    ): RedirectResponse {
        if ($securityAlert->status === 'resolved') {
            return redirect()->route('adminDashboard')
                ->with('status', 'This alert has already been resolved.');
        }

        if ($securityAlert->status !== 'acknowledged') {
            return redirect()->route('adminDashboard')
                ->withErrors(['security_alert' => 'Acknowledge this alert before resolving it.']);
        }

        $securityAlert->update([
            'status' => 'resolved',
            'resolved_by' => $request->user()->id,
            'resolved_at' => now(),
        ]);

        $audit->record(
            'security.alert.resolved',
            [
                'alert_id' => $securityAlert->id,
                'alert_type' => $securityAlert->alert_type,
                'severity' => $securityAlert->severity,
            ],
            subject: $securityAlert,
            actor: $request->user() instanceof User ? $request->user() : null,
        );

        return redirect()->route('adminDashboard')
            ->with('status', 'Alert resolved. The action is recorded in the audit log.');
    }
}
