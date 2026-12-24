<?php

namespace App\Http\Controllers\Api\V1;

use App\Http\Controllers\Controller;
use App\Models\PublicationDelegation;
use App\Models\User;
use App\Services\AuditLogger;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Validator;

class PublicationDelegationController extends Controller
{
    private function authorizeChief(Request $request): void
    {
        abort_unless($request->user()?->isEditorInChief(), 403);
    }

    public function index(Request $request): JsonResponse
    {
        $this->authorizeChief($request);
        $delegations = PublicationDelegation::with(['journalist', 'grantedBy', 'revokedBy'])
            ->latest()
            ->paginate(20);

        return response()->json($delegations);
    }

    public function store(Request $request): JsonResponse
    {
        $this->authorizeChief($request);
        $validator = Validator::make($request->all(), [
            'journalist_id' => ['required', 'integer', 'exists:users,id'],
            'scope' => ['required', 'array:operations,global,section_ids,category_ids'],
            'scope.operations' => ['required', 'array', 'size:1'],
            'scope.operations.*' => ['required', 'in:publish'],
            'scope.global' => ['required', 'boolean'],
            'scope.section_ids' => ['sometimes', 'array'],
            'scope.section_ids.*' => ['integer', 'distinct', 'exists:sections,id'],
            'scope.category_ids' => ['sometimes', 'array'],
            'scope.category_ids.*' => ['integer', 'distinct', 'exists:categories,id'],
            'starts_at' => ['nullable', 'date'],
            'expires_at' => ['nullable', 'date'],
        ]);
        $validator->after(function ($validator) use ($request): void {
            $scope = $request->input('scope', []);
            if (! is_array($scope)) {
                return;
            }

            $isGlobal = in_array($scope['global'] ?? null, [true, 1, '1'], true);
            if ($isGlobal && (array_key_exists('section_ids', $scope) || array_key_exists('category_ids', $scope))) {
                $validator->errors()->add('scope', 'Global scope cannot include section or category filters.');
            }

            if (! $isGlobal && empty($scope['section_ids']) && empty($scope['category_ids'])) {
                $validator->errors()->add('scope', 'A restricted scope must include section_ids or category_ids.');
            }

            $startsAt = $request->input('starts_at');
            $expiresAt = $request->input('expires_at');
            if (
                $expiresAt !== null &&
                $startsAt !== null &&
                ! $validator->errors()->has('starts_at') &&
                ! $validator->errors()->has('expires_at') &&
                Carbon::parse($expiresAt)->lessThanOrEqualTo(Carbon::parse($startsAt))
            ) {
                $validator->errors()->add('expires_at', 'The expiration must be after the start date.');
            }

            if (
                $expiresAt !== null &&
                $startsAt === null &&
                ! $validator->errors()->has('expires_at') &&
                Carbon::parse($expiresAt)->lessThanOrEqualTo(now())
            ) {
                $validator->errors()->add('expires_at', 'The expiration must be in the future when no start date is provided.');
            }
        });
        $data = $validator->validate();
        $journalist = User::findOrFail($data['journalist_id']);
        abort_unless($journalist->roles()->where('name', 'journalist')->exists() && $journalist->is_active, 422);
        $delegation = DB::transaction(function () use ($data, $journalist, $request): PublicationDelegation {
            $delegation = PublicationDelegation::create([
                'journalist_id' => $journalist->id,
                'granted_by' => $request->user()->id,
                'scope' => $data['scope'],
                'starts_at' => $data['starts_at'] ?? now(),
                'expires_at' => $data['expires_at'] ?? null,
            ]);
            app(AuditLogger::class)->log('delegation.granted', $delegation, ['scope' => $delegation->scope], null, [
                'journalist_id' => $journalist->id,
                'starts_at' => $delegation->starts_at->toISOString(),
                'expires_at' => $delegation->expires_at?->toISOString(),
            ], $request);

            return $delegation;
        });

        return response()->json(['data' => $delegation->load(['journalist', 'grantedBy'])], 201);
    }

    public function revoke(Request $request, PublicationDelegation $delegation): JsonResponse
    {
        $this->authorizeChief($request);
        abort_if($delegation->revoked_at !== null, 422, 'Delegation is already revoked.');
        $delegation = DB::transaction(function () use ($delegation, $request): PublicationDelegation {
            $oldValues = $delegation->only(['revoked_at', 'revoked_by']);
            $delegation->update([
                'revoked_at' => now(),
                'revoked_by' => $request->user()->id,
            ]);
            app(AuditLogger::class)->log(
                'delegation.revoked',
                $delegation,
                null,
                $oldValues,
                $delegation->only(['revoked_at', 'revoked_by']),
                $request,
            );

            return $delegation;
        });

        return response()->json(['data' => $delegation->fresh(['journalist', 'revokedBy'])]);
    }
}
