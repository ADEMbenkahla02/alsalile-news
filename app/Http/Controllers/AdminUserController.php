<?php

namespace App\Http\Controllers;

use App\Models\Role;
use App\Models\User;
use App\Services\AuditLogger;
use Illuminate\Database\Eloquent\Collection;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\Rule;
use Illuminate\Validation\Rules\Password;
use Illuminate\View\View;

class AdminUserController extends Controller
{
    private const MANAGED_ROLES = ['journalist', 'editor-in-chief'];

    public function dashboard(Request $request): View
    {
        $this->authorizeAdmin($request);

        $totalUsers = User::withTrashed()->count();
        $activeUsers = User::query()->where('is_active', true)->count();
        $inactiveUsers = User::query()->where('is_active', false)->count();
        $journalists = User::query()->whereHas('roles', fn ($query) => $query->where('name', 'journalist'))->count();
        $editors = User::query()->whereHas('roles', fn ($query) => $query->where('name', 'editor-in-chief'))->count();
        $recentUsers = User::query()->with('roles')->latest()->limit(8)->get();

        return view('admin.dashboard', compact(
            'activeUsers',
            'editors',
            'inactiveUsers',
            'journalists',
            'recentUsers',
            'totalUsers',
        ));
    }

    public function index(Request $request): View
    {
        $this->authorizeAdmin($request);
        $filters = $request->validate([
            'search' => ['sometimes', 'nullable', 'string', 'max:255'],
            'role' => ['sometimes', 'nullable', Rule::in(['admin', ...self::MANAGED_ROLES])],
            'status' => ['sometimes', 'nullable', Rule::in(['active', 'inactive', 'removed'])],
        ]);

        $users = User::withTrashed()
            ->with('roles')
            ->when(
                trim($filters['search'] ?? '') !== '',
                fn ($query) => $query->where(fn ($search) => $search
                    ->where('name', 'like', '%'.trim($filters['search']).'%')
                    ->orWhere('email', 'like', '%'.trim($filters['search']).'%')),
            )
            ->when($filters['role'] ?? null, fn ($query, $role) => $query->whereHas(
                'roles',
                fn ($roleQuery) => $roleQuery->where('name', $role),
            ))
            ->when(($filters['status'] ?? null) === 'active', fn ($query) => $query->where('is_active', true)->whereNull('deleted_at'))
            ->when(($filters['status'] ?? null) === 'inactive', fn ($query) => $query->where('is_active', false)->whereNull('deleted_at'))
            ->when(($filters['status'] ?? null) === 'removed', fn ($query) => $query->whereNotNull('deleted_at'))
            ->orderByDesc('created_at')
            ->paginate(20)
            ->withQueryString();

        return view('admin.users.index', compact('filters', 'users'));
    }

    public function create(Request $request): View
    {
        $this->authorizeAdmin($request);

        return view('admin.users.form', [
            'user' => null,
            'roles' => $this->managedRoles(),
        ]);
    }

    public function store(Request $request): RedirectResponse
    {
        $this->authorizeAdmin($request);
        $data = $request->validate([
            'name' => ['required', 'string', 'max:255'],
            'email' => ['required', 'email', 'max:255', 'unique:users,email'],
            'password' => ['required', 'confirmed', Password::min(16)->mixedCase()->numbers()->symbols()],
            'role' => ['required', Rule::in(self::MANAGED_ROLES)],
            'is_active' => ['required', 'boolean'],
        ]);

        $user = DB::transaction(function () use ($data, $request): User {
            $role = Role::query()->where('name', $data['role'])->firstOrFail();
            $user = User::create([
                'name' => $data['name'],
                'email' => $data['email'],
                'password' => $data['password'],
                'is_active' => $data['is_active'],
                'password_change_required' => true,
            ]);
            $user->roles()->sync([$role->id]);
            app(AuditLogger::class)->log(
                'user.created',
                $user,
                null,
                null,
                ['name' => $user->name, 'email' => $user->email, 'role' => $role->name, 'is_active' => $user->is_active],
                $request,
            );

            return $user;
        });

        return redirect()->route('admin.users.edit', $user)->with('status', 'Compte créé. Le mot de passe temporaire devra être changé à la première connexion.');
    }

    public function edit(Request $request, User $user): View
    {
        $this->authorizeAdmin($request);
        $this->protectAdministrator($user);

        return view('admin.users.form', [
            'user' => $user->load('roles'),
            'roles' => $this->managedRoles(),
        ]);
    }

    public function update(Request $request, User $user): RedirectResponse
    {
        $this->authorizeAdmin($request);
        $this->protectAdministrator($user);
        $data = $request->validate([
            'name' => ['required', 'string', 'max:255'],
            'email' => ['required', 'email', 'max:255', Rule::unique('users', 'email')->ignore($user->id)],
            'role' => ['required', Rule::in(self::MANAGED_ROLES)],
            'is_active' => ['required', 'boolean'],
        ]);

        DB::transaction(function () use ($data, $request, $user): void {
            $oldValues = [
                'name' => $user->name,
                'email' => $user->email,
                'role' => $user->roles()->pluck('name')->all(),
                'is_active' => $user->is_active,
            ];
            $role = Role::query()->where('name', $data['role'])->firstOrFail();
            $user->update([
                'name' => $data['name'],
                'email' => $data['email'],
                'is_active' => $data['is_active'],
            ]);
            $user->roles()->sync([$role->id]);

            if (! $user->is_active) {
                $user->tokens()->delete();
            }

            app(AuditLogger::class)->log(
                'user.updated',
                $user,
                null,
                $oldValues,
                ['name' => $user->name, 'email' => $user->email, 'role' => $role->name, 'is_active' => $user->is_active],
                $request,
            );
        });

        return redirect()->route('admin.users.edit', $user)->with('status', 'Compte mis à jour.');
    }

    public function resetPassword(Request $request, User $user): RedirectResponse
    {
        $this->authorizeAdmin($request);
        $this->protectAdministrator($user);
        $data = $request->validate([
            'password' => ['required', 'confirmed', Password::min(16)->mixedCase()->numbers()->symbols()],
        ]);

        DB::transaction(function () use ($data, $request, $user): void {
            $user->update([
                'password' => $data['password'],
                'password_change_required' => true,
            ]);
            $user->tokens()->delete();
            app(AuditLogger::class)->log(
                'user.password_reset',
                $user,
                ['password_change_required' => true],
                null,
                ['password_change_required' => true],
                $request,
            );
        });

        return redirect()->route('admin.users.edit', $user)->with('status', 'Mot de passe temporaire enregistré; il devra être changé à la prochaine connexion.');
    }

    private function authorizeAdmin(Request $request): void
    {
        $user = $request->user();
        abort_unless($user?->isAdmin() && $user->hasPermission('users.manage'), 403);
    }

    private function protectAdministrator(User $user): void
    {
        abort_if($user->isAdmin(), 403, 'Le compte administrateur principal ne peut pas être modifié ici.');
    }

    /**
     * @return Collection<int, Role>
     */
    private function managedRoles(): Collection
    {
        return Role::query()->whereIn('name', self::MANAGED_ROLES)->orderBy('name')->get();
    }
}
