<?php

namespace App\Http\Controllers\Api\V1;

use App\Http\Controllers\Controller;
use App\Models\User;
use App\Services\AuditLogger;
use App\Services\EditorialAccessProvisioner;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Hash;

class JournalistController extends Controller
{
    private function authorizeAdmin(Request $request): void
    {
        $user = $request->user();
        abort_unless($user?->isAdmin() && $user->hasPermission('journalists.manage'), 403);
    }

    private function protectAdmin(User $user): void
    {
        abort_if($user->isAdmin(), 403, 'The administrator account cannot be modified this way.');
    }

    public function index(Request $request): JsonResponse
    {
        $this->authorizeAdmin($request);
        $journalists = User::withTrashed()
            ->whereHas('roles', fn ($query) => $query->where('name', 'journalist'))
            ->with(['roles', 'articles'])
            ->latest()
            ->paginate(20);

        return response()->json($journalists);
    }

    public function store(Request $request, EditorialAccessProvisioner $provisioner): JsonResponse
    {
        $this->authorizeAdmin($request);
        $data = $request->validate([
            'name' => ['required', 'string', 'max:255'],
            'email' => ['required', 'email', 'max:255', 'unique:users,email'],
            'password' => ['required', 'string', 'min:8', 'max:255'],
        ]);
        $journalist = DB::transaction(function () use ($data, $provisioner, $request): User {
            $role = $provisioner->provisionJournalistRole();
            $journalist = User::create([
                ...$data,
                'password' => Hash::make($data['password']),
                'is_active' => true,
            ]);
            $journalist->roles()->attach($role);
            app(AuditLogger::class)->log('journalist.created', $journalist, null, null, [
                'name' => $journalist->name,
                'email' => $journalist->email,
                'is_active' => true,
                'role' => $role->name,
            ], $request);

            return $journalist;
        });

        return response()->json(['data' => $journalist->load('roles')], 201);
    }

    public function show(Request $request, int $journalist): JsonResponse
    {
        $this->authorizeAdmin($request);
        $user = User::withTrashed()->with(['roles', 'articles'])->findOrFail($journalist);
        abort_unless($user->roles()->where('name', 'journalist')->exists(), 404);

        return response()->json(['data' => $user]);
    }

    public function update(Request $request, int $journalist): JsonResponse
    {
        $this->authorizeAdmin($request);
        $user = User::withTrashed()->findOrFail($journalist);
        abort_unless($user->roles()->where('name', 'journalist')->exists(), 404);
        $this->protectAdmin($user);
        $data = $request->validate([
            'name' => ['sometimes', 'string', 'max:255'],
            'email' => ['sometimes', 'email', 'max:255', 'unique:users,email,'.$user->id],
            'password' => ['sometimes', 'string', 'min:8', 'max:255'],
        ]);
        if (isset($data['password'])) {
            $data['password'] = Hash::make($data['password']);
        }
        $user = DB::transaction(function () use ($data, $user, $request): User {
            $requestedFields = array_values(array_diff(array_keys($data), ['password']));
            $oldValues = $user->only($requestedFields);
            $user->update($data);
            $changedFields = array_intersect($requestedFields, array_keys($user->getChanges()));
            app(AuditLogger::class)->log(
                'journalist.updated',
                $user,
                ['password_changed' => array_key_exists('password', $data)],
                array_intersect_key($oldValues, array_flip($changedFields)),
                $user->only($changedFields),
                $request,
            );

            return $user;
        });

        return response()->json(['data' => $user->fresh(['roles'])]);
    }

    public function deactivate(Request $request, int $journalist): JsonResponse
    {
        $this->authorizeAdmin($request);
        $user = User::findOrFail($journalist);
        abort_unless($user->roles()->where('name', 'journalist')->exists(), 404);
        $this->protectAdmin($user);
        $user = DB::transaction(function () use ($user, $request): User {
            $oldValues = $user->only(['is_active']);
            $user->update(['is_active' => false]);
            $user->tokens()->delete();
            app(AuditLogger::class)->log(
                'journalist.deactivated',
                $user,
                null,
                $oldValues,
                $user->only(['is_active']),
                $request,
            );

            return $user;
        });

        return response()->json(['data' => $user->fresh()]);
    }

    public function reactivate(Request $request, int $journalist): JsonResponse
    {
        $this->authorizeAdmin($request);
        $user = User::withTrashed()->findOrFail($journalist);
        abort_unless($user->roles()->where('name', 'journalist')->exists(), 404);
        $this->protectAdmin($user);
        $user = DB::transaction(function () use ($user, $request): User {
            $oldValues = [
                'is_active' => $user->is_active,
                'removed_at' => $user->removed_at,
                'deleted_at' => $user->deleted_at,
            ];
            if ($user->trashed()) {
                $user->restore();
            }
            $user->update(['is_active' => true, 'removed_at' => null]);
            app(AuditLogger::class)->log(
                'journalist.reactivated',
                $user,
                null,
                $oldValues,
                [
                    'is_active' => $user->is_active,
                    'removed_at' => $user->removed_at,
                    'deleted_at' => $user->deleted_at,
                ],
                $request,
            );

            return $user;
        });

        return response()->json(['data' => $user->fresh()]);
    }

    public function remove(Request $request, int $journalist): JsonResponse
    {
        $this->authorizeAdmin($request);
        $user = User::findOrFail($journalist);
        abort_unless($user->roles()->where('name', 'journalist')->exists(), 404);
        $this->protectAdmin($user);
        DB::transaction(function () use ($user, $request): void {
            $oldValues = [
                'is_active' => $user->is_active,
                'removed_at' => $user->removed_at,
                'deleted_at' => $user->deleted_at,
            ];
            $user->update(['is_active' => false, 'removed_at' => now()]);
            $user->tokens()->delete();
            $user->delete();
            app(AuditLogger::class)->log(
                'journalist.removed',
                $user,
                null,
                $oldValues,
                [
                    'is_active' => $user->is_active,
                    'removed_at' => $user->removed_at,
                    'deleted_at' => $user->deleted_at,
                ],
                $request,
            );
        });

        return response()->json([], 204);
    }
}
