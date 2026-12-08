<x-app-layout>
    <x-slot name="breadcrumb">
        <span>Settings</span>
        <span class="mx-2 text-gray-500">/</span>
        <span>User Management</span>
        <span class="mx-2 text-gray-500">/</span>
        <span>View User</span>
    </x-slot>

    <x-slot name="title">User Details</x-slot>

    <div class="bg-white rounded shadow-md border border-gray-300">
        <div class="p-6 border-b border-gray-200">
            <div class="flex items-center justify-between">
                <div class="flex items-center">
                    <span class="material-icons-outlined mr-2 text-primary-DEFAULT">account_circle</span>
                    <h1 class="text-xl font-bold text-gray-800">User Details</h1>
                </div>
                <div class="flex space-x-3">
                    @if($canManage || $user->id === auth()->id())
                    @can('users.update')
                    <a href="{{ route('user.edit', $user->id) }}" class="bg-gradient-to-r from-yellow-500 to-yellow-400 hover:from-yellow-600 hover:to-yellow-500 text-white px-3 h-[36px] rounded shadow-sm font-medium flex items-center text-xs transition-colors duration-200 ease-in-out">
                        <span class="material-icons-outlined text-xs mr-1">edit</span>
                        Edit User
                    </a>
                    @endcan
                    @endif
                    
                    @if($canManage && $user->id !== auth()->id())
                    @can('users.delete')
                    <form method="POST" action="{{ route('user.destroy', $user->id) }}" onsubmit="return confirm('Are you sure you want to delete this user?');" class="inline-block">
                        @csrf
                        @method('DELETE')
                        <button type="submit" class="bg-gradient-to-r from-red-500 to-red-400 hover:from-red-600 hover:to-red-500 text-white px-3 h-[36px] rounded shadow-sm font-medium flex items-center text-xs transition-colors duration-200 ease-in-out">
                            <span class="material-icons-outlined text-xs mr-1">delete</span>
                            Delete User
                        </button>
                    </form>
                    @endcan
                    @endif
                    
                    <a href="{{ route('user.management') }}" class="bg-gradient-to-r from-gray-500 to-gray-400 hover:from-gray-600 hover:to-gray-500 text-white px-3 h-[36px] rounded shadow-sm font-medium flex items-center text-xs transition-colors duration-200 ease-in-out">
                        <span class="material-icons-outlined text-xs mr-1">arrow_back</span>
                        Back to List
                    </a>
                </div>
            </div>
            <p class="text-xs text-gray-500 mt-1 ml-8">View detailed information about this user</p>
        </div>
        
        <div class="p-6 space-y-2">
            <!-- Basic Information Section -->
            <div class="bg-white border border-gray-200 rounded-md shadow-sm">
                <div class="bg-gray-50 border-b border-gray-200 px-4 py-3">
                    <h2 class="text-sm font-semibold text-gray-700 flex items-center">
                        <span class="material-icons-outlined text-primary-DEFAULT mr-2">info</span>
                        Basic Information
                    </h2>
                </div>
                
                <div class="p-4">
                    <div class="space-y-3">
                        <!-- Full Name -->
                        <div class="flex flex-col md:flex-row md:items-center gap-3">
                            <label class="text-xs font-medium text-gray-700 md:w-40">
                                Full Name
                            </label>
                            <div class="flex-1">
                                <div class="w-full text-xs border-gray-200 bg-gray-50 rounded-[1px] px-3 py-2 border">
                                    {{ $user->name }}
                                </div>
                            </div>
                        </div>
                        
                        <!-- Email -->
                        <div class="flex flex-col md:flex-row md:items-center gap-3">
                            <label class="text-xs font-medium text-gray-700 md:w-40">
                                Email Address
                            </label>
                            <div class="flex-1">
                                <div class="w-full text-xs border-gray-200 bg-gray-50 rounded-[1px] px-3 py-2 border">
                                    {{ $user->email }}
                                </div>
                            </div>
                        </div>
                        
                        <!-- Phone -->
                        <div class="flex flex-col md:flex-row md:items-center gap-3">
                            <label class="text-xs font-medium text-gray-700 md:w-40">
                                Phone Number
                            </label>
                            <div class="flex-1">
                                <div class="w-full text-xs border-gray-200 bg-gray-50 rounded-[1px] px-3 py-2 border">
                                    {{ $user->phone ?? 'Not specified' }}
                                </div>
                            </div>
                        </div>
                        
                        <!-- Role -->
                        <div class="flex flex-col md:flex-row md:items-center gap-3">
                            <label class="text-xs font-medium text-gray-700 md:w-40">
                                Role
                            </label>
                            <div class="flex-1">
                                <div class="w-full text-xs border-gray-200 bg-gray-50 rounded-[1px] px-3 py-2 border">
                                    @if($user->roles && $user->roles->count() > 0)
                                        {{ $user->getRoleNames()->first() }}
                                    @else
                                        No Role
                                    @endif
                                </div>
                            </div>
                        </div>
                        
                        <!-- Status -->
                        <div class="flex flex-col md:flex-row md:items-center gap-3">
                            <label class="text-xs font-medium text-gray-700 md:w-40">
                                Status
                            </label>
                            <div class="flex-1">
                                <div class="w-full text-xs border-gray-200 bg-gray-50 rounded-[1px] px-3 py-2 border flex items-center">
                                    @if($user->status === 'active')
                                        <span class="bg-status-active-bg text-status-active-text px-2 py-0.5 rounded-full text-xs">Active</span>
                                    @elseif($user->status === 'inactive')
                                        <span class="bg-status-pending-bg text-status-pending-text px-2 py-0.5 rounded-full text-xs">Inactive</span>
                                    @elseif($user->status === 'banned')
                                        <span class="bg-status-inactive-bg text-status-inactive-text px-2 py-0.5 rounded-full text-xs">Banned</span>
                                    @endif
                                </div>
                            </div>
                        </div>
                    </div>
                </div>
            </div>
            
            <!-- Address Information Section -->
            <div class="bg-white border border-gray-200 rounded-md shadow-sm">
                <div class="bg-gray-50 border-b border-gray-200 px-4 py-3">
                    <h2 class="text-sm font-semibold text-gray-700 flex items-center">
                        <span class="material-icons-outlined text-primary-DEFAULT mr-2">home</span>
                        Address Information
                    </h2>
                </div>
                
                <div class="p-4">
                    <div class="space-y-3">
                        <!-- Address Line 1 -->
                        <div class="flex flex-col md:flex-row md:items-center gap-3">
                            <label class="text-xs font-medium text-gray-700 md:w-40">
                                Address Line 1
                            </label>
                            <div class="flex-1">
                                <div class="w-full text-xs border-gray-200 bg-gray-50 rounded-[1px] px-3 py-2 border">
                                    {{ $user->address_line1 ?? 'Not specified' }}
                                </div>
                            </div>
                        </div>
                        
                        <!-- Address Line 2 -->
                        <div class="flex flex-col md:flex-row md:items-center gap-3">
                            <label class="text-xs font-medium text-gray-700 md:w-40">
                                Address Line 2
                            </label>
                            <div class="flex-1">
                                <div class="w-full text-xs border-gray-200 bg-gray-50 rounded-[1px] px-3 py-2 border">
                                    {{ $user->address_line2 ?? 'Not specified' }}
                                </div>
                            </div>
                        </div>
                        
                        <!-- State -->
                        <div class="flex flex-col md:flex-row md:items-center gap-3">
                            <label class="text-xs font-medium text-gray-700 md:w-40">
                                State
                            </label>
                            <div class="flex-1">
                                <div class="w-full text-xs border-gray-200 bg-gray-50 rounded-[1px] px-3 py-2 border">
                                    {{ $user->state ?? 'Not specified' }}
                                </div>
                            </div>
                        </div>
                        
                        <!-- City -->
                        <div class="flex flex-col md:flex-row md:items-center gap-3">
                            <label class="text-xs font-medium text-gray-700 md:w-40">
                                City
                            </label>
                            <div class="flex-1">
                                <div class="w-full text-xs border-gray-200 bg-gray-50 rounded-[1px] px-3 py-2 border">
                                    {{ $user->city ?? 'Not specified' }}
                                </div>
                            </div>
                        </div>
                        
                        <!-- Postcode -->
                        <div class="flex flex-col md:flex-row md:items-center gap-3">
                            <label class="text-xs font-medium text-gray-700 md:w-40">
                                Postcode
                            </label>
                            <div class="flex-1">
                                <div class="w-full text-xs border-gray-200 bg-gray-50 rounded-[1px] px-3 py-2 border">
                                    {{ $user->postcode ?? 'Not specified' }}
                                </div>
                            </div>
                        </div>
                        
                        <!-- Country -->
                        <div class="flex flex-col md:flex-row md:items-center gap-3">
                            <label class="text-xs font-medium text-gray-700 md:w-40">
                                Country
                            </label>
                            <div class="flex-1">
                                <div class="w-full text-xs border-gray-200 bg-gray-50 rounded-[1px] px-3 py-2 border">
                                    {{ $user->country ?? 'Not specified' }}
                                </div>
                            </div>
                        </div>
                    </div>
                </div>
            </div>
            
            <!-- Organization Information Section -->
            <div class="bg-white border border-gray-200 rounded-md shadow-sm">
                <div class="bg-gray-50 border-b border-gray-200 px-4 py-3">
                    <h2 class="text-sm font-semibold text-gray-700 flex items-center">
                        <span class="material-icons-outlined text-primary-DEFAULT mr-2">business</span>
                        Organization Information
                    </h2>
                </div>
                
                <div class="p-4">
                    <div class="space-y-3">
                        <!-- Organization Type -->
                        <div class="flex flex-col md:flex-row md:items-center gap-3">
                            <label class="text-xs font-medium text-gray-700 md:w-40">
                                Organization Type
                            </label>
                            <div class="flex-1">
                                <div class="w-full text-xs border-gray-200 bg-gray-50 rounded-[1px] px-3 py-2 border">
                                    @if($user->org_type === 'company')
                                        Company
                                    @elseif($user->org_type === 'government')
                                        Government
                                    @else
                                        Not specified
                                    @endif
                                </div>
                            </div>
                        </div>
                        
                        <!-- Organization Name -->
                        <div class="flex flex-col md:flex-row md:items-center gap-3">
                            <label class="text-xs font-medium text-gray-700 md:w-40">
                                Organization Name
                            </label>
                            <div class="flex-1">
                                <div class="w-full text-xs border-gray-200 bg-gray-50 rounded-[1px] px-3 py-2 border">
                                    {{ $user->org_name ?? 'Not specified' }}
                                </div>
                            </div>
                        </div>
                        
                        <!-- Organization Address Line 1 -->
                        <div class="flex flex-col md:flex-row md:items-center gap-3">
                            <label class="text-xs font-medium text-gray-700 md:w-40">
                                Org Address Line 1
                            </label>
                            <div class="flex-1">
                                <div class="w-full text-xs border-gray-200 bg-gray-50 rounded-[1px] px-3 py-2 border">
                                    {{ $user->org_address_line1 ?? 'Not specified' }}
                                </div>
                            </div>
                        </div>
                        
                        <!-- Organization Address Line 2 -->
                        <div class="flex flex-col md:flex-row md:items-center gap-3">
                            <label class="text-xs font-medium text-gray-700 md:w-40">
                                Org Address Line 2
                            </label>
                            <div class="flex-1">
                                <div class="w-full text-xs border-gray-200 bg-gray-50 rounded-[1px] px-3 py-2 border">
                                    {{ $user->org_address_line2 ?? 'Not specified' }}
                                </div>
                            </div>
                        </div>
                        
                        <!-- Organization State -->
                        <div class="flex flex-col md:flex-row md:items-center gap-3">
                            <label class="text-xs font-medium text-gray-700 md:w-40">
                                Organization State
                            </label>
                            <div class="flex-1">
                                <div class="w-full text-xs border-gray-200 bg-gray-50 rounded-[1px] px-3 py-2 border">
                                    {{ $user->org_state ?? 'Not specified' }}
                                </div>
                            </div>
                        </div>
                        
                        <!-- Organization City -->
                        <div class="flex flex-col md:flex-row md:items-center gap-3">
                            <label class="text-xs font-medium text-gray-700 md:w-40">
                                Organization City
                            </label>
                            <div class="flex-1">
                                <div class="w-full text-xs border-gray-200 bg-gray-50 rounded-[1px] px-3 py-2 border">
                                    {{ $user->org_city ?? 'Not specified' }}
                                </div>
                            </div>
                        </div>
                        
                        <!-- Organization Postcode -->
                        <div class="flex flex-col md:flex-row md:items-center gap-3">
                            <label class="text-xs font-medium text-gray-700 md:w-40">
                                Organization Postcode
                            </label>
                            <div class="flex-1">
                                <div class="w-full text-xs border-gray-200 bg-gray-50 rounded-[1px] px-3 py-2 border">
                                    {{ $user->org_postcode ?? 'Not specified' }}
                                </div>
                            </div>
                        </div>
                        
                        <!-- Organization Country -->
                        <div class="flex flex-col md:flex-row md:items-center gap-3">
                            <label class="text-xs font-medium text-gray-700 md:w-40">
                                Organization Country
                            </label>
                            <div class="flex-1">
                                <div class="w-full text-xs border-gray-200 bg-gray-50 rounded-[1px] px-3 py-2 border">
                                    {{ $user->org_country ?? 'Not specified' }}
                                </div>
                            </div>
                        </div>
                        
                        <!-- Organization Telephone -->
                        <div class="flex flex-col md:flex-row md:items-center gap-3">
                            <label class="text-xs font-medium text-gray-700 md:w-40">
                                Organization Telephone
                            </label>
                            <div class="flex-1">
                                <div class="w-full text-xs border-gray-200 bg-gray-50 rounded-[1px] px-3 py-2 border">
                                    {{ $user->org_telephone ?? 'Not specified' }}
                                </div>
                            </div>
                        </div>
                        
                        <!-- Organization Fax -->
                        <div class="flex flex-col md:flex-row md:items-center gap-3">
                            <label class="text-xs font-medium text-gray-700 md:w-40">
                                Organization Fax
                            </label>
                            <div class="flex-1">
                                <div class="w-full text-xs border-gray-200 bg-gray-50 rounded-[1px] px-3 py-2 border">
                                    {{ $user->org_fax ?? 'Not specified' }}
                                </div>
                            </div>
                        </div>
                        
                        <!-- Organization Email -->
                        <div class="flex flex-col md:flex-row md:items-center gap-3">
                            <label class="text-xs font-medium text-gray-700 md:w-40">
                                Organization Email
                            </label>
                            <div class="flex-1">
                                <div class="w-full text-xs border-gray-200 bg-gray-50 rounded-[1px] px-3 py-2 border">
                                    {{ $user->org_email ?? 'Not specified' }}
                                </div>
                            </div>
                        </div>
                        
                        <!-- Organization Website -->
                        <div class="flex flex-col md:flex-row md:items-center gap-3">
                            <label class="text-xs font-medium text-gray-700 md:w-40">
                                Organization Website
                            </label>
                            <div class="flex-1">
                                <div class="w-full text-xs border-gray-200 bg-gray-50 rounded-[1px] px-3 py-2 border">
                                    @if($user->org_website)
                                        <a href="{{ $user->org_website }}" target="_blank" class="text-blue-600 hover:underline">
                                            {{ $user->org_website }}
                                        </a>
                                    @else
                                        Not specified
                                    @endif
                                </div>
                            </div>
                        </div>
                    </div>
                </div>
            </div>
            
            <!-- Account Information Section -->
            <div class="bg-white border border-gray-200 rounded-md shadow-sm">
                <div class="bg-gray-50 border-b border-gray-200 px-4 py-3">
                    <h2 class="text-sm font-semibold text-gray-700 flex items-center">
                        <span class="material-icons-outlined text-primary-DEFAULT mr-2">lock</span>
                        Account Information
                    </h2>
                </div>
                
                <div class="p-4">
                    <div class="space-y-3">
                        <!-- Created Date -->
                        <div class="flex flex-col md:flex-row md:items-center gap-3">
                            <label class="text-xs font-medium text-gray-700 md:w-40">
                                Created Date
                            </label>
                            <div class="flex-1">
                                <div class="w-full text-xs border-gray-200 bg-gray-50 rounded-[1px] px-3 py-2 border">
                                    {{ $user->created_at instanceof \DateTime ? $user->created_at->format('d M Y - H:i:s') : ($user->created_at ?? 'N/A') }}
                                </div>
                            </div>
                        </div>
                        
                        <!-- Last Login -->
                        <div class="flex flex-col md:flex-row md:items-center gap-3">
                            <label class="text-xs font-medium text-gray-700 md:w-40">
                                Last Login
                            </label>
                            <div class="flex-1">
                                <div class="w-full text-xs border-gray-200 bg-gray-50 rounded-[1px] px-3 py-2 border">
                                    {{ $user->last_login_at instanceof \DateTime ? $user->last_login_at->format('d M Y - H:i:s') : ($user->last_login_at ?? 'Never') }}
                                </div>
                            </div>
                        </div>

                        <!-- Package -->
                        @php
                            $packageRows = $user->package_expires_at
                                ? [
                                    'Package' => $user->package?->name ?? 'Package',
                                    'Package Started' => \App\Support\SystemSettings::dateTime($user->package_started_at),
                                    'Package Expires' => \App\Support\SystemSettings::dateTime($user->package_expires_at)
                                        . ($user->package_expires_at->lte(now()) ? ' (expired)' : ''),
                                    'Package Source' => ['purchase' => 'Bought online', 'admin' => 'Assigned by an administrator'][$user->package_source] ?? '—',
                                ]
                                : ['Package' => 'Permanent (no expiry)'];
                            if ($user->parent) {
                                $packageRows = ['Managed By' => $user->parent->name.' (Sub Admin)'] + $packageRows;
                                $packageRows['Package Source'] = 'Follows its Sub Admin';
                            }
                            $quota = \App\Support\CertificateQuota::summary($user);
                            if ($quota) {
                                $packageRows['Certificate Quota'] = number_format($quota['used']).' of '.number_format($quota['limit']).' used'
                                    .($quota['pending'] > 0 ? ', '.number_format($quota['pending']).' waiting for quota' : '')
                                    .' (period ends '.\App\Support\SystemSettings::date($quota['end']).')';
                                if ($user->parent) {
                                    $packageRows['Quota Source'] = 'Allocation from '.$user->parent->name.': '.number_format((int) $user->certificate_quota_override);
                                } elseif (\App\Support\AccountScope::isSubAdmin($user)) {
                                    $packageRows['Certificate Quota'] = number_format($quota['used']).' of '.number_format($quota['limit']).' used by its own events (the part of its pool not allocated)';
                                } elseif ($user->certificate_quota_override !== null || (int) $user->certificate_quota_bonus > 0) {
                                    $packageRows['Quota Source'] = ($user->certificate_quota_override !== null
                                            ? 'Override '.number_format($user->certificate_quota_override)
                                            : 'Package '.number_format((int) ($user->package?->certificate_quota ?? 0)))
                                        .((int) $user->certificate_quota_bonus > 0 ? ' + bonus '.number_format($user->certificate_quota_bonus) : '');
                                }
                            } elseif ($user->hasRole('Organizer')) {
                                $packageRows['Certificate Quota'] = 'Unlimited';
                            }
                        @endphp
                        @foreach($packageRows as $label => $value)
                            <div class="flex flex-col md:flex-row md:items-center gap-3">
                                <label class="text-xs font-medium text-gray-700 md:w-40">
                                    {{ $label }}
                                </label>
                                <div class="flex-1">
                                    <div class="w-full text-xs border-gray-200 bg-gray-50 rounded-[1px] px-3 py-2 border">
                                        {{ $value }}
                                    </div>
                                </div>
                            </div>
                        @endforeach
                    </div>
                </div>
            </div>
            
            @if($canManage && $user->hasAnyRole(['Organizer', 'Sub Administrator']))
            <!-- Personal Organizer Guide -->
            <div id="guide" class="bg-white border border-gray-200 rounded-md shadow-sm">
                <div class="bg-gray-50 border-b border-gray-200 px-4 py-3">
                    <h2 class="text-sm font-semibold text-gray-700 flex items-center">
                        <span class="material-icons-outlined text-primary-DEFAULT mr-2">menu_book</span>
                        Personal Organizer Guide
                    </h2>
                </div>
                <div class="p-4 text-xs text-gray-700 space-y-3">
                    <p>The Organizer manual (PDF) with two pages made for this account in front: sign-in details, who manages the account, its certificate quota and validity, first steps and whom to contact.</p>
                    @if($guidePassword)
                        <div class="p-3 bg-green-50 border border-green-200 text-green-800 rounded">
                            The password you just set is included. It stays available for download for 30 minutes after saving, then only a guide without the password can be downloaded.
                        </div>
                    @else
                        <div class="p-3 bg-amber-50 border border-amber-200 text-amber-800 rounded">
                            The system keeps passwords only in a form nobody can read, so a guide downloaded now has no password. To give this organizer a guide with sign-in details, reset the password with a temporary one: the organizer will be asked to choose a new password at the first sign-in.
                        </div>
                    @endif
                    <div class="flex flex-wrap gap-2">
                        <a href="{{ route('user.guide', $user->id) }}" class="px-3 h-[36px] bg-gradient-to-r from-blue-600 to-blue-500 hover:from-blue-700 hover:to-blue-600 text-white rounded shadow-sm font-medium flex items-center text-xs">
                            <span class="material-icons-outlined text-xs mr-1">download</span>
                            {{ $guidePassword ? 'Download Guide (with password)' : 'Download Guide (no password)' }}
                        </a>
                        @if($user->id !== auth()->id())
                        <form method="POST" action="{{ route('user.guide.reset', $user->id) }}" onsubmit="return confirm('Set a new temporary password for {{ addslashes($user->name) }} and download the guide that contains it? The current password stops working.');">
                            @csrf
                            <button type="submit" class="px-3 h-[36px] bg-gradient-to-r from-yellow-500 to-yellow-400 hover:from-yellow-600 hover:to-yellow-500 text-white rounded shadow-sm font-medium flex items-center text-xs">
                                <span class="material-icons-outlined text-xs mr-1">key</span>
                                Reset Password &amp; Download Guide
                            </button>
                        </form>
                        @endif
                    </div>
                </div>
            </div>
            @endif

            @if($pool)
            <!-- Sub Admin certificate pool -->
            <div class="bg-white border border-gray-200 rounded-md shadow-sm">
                <div class="bg-gray-50 border-b border-gray-200 px-4 py-3">
                    <h2 class="text-sm font-semibold text-gray-700 flex items-center">
                        <span class="material-icons-outlined text-primary-DEFAULT mr-2">account_balance_wallet</span>
                        Certificate Pool
                    </h2>
                </div>
                <div class="grid grid-cols-2 md:grid-cols-4 divide-x divide-gray-200 text-xs">
                    <div class="p-3"><div class="text-gray-500">Pool</div><div class="text-lg font-bold">{{ number_format($pool['total']) }}</div></div>
                    <div class="p-3"><div class="text-gray-500">Allocated to {{ number_format($pool['organizers']) }} organizer(s)</div><div class="text-lg font-bold">{{ number_format($pool['allocated']) }}</div></div>
                    <div class="p-3"><div class="text-gray-500">Used by the Sub Admin</div><div class="text-lg font-bold">{{ number_format($pool['own_used']) }}</div></div>
                    <div class="p-3"><div class="text-gray-500">Available</div><div class="text-lg font-bold {{ $pool['available'] === 0 ? 'text-red-600' : 'text-green-700' }}">{{ number_format($pool['available']) }}</div></div>
                </div>
                <p class="px-4 pb-3 text-[11px] text-gray-500">Period {{ \App\Support\SystemSettings::date($pool['start']) }} to {{ \App\Support\SystemSettings::date($pool['end']) }}. <a class="text-primary-DEFAULT underline" href="{{ route('user.management', ['tab' => 'organizer', 'managed_by' => $user->id]) }}">See its organizers</a></p>
            </div>
            @endif

            @if($canManage && $user->id !== auth()->id())
            <!-- Events of this account (read-only) -->
            <div class="bg-white border border-gray-200 rounded-md shadow-sm">
                <div class="bg-gray-50 border-b border-gray-200 px-4 py-3">
                    <h2 class="text-sm font-semibold text-gray-700 flex items-center">
                        <span class="material-icons-outlined text-primary-DEFAULT mr-2">event</span>
                        Events ({{ number_format($eventTotal) }})
                    </h2>
                </div>
                <div class="p-4">
                    @if($events->isEmpty())
                        <p class="text-xs text-gray-500">No events yet.</p>
                    @else
                        <table class="min-w-full text-xs border border-gray-200">
                            <thead><tr class="bg-gray-50 text-gray-600"><th class="py-2 px-3 text-left">Event</th><th class="py-2 px-3 text-left">Date</th><th class="py-2 px-3 text-left">Status</th><th class="py-2 px-3 text-right">Participants</th><th class="py-2 px-3 text-right">Certificates</th></tr></thead>
                            <tbody class="divide-y divide-gray-100">
                                @foreach($events as $event)
                                    <tr>
                                        <td class="py-2 px-3"><a class="text-primary-DEFAULT hover:underline" href="{{ route('event.show', $event->id) }}">{{ $event->name }}</a></td>
                                        <td class="py-2 px-3">{{ $event->start_date ? \App\Support\SystemSettings::date($event->start_date) : '—' }}</td>
                                        <td class="py-2 px-3">{{ ucfirst((string) $event->status) }}</td>
                                        <td class="py-2 px-3 text-right">{{ number_format($event->participants_count) }}</td>
                                        <td class="py-2 px-3 text-right">{{ number_format(\App\Models\Certificate::where('event_id', $event->id)->count()) }}</td>
                                    </tr>
                                @endforeach
                            </tbody>
                        </table>
                        @if($eventTotal > $events->count())
                            <p class="text-[11px] text-gray-500 mt-2">Showing the latest {{ $events->count() }}. All of them are listed under Event Management and Reports.</p>
                        @endif
                    @endif
                </div>
            </div>
            @endif

            <!-- Removed "Back to User List" button since it already exists at the top right -->
        </div>
    </div>
</x-app-layout> 