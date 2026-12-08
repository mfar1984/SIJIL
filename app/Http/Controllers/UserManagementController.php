<?php

namespace App\Http\Controllers;

use App\Models\Package;
use App\Models\User;
use App\Models\Role;
use App\Services\OrganizerGuide;
use App\Support\AccountScope;
use App\Support\PackageAssignment;
use App\Support\SubAdminPool;
use App\Support\UserProfileRules;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Crypt;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\Hash;
use Illuminate\Validation\Rule;

class UserManagementController extends Controller
{
    /**
     * Display the user management page.
     *
     * @return \Illuminate\View\View
     */
    public function index(Request $request)
    {
        $actor = auth()->user();
        $isAdmin = AccountScope::isAdministrator($actor);
        $isSubAdmin = ! $isAdmin && AccountScope::isSubAdmin($actor);

        // Tabs by role. A Sub Administrator only ever sees its own Organizers;
        // anyone else without the Administrator role sees their own record.
        $tabs = $isAdmin
            ? ['administrator' => 'Administrator', 'sub_admin' => 'Sub Admin', 'organizer' => 'Organizer']
            : ['organizer' => 'Organizer'];

        $base = User::query();

        if ($isSubAdmin) {
            $base->where('parent_id', $actor->id);
        } elseif (! $isAdmin) {
            $base->where('id', $actor->id);
        }

        $roleNames = [
            'administrator' => AccountScope::ADMINISTRATOR,
            'sub_admin' => AccountScope::SUB_ADMIN,
            'organizer' => AccountScope::ORGANIZER,
        ];

        $forTab = function ($query, string $tab) use ($roleNames) {
            if ($tab === 'other') {
                return $query->whereDoesntHave('roles', fn ($q) => $q->whereIn('name', array_values($roleNames)));
            }

            return $query->whereHas('roles', fn ($q) => $q->where('name', $roleNames[$tab]));
        };

        // Accounts with some other role (or none) get their own tab, so nobody
        // disappears from the list.
        if ($isAdmin && $forTab(clone $base, 'other')->exists()) {
            $tabs['other'] = 'Others';
        }

        $counts = [];
        foreach (array_keys($tabs) as $key) {
            $counts[$key] = $isAdmin ? $forTab(clone $base, $key)->count() : (clone $base)->count();
        }

        $tab = $request->input('tab');
        if (! array_key_exists((string) $tab, $tabs)) {
            $tab = $isAdmin ? 'organizer' : array_key_first($tabs);
        }

        $query = (clone $base)->with(['role', 'package', 'parent', 'roles']);

        if ($isAdmin) {
            $forTab($query, $tab);
        }

        // Apply search filter
        if ($request->filled('search')) {
            $search = $request->search;
            $query->where(function($q) use ($search) {
                $q->where('name', 'LIKE', "%{$search}%")
                  ->orWhere('email', 'LIKE', "%{$search}%")
                  ->orWhere('organization', 'LIKE', "%{$search}%")
                  ->orWhere('phone', 'LIKE', "%{$search}%");
            });
        }

        // Apply status filter
        if ($request->filled('status')) {
            $query->where('status', $request->status);
        }

        // Organizer tab, Administrator only: filter by the Sub Admin that manages them.
        if ($isAdmin && $tab === 'organizer' && $request->filled('managed_by')) {
            $request->input('managed_by') === 'none'
                ? $query->whereNull('parent_id')
                : $query->where('parent_id', (int) $request->input('managed_by'));
        }

        // Get per_page parameter with default 10
        $perPage = \App\Support\SystemSettings::perPage($request, 10);

        $users = $query->orderBy('created_at', 'desc')->paginate($perPage);

        $subAdmins = $isAdmin
            ? User::whereHas('roles', fn ($q) => $q->where('name', AccountScope::SUB_ADMIN))->orderBy('name')->get(['id', 'name'])
            : collect();

        return view('settings.user-management', [
            'users' => $users,
            'tabs' => $tabs,
            'tab' => $tab,
            'counts' => $counts,
            'isAdmin' => $isAdmin,
            'isSubAdmin' => $isSubAdmin,
            'subAdmins' => $subAdmins,
            'pool' => $isSubAdmin ? SubAdminPool::summary($actor) : null,
            'transferTargets' => $isSubAdmin ? User::where('parent_id', $actor->id)->orderBy('name')->get() : collect(),
        ]);
    }

    /**
     * Show the form for creating a new user.
     *
     * @return \Illuminate\View\View
     */
    public function create()
    {
        return view('settings.user-create', $this->formData(null));
    }
    
