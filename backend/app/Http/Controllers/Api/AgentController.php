<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Models\Agent;
use App\Services\AuditLogger;
use App\Services\ContactListParser;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

class AgentController extends Controller
{
    public function index(Request $request): JsonResponse
    {
        $perPage = min(100, max(5, (int) $request->integer('per_page', 15)));

        $agents = Agent::query()
            ->with('organization:id,name,status')
            ->when($request->filled('organization_id'), fn ($q) => $q->where('organization_id', $request->integer('organization_id')))
            ->when($request->filled('status') && in_array($request->input('status'), ['active', 'inactive'], true), fn ($q) => $q->where('status', $request->input('status')))
            ->when($request->filled('direction') && in_array($request->input('direction'), ['inbound', 'outbound', 'both'], true), fn ($q) => $q->where('direction', $request->input('direction')))
            ->when($request->filled('call_type') && in_array($request->input('call_type'), ['sip', 'web'], true), fn ($q) => $q->where('call_type', $request->input('call_type')))
            ->when($request->filled('search'), function ($q) use ($request) {
                $term = '%' . $request->string('search') . '%';
                $q->where(function ($sub) use ($term) {
                    $sub->where('name', 'like', $term)
                        ->orWhere('phone_number', 'like', $term)
                        ->orWhere('voice', 'like', $term)
                        ->orWhereHas('organization', fn ($org) => $org->where('name', 'like', $term));
                });
            })
            ->orderByDesc('created_at')
            ->paginate($perPage);

        return response()->json($agents);
    }

    public function store(Request $request): JsonResponse
    {
        $validated = $this->validateAgent($request);
        $agent = Agent::create($validated);
        $agent->load('organization:id,name,status');

        AuditLogger::log(
            action: 'agent.created',
            summary: "Created AI agent {$agent->name} ({$agent->call_type}/{$agent->direction})",
            entityType: 'Agent',
            entityId: $agent->id,
            newValues: $validated,
            request: $request,
        );

        return response()->json(['agent' => $agent], 201);
    }

    public function show(int $id): JsonResponse
    {
        $agent = Agent::with('organization:id,name,status')->findOrFail($id);

        return response()->json(['agent' => $agent]);
    }

    public function update(int $id, Request $request): JsonResponse
    {
        $agent = Agent::findOrFail($id);
        $oldValues = $agent->only(['name', 'organization_id', 'phone_number', 'voice', 'direction', 'call_type', 'status', 'transfer_enabled']);

        $validated = $this->validateAgent($request, isUpdate: true);
        $agent->update($validated);
        $agent->load('organization:id,name,status');

        AuditLogger::log(
            action: 'agent.updated',
            summary: "Updated AI agent {$agent->name}",
            entityType: 'Agent',
            entityId: $agent->id,
            oldValues: $oldValues,
            newValues: $validated,
            request: $request,
        );

        return response()->json(['agent' => $agent]);
    }

    public function destroy(int $id, Request $request): JsonResponse
    {
        $agent = Agent::findOrFail($id);
        $agent->delete();

        AuditLogger::log(
            action: 'agent.deleted',
            summary: "Deleted AI agent {$agent->name}",
            entityType: 'Agent',
            entityId: $agent->id,
            request: $request,
        );

        return response()->json(['message' => 'Agent deleted.']);
    }

    /**
     * @return array<string, mixed>
     */
    private function validateAgent(Request $request, bool $isUpdate = false): array
    {
        $reqRule = $isUpdate ? 'sometimes' : 'required';

        $validated = $request->validate([
            'organization_id' => [$reqRule, 'integer', 'exists:organizations,id'],
            'name' => [$reqRule, 'string', 'max:160'],
            'phone_number' => [$reqRule, 'string', 'regex:' . ContactListParser::E164_REGEX],
            'voice' => [$reqRule, 'string', 'max:64'],
            'languages' => [$reqRule, 'array', 'min:1'],
            'languages.*' => ['string', 'max:24'],
            'direction' => [$reqRule, 'in:inbound,outbound,both'],
            'call_type' => [$reqRule, 'in:sip,web'],
            'status' => ['sometimes', 'in:active,inactive'],
            'sip_uri' => ['nullable', 'string', 'max:255'],
            'system_prompt' => ['nullable', 'string', 'max:4000'],
            'transfer_enabled' => ['sometimes', 'boolean'],
            'transfer_number' => ['nullable', 'string', 'regex:' . ContactListParser::E164_REGEX],
            'transfer_condition' => ['nullable', 'string', 'max:191'],
            'transfer_timeout_seconds' => ['sometimes', 'integer', 'min:5', 'max:120'],
            'warm_transfer' => ['sometimes', 'boolean'],
        ], [
            'phone_number.regex' => 'Agent phone number must be in E.164 format (e.g. +14155550101).',
            'transfer_number.regex' => 'Transfer number must be in E.164 format (e.g. +14155550199).',
        ]);

        if (($validated['transfer_enabled'] ?? false) === true && empty($validated['transfer_number'])) {
            abort(response()->json([
                'message' => 'Transfer number is required when call transfer is enabled.',
                'errors' => ['transfer_number' => ['Transfer number is required when call transfer is enabled.']],
            ], 422));
        }

        return $validated;
    }
}

