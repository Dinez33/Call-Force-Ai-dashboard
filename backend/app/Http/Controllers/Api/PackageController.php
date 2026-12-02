<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Models\Package;
use App\Services\AuditLogger;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Str;

class PackageController extends Controller
{
    public function index(Request $request): JsonResponse
    {
        $packages = Package::query()
            ->withCount('purchases')
            ->withSum(['purchases as completed_revenue_cents' => fn ($q) => $q->where('status', 'completed')], 'amount_cents')
            ->when($request->filled('status') && in_array($request->input('status'), ['active', 'inactive'], true), fn ($q) => $q->where('status', $request->input('status')))
            ->when($request->filled('search'), function ($q) use ($request) {
                $term = '%' . $request->string('search') . '%';
                $q->where(fn ($sub) => $sub->where('name', 'like', $term)->orWhere('description', 'like', $term));
            })
            ->orderBy('sort_order')
            ->orderBy('price_cents')
            ->get();

        return response()->json(['packages' => $packages]);
    }

    public function store(Request $request): JsonResponse
    {
        $validated = $request->validate([
            'name' => ['required', 'string', 'max:120'],
            'description' => ['nullable', 'string', 'max:1000'],
            'price_cents' => ['required', 'integer', 'min:100'],
            'currency' => ['nullable', 'string', 'size:3'],
            'credits_given' => ['required', 'integer', 'min:1'],
            'status' => ['nullable', 'in:active,inactive'],
            'sort_order' => ['nullable', 'integer', 'min:0'],
        ]);

        $baseSlug = Str::slug($validated['name']) ?: 'package';
        $slug = $baseSlug;
        $i = 1;
        while (Package::where('slug', $slug)->exists()) {
            $slug = "{$baseSlug}-{$i}";
            $i++;
        }

        $package = Package::create([
            'name' => $validated['name'],
            'slug' => $slug,
            'description' => $validated['description'] ?? null,
            'price_cents' => $validated['price_cents'],
            'currency' => strtoupper($validated['currency'] ?? 'USD'),
            'credits_given' => $validated['credits_given'],
            'status' => $validated['status'] ?? 'active',
            'sort_order' => $validated['sort_order'] ?? 0,
        ]);

        AuditLogger::log(
            action: 'package.created',
            summary: "Created credit package {$package->name} ({$package->credits_given} credits)",
            entityType: 'Package',
            entityId: $package->id,
            newValues: $package->toArray(),
            request: $request,
        );

        return response()->json(['package' => $package], 201);
    }

    public function update(int $id, Request $request): JsonResponse
    {
        $package = Package::findOrFail($id);
        $old = $package->only(['name', 'price_cents', 'credits_given', 'status']);

        $validated = $request->validate([
            'name' => ['sometimes', 'required', 'string', 'max:120'],
            'description' => ['nullable', 'string', 'max:1000'],
            'price_cents' => ['sometimes', 'integer', 'min:100'],
            'currency' => ['sometimes', 'string', 'size:3'],
            'credits_given' => ['sometimes', 'integer', 'min:1'],
            'status' => ['sometimes', 'in:active,inactive'],
            'sort_order' => ['sometimes', 'integer', 'min:0'],
        ]);

        if (isset($validated['currency'])) {
            $validated['currency'] = strtoupper($validated['currency']);
        }

        $package->update($validated);

        AuditLogger::log(
            action: 'package.updated',
            summary: "Updated package {$package->name}",
            entityType: 'Package',
            entityId: $package->id,
            oldValues: $old,
            newValues: $validated,
            request: $request,
        );

        return response()->json(['package' => $package->fresh()]);
    }

    public function destroy(int $id, Request $request): JsonResponse
    {
        $package = Package::withCount('purchases')->findOrFail($id);

        if ($package->purchases_count > 0) {
            return response()->json([
                'message' => 'Cannot delete a package that has purchase history. Deactivate it instead.',
            ], 422);
        }

        $package->delete();

        AuditLogger::log(
            action: 'package.deleted',
            summary: "Deleted package {$package->name}",
            entityType: 'Package',
            entityId: $package->id,
            request: $request,
        );

        return response()->json(['message' => 'Package deleted.']);
    }
}