    /**
     * Store a newly created user.
     *
     * @param  \Illuminate\Http\Request  $request
     * @return \Illuminate\Http\RedirectResponse
     */
    public function store(Request $request)
    {
        $actor = auth()->user();
        $isAdmin = AccountScope::isAdministrator($actor);
        $isSubAdmin = ! $isAdmin && AccountScope::isSubAdmin($actor);

        // A Sub Administrator creates Organizers under itself, nothing else.
        if ($isSubAdmin) {
            $request->merge([
                'role_id' => optional(Role::where('name', AccountScope::ORGANIZER)->first())->id,
                'parent_id' => $actor->id,
            ]);
        } elseif (! $isAdmin) {
            abort(403);
        }

        // users.email carries a database-level unique index, so an address held
        // by a soft-deleted account cannot be reused. Say so plainly instead of
        // showing a bare "already taken" error for an invisible record.
        if ($request->filled('email')) {
            $trashed = User::onlyTrashed()->where('email', $request->email)->first();

            if ($trashed) {
                return back()->withInput()->withErrors([
                    'email' => $isAdmin
                        ? "This email belongs to \"{$trashed->name}\", a user sitting in the Recycle Bin. Restore that user, or delete it permanently from Settings > Global Config > Recycle Bin to free up the email."
                        : 'This email belongs to a deleted account. Use another email, or ask the system administrator to free it.',
                ]);
            }
        }

        $generate = $request->boolean('generate_password');

        // Validate the request. The profile rules are shared with the public
        // checkout (UserProfileRules), so a buyer is validated exactly like an
        // account created here.
        $request->validate(UserProfileRules::rulesWithEmail('unique:users') + [
            'organization' => 'nullable|string|max:255',
            'role_id' => 'required|exists:roles,id',
            'status' => 'required|in:active,inactive,banned',
            
            // Account Settings. The rule comes from Settings > Global Config >
            // Security; this was a hard-coded min:8 that ignored the configured
            // length and every character requirement.
            'password' => $generate
                ? ['nullable']
                : ['required', 'confirmed', \App\Support\SecurityPolicy::passwordRule()],
        ] + $this->packageRules(null) + $this->managerRules());

        $role = Role::findById($request->role_id);
        $parent = $this->requestedParent($request, $role);

        // Check the allocation against the pool before the account exists.
        if ($parent) {
            $this->precheckAllocation($parent, $request);
        }

        $password = $generate ? static::temporaryPassword() : (string) $request->password;
        
        // Create the user
        $user = User::create([
            'name' => $request->name,
            'email' => $request->email,
            'password' => Hash::make($password),
            'role_id' => $request->role_id,
            'phone' => $request->phone,
            'organization' => $request->organization,
            'status' => $request->status,
            'address_line1' => $request->address_line1,
            'address_line2' => $request->address_line2,
            'city' => $request->city,
            'state' => $request->state,
            'postcode' => $request->postcode,
            'country' => $request->country,
            'org_type' => $request->org_type,
            'org_name' => $request->org_name,
            'org_address_line1' => $request->org_address_line1,
            'org_address_line2' => $request->org_address_line2,
            'org_city' => $request->org_city,
            'org_state' => $request->org_state,
            'org_postcode' => $request->org_postcode,
            'org_country' => $request->org_country,
            'org_telephone' => $request->org_telephone,
            'org_fax' => $request->org_fax,
            'org_email' => $request->org_email,
            'org_website' => $request->org_website,
            'email_verified_at' => now(), // Auto-verify email for now
        ]);
        
        // Assign role using Spatie Permission
        if ($role) {
            $user->assignRole($role->name);
        }
        
        // A newly set password starts the expiry clock from now, not from the
        // account's creation date. A password someone else chose for the account
        // is temporary unless the administrator says otherwise.
        $user->forceFill([
            'password_changed_at' => now(),
            'password_must_change' => $generate || $isSubAdmin || $request->boolean('password_must_change'),
        ])->save();

        if ($parent) {
            // Under a Sub Administrator: its package and period, and an allocation
            // from its pool instead of a package and quota of its own.
            $user->forceFill(['parent_id' => $parent->id])->save();
            AccountScope::flush();
            SubAdminPool::syncPackage($user, $parent);

            try {
                SubAdminPool::setAllocation($parent, $user, $this->allocationInput($request, $parent), $actor);
            } catch (ValidationException $e) {
                // Someone used the pool in the meantime: the account exists with
                // no allocation, which can be set from its edit page.
                session()->flash('error', 'The account was created, but its certificate allocation was not saved: '.collect($e->errors())->flatten()->first());
            }
        } else {
            // Package (Organizers and Sub Administrators; every other role stays Permanent).
            $this->applyPackage($request, $user);
        }

        // Log user creation
        activity('user')
            ->causedBy($actor)
            ->performedOn($user)
            ->withProperties([
                'attributes' => [
                    'name' => $user->name,
                    'email' => $user->email,
                    'role' => $role->name ?? 'N/A',
                    'status' => $user->status,
                    'managed_by' => $parent?->id,
                ]
            ])
            ->log('User created');

        // The personal guide carries this password; it is kept, encrypted, in
        // the creator's session for a short while and never stored anywhere else.
        $this->rememberCredentials($user, $password);

        // Honours "Email new users a welcome message" on the Notifications tab,
        // which was stored and read by nothing, so the switch did nothing.
        $notice = '';

        if (\App\Models\GlobalConfig::getConfig()->email_new_user_registration ?? false) {
            try {
                \Illuminate\Support\Facades\Mail::to($user->email)->send(
                    new \App\Mail\UserWelcome($user, $role->name ?? null, $actor?->name)
                );
                $notice = ' A welcome email was sent to ' . $user->email . '.';
            } catch (\Throwable $e) {
                // The account exists and is usable; only the email failed.
                \Illuminate\Support\Facades\Log::error('Welcome email failed', [
                    'user' => $user->id,
                    'error' => $e->getMessage(),
                ]);
                $notice = ' The account was created, but the welcome email could not be sent.';
            }
        }

        return redirect()->route('user.show', $user->id)
            ->with('success', 'User created successfully!' . $notice);
    }
    
