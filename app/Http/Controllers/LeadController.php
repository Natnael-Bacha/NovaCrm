<?php

namespace App\Http\Controllers;

use App\Http\Requests\DeleteInactiveLeadRequest;
use App\Http\Requests\StoreLeadRequest;
use App\Http\Requests\UpdateLeadRequest;
use App\Http\Requests\UpdateLeadStatusRequest;
use App\Models\Deal;
use App\Models\Lead;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\RedirectResponse;
use Illuminate\Support\Facades\DB;

class LeadController extends Controller
{
    public function createLead(StoreLeadRequest $request): RedirectResponse
    {
        $this->authorize('create', Lead::class);
        $validated = $request->validated();
        Lead::create($validated);

        return redirect()->back()
            ->with('success', 'Lead created successfully.');
    }

    public function updateLead(UpdateLeadRequest $request, Lead $lead): RedirectResponse
    {
        $this->authorize('update', $lead);
        $validated = $request->validated();
        $lead->update($validated);

        return redirect()->back()
            ->with('success', 'Lead updated successfully.');
    }

    public function updateLeadStatus(UpdateLeadStatusRequest $request, Lead $lead): JsonResponse
    {
        $this->authorize('update', $lead);

        $validated = $request->validated();

        $lead->update([
            'current_stage' => $validated['current_stage'],
        ]);

        return response()->json([
            'success' => true,
            'message' => 'Lead stage updated successfully',
            'current_stage' => $lead->current_stage,
        ]);
    }

    public function deleteLead(Lead $lead): RedirectResponse
    {
        $this->authorize('delete', $lead);

        DB::transaction(function () use ($lead) {
            Deal::where('lead_id', $lead->id)->get()->each(
                fn (Deal $deal) => $deal->delete(),
            );

            $lead->delete();
        });

        return redirect()->back()
            ->with('success', 'Lead deleted successfully.');
    }

    public function deleteInactiveLead(DeleteInactiveLeadRequest $request, Lead $lead): RedirectResponse|JsonResponse
    {
        $this->authorize('delete', $lead);

        if (! $lead->isInactiveForOneYear()) {
            $message = 'Only leads inactive for at least 1 year can be removed with this action.';

            if ($request->ajax() || $request->wantsJson()) {
                return response()->json(['error' => $message], 422);
            }

            return redirect()->back()->with('error', $message);
        }

        return $this->deleteLead($lead);
    }
}