    /**
     * Display the specified user.
     *
     * @param  int  $id
     * @return \Illuminate\View\View
     */
    public function show($id)
    {
        // Find the user by ID with their role
        $user = User::with(['role', 'package', 'parent'])->findOrFail($id);
        $actor = auth()->user();

        abort_unless(AccountScope::canViewUser($actor, $user), 403);

        return view('settings.user-show', [
            'user' => $user,
            'roles' => Role::all(),
            'canManage' => AccountScope::canManageUser($actor, $user),
            'pool' => AccountScope::isSubAdmin($user) ? SubAdminPool::summary($user) : null,
            'guidePassword' => $this->credentialsFor($user) !== null,
            'events' => \App\Models\Event::where('user_id', $user->id)->withCount('participants')->latest()->limit(10)->get(),
            'eventTotal' => \App\Models\Event::where('user_id', $user->id)->count(),
        ]);
    }
    
    /**
     * Show the form for editing the specified user.
     *
     * @param  int  $id
     * @return \Illuminate\View\View
     */
    public function edit($id)
    {
        // Find the user by ID
        $user = User::findOrFail($id);

        $this->authorizeManage($user, allowSelf: true);

        return view('settings.user-edit', ['user' => $user] + $this->formData($user));
    }
    
    /**
     * Update the specified user.
     *
     * @param  \Illuminate\Http\Request  $request
     * @param  int  $id
     * @return \Illuminate\Http\RedirectResponse
     */
    public function update(Request $request, $id)
    {
        // Find the user
        $user = User::findOrFail($id);
        $actor = auth()->user();

        $this->authorizeManage($user, allowSelf: true);

        $isAdmin = AccountScope::isAdministrator($actor);

        // Only an Administrator changes roles and who manages whom.
        if (! $isAdmin) {
            $request->merge([
                'role_id' => $user->role_id ?: optional($user->roles()->first())->id,
                'parent_id' => $user->parent_id,
            ]);
        }

        $generate = $request->boolean('generate_password') && $user->id !== Auth::id();
        
        // Store old values for comparison
        $oldValues = [
            'name' => $user->name,
            'email' => $user->email,
            'role_id' => $user->role_id,
            'status' => $user->status
        ];
        
        // Validate the request (profile rules shared with the public checkout)
        $request->validate(UserProfileRules::rulesWithEmail(Rule::unique('users')->ignore($id)) + [
            'organization' => 'nullable|string|max:255',
            'role_id' => 'required|exists:roles,id',
            'status' => 'required|in:active,inactive,banned',
            
            // Account Settings - password is optional on update
            'password' => $generate
                ? ['nullable']
                : ['nullable', 'confirmed', \App\Support\SecurityPolicy::passwordRule()],
        ] + $this->packageRules($user) + $this->managerRules());

        $newRole = Role::findById($request->role_id);

        // A Sub Administrator with Organizers keeps its role until they are moved.
        if (AccountScope::isSubAdmin($user) && $newRole && $newRole->name !== AccountScope::SUB_ADMIN) {
            $managed = User::where('parent_id', $user->id)->count();

            if ($managed > 0) {
                return back()->withInput()->withErrors([
                    'role_id' => "{$user->name} still manages {$managed} organizer account(s). Move them to another Sub Admin, or remove them from this one, before changing the role.",
                ]);
            }
        }

        $parent = $this->requestedParent($request, $newRole);

        if ($parent && $user->id !== Auth::id()) {
            $this->precheckAllocation($parent, $request, $user);
        }
        
        // Update user data
        $userData = [
            'name' => $request->name,
            'email' => $request->email,
            'role_id' => $request->role_id,
            'phone' => $request->phone,
            'organization' => $request->organization,
            'status' => $request->status,
            'address_line1' => $request->address_line1,
            'address_line2' => $request->address_line2,
            'city' => $request->city,
            'state' => $request->state,
            'postcode' => $request->postcode,
            'country' => $request->country,
            'org_type' => $request->org_type,
            'org_name' => $request->org_name,
            'org_address_line1' => $request->org_address_line1,
            'org_address_line2' => $request->org_address_line2,
            'org_city' => $request->org_city,
            'org_state' => $request->org_state,
            'org_postcode' => $request->org_postcode,
            'org_country' => $request->org_country,
            'org_telephone' => $request->org_telephone,
            'org_fax' => $request->org_fax,
            'org_email' => $request->org_email,
            'org_website' => $request->org_website,
        ];
        
        // Update password if provided
        $passwordChanged = false;
        $newPassword = $generate ? static::temporaryPassword() : ($request->filled('password') ? (string) $request->password : null);
        if ($newPassword !== null) {
            $userData['password'] = Hash::make($newPassword);
            // Recorded so password expiry has something to measure against.
            // Without it an administrator resetting a password left the account
            // still counting from whenever it was created.
            $userData['password_changed_at'] = now();
            $passwordChanged = true;
        }
        
        // Update the user
        $user->update($userData);

        // A password set for someone else is temporary (the holder chooses their
        // own at the next sign-in) unless the administrator untick that.
        if ($passwordChanged && $user->id !== Auth::id()) {
            $user->forceFill([
                'password_must_change' => $generate || ! $isAdmin || $request->boolean('password_must_change'),
            ])->save();

            $this->rememberCredentials($user, $newPassword);
        }
        
        // Sync role using Spatie Permission
        $roleChanged = false;
        if ($request->filled('role_id')) {
            $role = Role::findById($request->role_id);
            if ($role) {
                $user->syncRoles([$role->name]);
                $roleChanged = $oldValues['role_id'] != $request->role_id;
            }
        }

        // Package. Nothing is written unless the package, start or expiry
        // actually changed (PackageAssignment's no-op rule), and nobody can
        // change their own package here. An Organizer under a Sub Administrator
        // carries its package and gets an allocation instead.
        if ($user->id !== Auth::id()) {
            $this->applyManager($request, $user, $parent, $actor);
        }
        
        // Log user update with changes
        $changes = [];
        if ($oldValues['name'] != $request->name) $changes[] = 'name';
        if ($oldValues['email'] != $request->email) $changes[] = 'email';
        if ($roleChanged) $changes[] = 'role';
        if ($oldValues['status'] != $request->status) $changes[] = 'status';
        if ($passwordChanged) $changes[] = 'password';
        
        if (!empty($changes)) {
            activity('user')
                ->causedBy(auth()->user())
                ->performedOn($user)
                ->withProperties([
                    'old' => $oldValues,
                    'attributes' => [
                        'name' => $user->name,
                        'email' => $user->email,
                        'role_id' => $user->role_id,
                        'status' => $user->status
                    ],
                    'changes' => $changes
                ])
                ->log('User updated: ' . implode(', ', $changes));
        }

        // A password reset by an administrator and a change of role are security
        // events, and the Security Audit tab only reads the 'security' log. Both
        // were recorded under 'user', so neither appeared there.
        if ($passwordChanged) {
            \App\Support\SecurityPolicy::audit('password', 'Password reset by administrator', [
                'target' => $user->email,
                'ip_address' => $request->ip(),
            ], auth()->user(), $user);

            \App\Support\SecurityAlert::send('Password reset by administrator', [
                'Account' => (string) $user->email,
                'Changed by' => (string) auth()->user()?->email,
                'IP address' => (string) $request->ip(),
            ]);
        }

        if ($roleChanged) {
            \App\Support\SecurityPolicy::audit('permission', 'User role changed', [
                'target' => $user->email,
                'old_role_id' => $oldValues['role_id'],
                'new_role_id' => $user->role_id,
                'ip_address' => $request->ip(),
            ], auth()->user(), $user);
        }
        
        return redirect()->route($passwordChanged && $user->id !== Auth::id() ? 'user.show' : 'user.management', $passwordChanged && $user->id !== Auth::id() ? $user->id : [])
            ->with('success', 'User updated successfully!');
    }
    
    /**
     * Remove the specified user from storage.
     *
     * @param  int  $id
     * @return \Illuminate\Http\RedirectResponse
     */
    public function destroy($id)
    {
        // Find the user
        $user = User::findOrFail($id);
        
        // Don't allow deleting the currently logged in user
        if ($user->id === Auth::id()) {
            return redirect()->back()->with('error', 'You cannot delete your own account.');
        }

        $this->authorizeManage($user);

        $managed = User::where('parent_id', $user->id)->count();

        if ($managed > 0) {
            return redirect()->back()->with('error', "{$user->name} still manages {$managed} organizer account(s). Move or delete them first.");
        }
        
        // Store user info before deletion
        $userName = $user->name;
        $userEmail = $user->email;
        
        // Log user deletion
        activity('user')
            ->causedBy(auth()->user())
            ->withProperties([
                'deleted_user' => [
                    'id' => $user->id,
                    'name' => $userName,
                    'email' => $userEmail,
                    'role_id' => $user->role_id
                ]
            ])
            ->log("User deleted: {$userName} ({$userEmail})");
        
        // Soft delete: the account can no longer sign in, but the record and
        // everything it owns is kept and can be restored from the Recycle Bin.
        $user->delete();
        
        if (! empty($user->parent_id)) {
            \App\Support\CertificateQuota::flush((int) $user->parent_id);
            AccountScope::flush();
        }

        return redirect()->route('user.management')->with(
            'success',
            AccountScope::isAdministrator(auth()->user())
                ? "{$userName} moved to Recycle Bin. The email {$userEmail} stays reserved until the record is permanently deleted from Settings → Global Config → Recycle Bin."
                : "{$userName} was deleted. Certificates it did not use went back to your pool."
        );
    }
    
    /**
     * Toggle the user status between active, inactive, and banned.
     *
     * @param  int  $id
     * @param  string  $status
     * @return \Illuminate\Http\RedirectResponse
     */
    public function toggleStatus($id, $status)
    {
        // Valid status values
        $validStatus = ['active', 'inactive', 'banned'];
        
        // Check if status is valid
        if (!in_array($status, $validStatus)) {
            return redirect()->back()->with('error', 'Invalid status.');
        }
        
        // Find the user
        $user = User::findOrFail($id);
        
        // Don't allow changing status of the currently logged in user
        if ($user->id === Auth::id()) {
            return redirect()->back()->with('error', 'You cannot change your own status.');
        }

        $this->authorizeManage($user);
        
        // Store old status
        $oldStatus = $user->status;
        
        // Update status
        $user->update(['status' => $status]);
        
        // Log status change
        $logName = ($status === 'banned') ? 'security' : 'user';
        activity($logName)
            ->causedBy(auth()->user())
            ->performedOn($user)
            ->withProperties([
                'old_status' => $oldStatus,
                'new_status' => $status,
                'user_name' => $user->name,
                'user_email' => $user->email
            ])
            ->log("User status changed from {$oldStatus} to {$status}");
        
        return redirect()->back()
            ->with('success', "User status changed to {$status} successfully.");
    }

    /**
     * Moves certificates between a Sub Administrator's own balance and its
     * Organizers (from / to: 0 = the Sub Administrator's own balance).
     */
    public function transfer(Request $request, $id)
    {
        $subAdmin = User::findOrFail($id);
        $actor = auth()->user();

        abort_unless(
            AccountScope::isSubAdmin($subAdmin)
                && (AccountScope::isAdministrator($actor) || (int) $actor->id === (int) $subAdmin->id),
            403
        );

        $data = $request->validate([
            'from' => ['required', 'integer', 'min:0'],
            'to' => ['required', 'integer', 'min:0'],
            'amount' => ['required', 'integer', 'min:1', 'max:'.SubAdminPool::MAX],
        ]);

        $resolve = function (int $id) use ($subAdmin) {
            if ($id === 0) {
                return null;
            }

            $child = User::where('parent_id', $subAdmin->id)->find($id);

            if (! $child) {
                throw ValidationException::withMessages(['to' => 'Choose organizers under '.$subAdmin->name.'.']);
            }

            return $child;
        };

        $from = $resolve((int) $data['from']);
        $to = $resolve((int) $data['to']);

        SubAdminPool::transfer($subAdmin, $from, $to, (int) $data['amount'], $actor);

        $mine = (int) $actor->id === (int) $subAdmin->id ? 'your balance' : $subAdmin->name.'\'s balance';

        return redirect()->back()->with('success', sprintf(
            'Moved %s certificates from %s to %s.',
            number_format((int) $data['amount']),
            $from?->name ?? $mine,
            $to?->name ?? $mine
        ));
    }

    /**
     * The personal Organizer guide: the account's details page followed by the
     * whole Organizer manual. It carries the password only while the person who
     * set it still has it in their session (shortly after creating the account
     * or resetting the password); otherwise use guideReset.
     */
    public function guide($id)
    {
        $user = User::with(['package', 'parent'])->findOrFail($id);
        $actor = auth()->user();

        abort_unless(AccountScope::canViewUser($actor, $user), 403);

        $password = AccountScope::canManageUser($actor, $user) ? $this->credentialsFor($user) : null;

        return $this->guideResponse($user, $password, $actor);
    }

    /**
     * Sets a new temporary password and downloads the guide that carries it.
     */
    public function guideReset(Request $request, $id)
    {
        $user = User::with(['package', 'parent'])->findOrFail($id);
        $actor = auth()->user();

        if ($user->id === Auth::id()) {
            return redirect()->back()->with('error', 'Change your own password on your profile page.');
        }

        $this->authorizeManage($user);

        $password = static::temporaryPassword();
        static::setTemporaryPassword($user, $password);

        \App\Support\SecurityPolicy::audit('password', 'Temporary password set for personal guide', [
            'target' => $user->email,
            'ip_address' => $request->ip(),
        ], $actor, $user);

        \App\Support\SecurityAlert::send('Password reset by administrator', [
            'Account' => (string) $user->email,
            'Changed by' => (string) $actor?->email,
            'IP address' => (string) $request->ip(),
        ]);

        $this->rememberCredentials($user, $password);

        return $this->guideResponse($user, $password, $actor);
    }

    private function guideResponse(User $user, ?string $password, ?User $actor)
    {
        $pdf = OrganizerGuide::build($user, $password, $actor);

        activity('user')
            ->causedBy($actor)
            ->performedOn($user)
            ->withProperties(['with_password' => $password !== null])
            ->log('Personal organizer guide downloaded');

        $file = 'Panduan-Penganjur-'.(Str::slug($user->name) ?: 'akaun').'.pdf';

        // Served as a file download (like every other export), from a temporary
        // file that is removed once sent.
        $tmp = tempnam(sys_get_temp_dir(), 'guide');
        file_put_contents($tmp, $pdf);

        return response()->download($tmp, $file, [
            'Content-Type' => 'application/pdf',
            'Cache-Control' => 'no-store, private',
        ])->deleteFileAfterSend(true);
    }

    /**
     * Everything the create and edit forms need.
     *
     * @return array<string, mixed>
     */
    private function formData(?User $user): array
    {
        $actor = auth()->user();
        $isAdmin = AccountScope::isAdministrator($actor);

        $subAdmins = $isAdmin
            ? User::whereHas('roles', fn ($q) => $q->where('name', AccountScope::SUB_ADMIN))
                ->where('id', '!=', $user?->id ?? 0)
                ->orderBy('name')
                ->get()
                ->map(fn (User $sub) => [
                    'id' => $sub->id,
                    'name' => $sub->name,
                    'available' => SubAdminPool::available($sub),
                    'expires' => $sub->package_expires_at ? \App\Support\SystemSettings::date($sub->package_expires_at) : 'Permanent',
                ])
            : collect();

        return [
            'roles' => $isAdmin ? Role::all() : Role::where('name', AccountScope::ORGANIZER)->get(),
            'packages' => $this->packageOptions($user),
            'isAdmin' => $isAdmin,
            'isSubAdmin' => ! $isAdmin && AccountScope::isSubAdmin($actor),
            'subAdmins' => $subAdmins,
            'actorPool' => AccountScope::isSubAdmin($actor) ? SubAdminPool::summary($actor) : null,
        ];
    }

    /**
     * @return array<string, list<mixed>>
     */
    private function managerRules(): array
    {
        return [
            'parent_id' => ['nullable', 'integer'],
            'certificate_allocation' => ['nullable', 'integer', 'min:0', 'max:'.SubAdminPool::MAX],
        ];
    }

    /**
     * The Sub Administrator an Organizer is to be placed under, or null.
     *
     * @throws ValidationException
     */
    private function requestedParent(Request $request, ?Role $role): ?User
    {
        if (! $role || $role->name !== AccountScope::ORGANIZER || ! $request->filled('parent_id')) {
            return null;
        }

        $parent = User::find((int) $request->input('parent_id'));

        if (! $parent || ! AccountScope::isSubAdmin($parent)) {
            throw ValidationException::withMessages(['parent_id' => 'Choose a valid Sub Admin.']);
        }

        return $parent;
    }

    private function allocationInput(Request $request, User $parent): ?int
    {
        if ($request->filled('certificate_allocation')) {
            return (int) $request->input('certificate_allocation');
        }

        return SubAdminPool::total($parent) === null ? null : 0;
    }

    /**
     * The allocation checks, before anything is saved.
     *
     * @throws ValidationException
     */
    private function precheckAllocation(User $parent, Request $request, ?User $child = null): void
    {
        $amount = $this->allocationInput($request, $parent);

        if ($amount === null) {
            return;
        }

        $current = $child && (int) $child->parent_id === (int) $parent->id
            ? (int) ($child->certificate_quota_override ?? 0)
            : 0;

        if ($child && (int) $child->parent_id === (int) $parent->id) {
            $minimum = SubAdminPool::minimum($child);

            if ($amount < $minimum) {
                throw ValidationException::withMessages(['certificate_allocation' => sprintf(
                    '%s has already generated %s certificates this period, so the allocation cannot go below %s.',
                    $child->name,
                    number_format($minimum),
                    number_format($minimum)
                )]);
            }
        }

        $available = SubAdminPool::available($parent);

        if ($available !== null && $amount - $current > $available) {
            throw ValidationException::withMessages(['certificate_allocation' => sprintf(
                'Only %s certificates are free in the pool of %s.',
                number_format($available),
                $parent->name
            )]);
        }
    }

    /**
     * Package and quota on update: an Organizer under a Sub Administrator gets
     * its package and an allocation; anyone else the Package field as before.
     */
    private function applyManager(Request $request, User $user, ?User $parent, ?User $actor): void
    {
        $oldParentId = $user->parent_id ? (int) $user->parent_id : null;

        if ($parent) {
            if ($oldParentId !== (int) $parent->id) {
                $previous = $user->only(['parent_id', 'certificate_quota_override', 'certificate_quota_bonus']);

                $this->writeQuietly($user, [
                    'parent_id' => $parent->id,
                    'certificate_quota_override' => 0,
                    'certificate_quota_bonus' => 0,
                ]);
                AccountScope::flush();
                \App\Support\CertificateQuota::flush();

                try {
                    SubAdminPool::setAllocation($parent, $user, $this->allocationInput($request, $parent), $actor);
                } catch (ValidationException $e) {
                    $this->writeQuietly($user, $previous);
                    AccountScope::flush();
                    \App\Support\CertificateQuota::flush();

                    throw $e;
                }

                \App\Support\PaymentLog::activity('Organizer placed under sub administrator', [
                    'user_id' => $user->id,
                    'old_parent_id' => $oldParentId,
                    'parent_id' => $parent->id,
                ], $user, $actor);
            } else {
                SubAdminPool::setAllocation($parent, $user, $this->allocationInput($request, $parent), $actor);
            }

            SubAdminPool::syncPackage($user, $parent);

            return;
        }

        if ($oldParentId !== null) {
            // Taken out from under its Sub Administrator: it keeps the dates it
            // had and becomes an ordinary Organizer again.
            $this->writeQuietly($user, ['parent_id' => null, 'package_source' => 'admin']);
            AccountScope::flush();
            \App\Support\CertificateQuota::flush();

            \App\Support\PaymentLog::activity('Organizer removed from sub administrator', [
                'user_id' => $user->id,
                'old_parent_id' => $oldParentId,
            ], $user, $actor);
        }

        $this->applyPackage($request, $user);
    }

    /**
     * @param  array<string, mixed>  $values
     */
    private function writeQuietly(User $user, array $values): void
    {
        $user->disableLogging();

        try {
            $user->forceFill($values)->save();
        } finally {
            $user->enableLogging();
        }
    }

    private function authorizeManage(User $user, bool $allowSelf = false): void
    {
        $actor = auth()->user();

        abort_unless(
            AccountScope::canManageUser($actor, $user) || ($allowSelf && (int) $user->id === (int) $actor?->id),
            403
        );
    }

    /**
     * Gives the account a temporary password: the holder must choose their own
     * at the next sign-in. Two saves, because any save that changes the
     * password clears the flag (User::booted), and the flag may already be set.
     */
    public static function setTemporaryPassword(User $user, string $password): void
    {
        $user->forceFill([
            'password' => Hash::make($password),
            'password_changed_at' => now(),
        ])->save();

        $user->forceFill(['password_must_change' => true])->save();
    }

    /**
     * A readable temporary password that meets the Security policy: groups of
     * letters and digits without look-alike characters, joined by hyphens.
     */
    public static function temporaryPassword(): string
    {
        $upper = 'ABCDEFGHJKMNPQRSTUVWXYZ';
        $lower = 'abcdefghjkmnpqrstuvwxyz';
        $digits = '23456789';
        $pick = fn (string $set) => $set[random_int(0, strlen($set) - 1)];

        $length = max(12, \App\Support\SecurityPolicy::minPasswordLength());
        $groups = (int) ceil($length / 4);

        do {
            $parts = [];

            for ($g = 0; $g < $groups; $g++) {
                $parts[] = $pick($upper).$pick($lower).$pick($lower).$pick($digits);
            }

            $password = implode('-', $parts);
        } while (strlen(str_replace('-', '', $password)) < $length - 3);

        return $password;
    }

    /**
     * Keeps a password the current user just set for someone, encrypted, in
     * their own session for 30 minutes, so the personal guide can carry it.
     */
    private function rememberCredentials(User $user, string $password): void
    {
        session()->put('guide_credentials.'.$user->id, [
            'password' => Crypt::encryptString($password),
            'until' => now()->addMinutes(30)->getTimestamp(),
        ]);
    }

    private function credentialsFor(User $user): ?string
    {
        $entry = session('guide_credentials.'.$user->id);

        if (! is_array($entry) || ($entry['until'] ?? 0) < now()->getTimestamp()) {
            session()->forget('guide_credentials.'.$user->id);

            return null;
        }

        try {
            return Crypt::decryptString((string) $entry['password']);
        } catch (\Throwable) {
            return null;
        }
    }

    /**
     * Packages offered in the Package dropdown: the active ones, plus the
     * user's current package even if it has since been made inactive.
     */
    private function packageOptions(?User $user)
    {
        return Package::query()
            ->where(function ($q) use ($user) {
                $q->where('is_active', true);

                if ($user?->package_id) {
                    $q->orWhere('id', $user->package_id);
                }
            })
            ->orderBy('sort_order')
            ->get();
    }

    /**
     * Validation for the Package field. An empty package means Permanent.
     *
     * @return array<string, list<mixed>>
     */
    private function packageRules(?User $user): array
    {
        return [
            'package_id' => ['nullable', 'integer', function ($attribute, $value, $fail) use ($user) {
                $package = Package::find($value);

                if (! $package) {
                    $fail('Select a valid package.');
                } elseif (! $package->is_active && (int) $user?->package_id !== (int) $package->id) {
                    $fail('This package is no longer offered.');
                }
            }],
            'package_started_at' => ['nullable', 'required_with:package_id', 'date_format:Y-m-d'],
            'package_expires_at' => ['nullable', 'required_with:package_id', 'date_format:Y-m-d', 'after_or_equal:package_started_at'],
            // Certificate quota (Organizers only). Blank override = use the package's quota.
            'certificate_quota_override' => ['nullable', 'integer', 'min:0', 'max:1000000'],
            'certificate_quota_bonus' => ['nullable', 'integer', 'min:0', 'max:1000000'],
        ];
    }

    /**
     * Apply the posted Package field. Only an Organizer keeps a package; for any
     * other role PackageAssignment makes the account Permanent.
     */
    private function applyPackage(Request $request, User $user): void
    {
        $package = $request->filled('package_id') ? Package::find($request->input('package_id')) : null;
        $timezone = config('app.timezone');

        $start = $package ? Carbon::createFromFormat('Y-m-d', $request->input('package_started_at'), $timezone) : null;
        $end = $package ? Carbon::createFromFormat('Y-m-d', $request->input('package_expires_at'), $timezone) : null;

        PackageAssignment::apply($user, $package, $start, $end, Auth::user());

        // Certificate quota override and bonus. Only written when changed; a
        // larger quota issues certificates that were waiting for it.
        $changed = \App\Support\CertificateQuota::assign(
            $user,
            $request->filled('certificate_quota_override') ? (int) $request->input('certificate_quota_override') : null,
            (int) $request->input('certificate_quota_bonus', 0),
            Auth::user()
        );

        if ($changed) {
            \App\Services\PendingCertificateReleaser::afterQuotaIncrease($user, 'quota changed by administrator');
        }
    }
}
