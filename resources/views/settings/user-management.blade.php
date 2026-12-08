<x-app-layout>
    <x-slot name="breadcrumb">
        <span>Settings</span>
        <span class="mx-2 text-gray-500">/</span>
        <span>User Management</span>
    </x-slot>

    <x-slot name="title">User Management</x-slot>

    <div class="bg-white rounded shadow-md border border-gray-300">
        <div class="p-6 border-b border-gray-200">
            <div class="flex justify-between items-start">
                <div>
                    <div class="flex items-center">
                        <span class="material-icons-outlined mr-2 text-primary-DEFAULT">manage_accounts</span>
                        <h1 class="text-xl font-bold text-gray-800">User Management</h1>
                    </div>
                    <p class="text-xs text-gray-500 mt-1 ml-8">{{ $isSubAdmin ? 'Create and manage the organizer accounts under you' : 'Manage system users and their access' }}</p>
                </div>
                @can('users.create')
                <a href="{{ route('user.create') }}" class="bg-gradient-to-r from-blue-600 to-blue-500 hover:from-blue-700 hover:to-blue-600 text-white px-3 h-[36px] rounded shadow-sm font-medium flex items-center text-xs transition-colors duration-200 ease-in-out">
                    <span class="material-icons-outlined text-xs mr-1">add_circle</span>
                    {{ $isSubAdmin ? 'Create New Organizer' : 'Create New User' }}
                </a>
                @endcan
            </div>
        </div>
        
        <div class="p-4">
            @if (session('success'))
                <div class="mb-4 p-3 bg-green-50 border border-green-200 text-green-700 rounded text-xs">
                    {{ session('success') }}
                </div>
            @endif
            
            @if (session('error'))
                <div class="mb-4 p-3 bg-red-50 border border-red-200 text-red-700 rounded text-xs">
                    {{ session('error') }}
                </div>
            @endif
            
            {{-- Tabs by role. A Sub Admin sees only the Organizers under it. --}}
            <div class="border-b border-gray-200 mb-4">
                <div class="flex flex-wrap -mb-px">
                    @foreach($tabs as $key => $label)
                        <a href="{{ route('user.management', ['tab' => $key]) }}"
                           class="inline-flex items-center py-3 px-4 text-xs font-medium leading-5 border-b-2 focus:outline-none transition {{ $tab === $key ? 'border-primary-DEFAULT text-primary-DEFAULT' : 'border-transparent text-gray-500 hover:text-gray-700 hover:border-gray-300' }}">
                            <span class="material-icons-outlined text-sm mr-2">{{ ['administrator' => 'admin_panel_settings', 'sub_admin' => 'supervisor_account', 'organizer' => 'person', 'other' => 'group'][$key] ?? 'group' }}</span>
                            {{ $isSubAdmin && $key === 'organizer' ? 'My Organizers' : $label }}
                            <span class="ml-2 px-2 py-0.5 rounded-full text-[11px] {{ $tab === $key ? 'bg-blue-100 text-primary-DEFAULT' : 'bg-gray-100 text-gray-600' }}">{{ number_format($counts[$key] ?? 0) }}</span>
                        </a>
                    @endforeach
                </div>
            </div>

            @if($isSubAdmin)
                {{-- The Sub Admin's certificate pool and the transfer form. --}}
                <div class="mb-4 border border-gray-200 rounded" x-data="{ open: {{ $errors->has('amount') || $errors->has('to') || $errors->has('from') ? 'true' : 'false' }} }">
                    @if($pool)
                        <div class="grid grid-cols-2 md:grid-cols-4 divide-x divide-gray-200 text-xs">
                            <div class="p-3"><div class="text-gray-500">Certificate pool</div><div class="text-lg font-bold text-gray-800">{{ number_format($pool['total']) }}</div><div class="text-[11px] text-gray-500">until {{ \App\Support\SystemSettings::date($pool['end']) }}</div></div>
                            <div class="p-3"><div class="text-gray-500">Allocated to organizers</div><div class="text-lg font-bold text-gray-800">{{ number_format($pool['allocated']) }}</div><div class="text-[11px] text-gray-500">{{ number_format($pool['organizers']) }} organizer(s)</div></div>
                            <div class="p-3"><div class="text-gray-500">Used by you</div><div class="text-lg font-bold text-gray-800">{{ number_format($pool['own_used']) }}</div><div class="text-[11px] text-gray-500">your own events</div></div>
                            <div class="p-3"><div class="text-gray-500">Available</div><div class="text-lg font-bold {{ $pool['available'] === 0 ? 'text-red-600' : 'text-green-700' }}">{{ number_format($pool['available']) }}</div><div class="text-[11px] text-gray-500">for you or new allocations</div></div>
                        </div>
                        <div class="border-t border-gray-200 px-3 py-2 flex flex-wrap items-center justify-between gap-2 bg-gray-50">
                            <p class="text-[11px] text-gray-600">Give each organizer an allocation from your pool. Unused certificates can be taken back or moved to another organizer at any time.</p>
                            <button type="button" @click="open = !open" class="h-8 px-3 bg-primary-DEFAULT hover:bg-primary-dark text-white rounded text-xs flex items-center">
                                <span class="material-icons-outlined text-xs mr-1">swap_horiz</span> Transfer Quota
                            </button>
                        </div>
                        <form method="POST" action="{{ route('user.quota.transfer', auth()->id()) }}" x-show="open" x-cloak class="border-t border-gray-200 p-3 flex flex-wrap items-end gap-2">
                            @csrf
                            <label class="text-xs text-gray-700">From
                                <select name="from" class="block mt-1 h-9 text-xs border-gray-300 rounded pl-3 pr-8 w-56">
                                    <option value="0" @selected(old('from') === '0')>My balance ({{ number_format($pool['available']) }} free)</option>
                                    @foreach($transferTargets as $target)
                                        @php($targetQuota = \App\Support\CertificateQuota::summary($target))
                                        <option value="{{ $target->id }}" @selected((string) old('from') === (string) $target->id)>{{ $target->name }} ({{ $targetQuota ? number_format($targetQuota['remaining']).' unused' : 'unlimited' }})</option>
                                    @endforeach
                                </select>
                            </label>
                            <label class="text-xs text-gray-700">To
                                <select name="to" class="block mt-1 h-9 text-xs border-gray-300 rounded pl-3 pr-8 w-56">
                                    <option value="0" @selected(old('to') === '0')>My balance</option>
                                    @foreach($transferTargets as $target)
                                        <option value="{{ $target->id }}" @selected((string) old('to') === (string) $target->id)>{{ $target->name }}</option>
                                    @endforeach
                                </select>
                            </label>
                            <label class="text-xs text-gray-700">Certificates
                                <input type="number" name="amount" min="1" step="1" value="{{ old('amount') }}" class="block mt-1 h-9 text-xs border-gray-300 rounded px-3 w-32" required>
                            </label>
                            <button type="submit" class="h-9 px-3 bg-gradient-to-r from-green-600 to-green-500 text-white rounded text-xs flex items-center">
                                <span class="material-icons-outlined text-xs mr-1">check</span> Transfer
                            </button>
                            @foreach(['from', 'to', 'amount'] as $field)
                                @error($field)<p class="w-full text-[11px] text-red-600">{{ $message }}</p>@enderror
                            @endforeach
                        </form>
                    @else
                        <p class="p-3 text-xs text-gray-600">Your account has no certificate limit, so your organizers can also be left unlimited.</p>
                    @endif
                </div>
            @endif

            {{-- Search takes the remaining space; the filters keep their own width. --}}
            <form method="GET" action="{{ route('user.management') }}" class="flex flex-wrap items-center gap-2 mb-4">
                <input type="hidden" name="tab" value="{{ $tab }}">
                <input type="text" name="search" id="searchInput" value="{{ request('search') }}"
                       placeholder="Search name, email, organization..."
                       class="flex-1 min-w-[12rem] h-9 text-xs border-gray-300 rounded px-3 focus:border-primary-light focus:ring focus:ring-primary-light focus:ring-opacity-50">

                <select name="status" onchange="this.form.submit()"
                        class="h-9 text-xs border-gray-300 rounded pl-3 pr-8 w-[9rem] shrink-0 focus:border-primary-light focus:ring focus:ring-primary-light focus:ring-opacity-50">
                    <option value="">All Status</option>
                    <option value="active" @if(request('status') == 'active') selected @endif>Active</option>
                    <option value="inactive" @if(request('status') == 'inactive') selected @endif>Inactive</option>
                    <option value="banned" @if(request('status') == 'banned') selected @endif>Banned</option>
                </select>

                @if($isAdmin && $tab === 'organizer' && $subAdmins->isNotEmpty())
                    <select name="managed_by" onchange="this.form.submit()"
                            class="h-9 text-xs border-gray-300 rounded pl-3 pr-8 w-[13rem] shrink-0 focus:border-primary-light focus:ring focus:ring-primary-light focus:ring-opacity-50">
                        <option value="">All managers</option>
                        <option value="none" @selected(request('managed_by') === 'none')>Not under a Sub Admin</option>
                        @foreach($subAdmins as $subAdmin)
                            <option value="{{ $subAdmin->id }}" @selected((string) request('managed_by') === (string) $subAdmin->id)>Under {{ $subAdmin->name }}</option>
                        @endforeach
                    </select>
                @endif

                <button type="submit"
                        class="h-9 px-3 bg-primary-DEFAULT hover:bg-primary-dark text-white rounded text-xs flex items-center shrink-0 transition-colors duration-200 ease-in-out" title="Search">
                    <span class="material-icons-outlined text-xs">search</span>
                </button>

                @if(request('search') || request('status') || request('managed_by'))
                    <a href="{{ route('user.management', ['tab' => $tab]) }}" class="text-xs text-gray-500 underline shrink-0">Reset</a>
                @endif
            </form>
            
            <!-- Search Results Summary -->
            @if(request('search') || request('status') || request('managed_by'))
                <div class="bg-blue-50 border border-blue-200 text-blue-700 px-4 py-2 rounded mb-4 text-xs">
                    <span class="font-medium">Search Results:</span>
                    @if(request('search'))
                        <span class="ml-2">Searching for "{{ request('search') }}"</span>
                    @endif
                    @if(request('status'))
                        <span class="ml-2">Status: {{ ucfirst(request('status')) }}</span>
                    @endif
                    @if(request('managed_by'))
                        <span class="ml-2">Manager: {{ request('managed_by') === 'none' ? 'none' : ($subAdmins->firstWhere('id', (int) request('managed_by'))->name ?? 'Unknown') }}</span>
                    @endif
                    <span class="ml-2">({{ $users->total() }} results)</span>
                </div>
            @endif
            
            <!-- Users Table -->
            <div class="overflow-visible border border-gray-200 rounded">
                <table class="min-w-full border-collapse">
                    <thead>
                        <tr class="bg-primary-light text-white text-xs uppercase">
                            <th class="py-3 px-4 text-left rounded-tl">Name</th>
                            <th class="py-3 px-4 text-left">Email</th>
                            <th class="py-3 px-4 text-left">Role</th>
                            @if($isAdmin && $tab === 'organizer')
                                <th class="py-3 px-4 text-left">Managed By</th>
                            @endif
                            <th class="py-3 px-4 text-left">{{ $tab === 'sub_admin' ? 'Package & Pool' : ($isSubAdmin ? 'Allocation' : 'Package') }}</th>
                            <th class="py-3 px-4 text-left">Create Date</th>
                            <th class="py-3 px-4 text-left">Last Login</th>
                            <th class="py-3 px-4 text-left">Status</th>
                            <th class="py-3 px-4 text-center rounded-tr">Action</th>
                        </tr>
                    </thead>
                    <tbody class="divide-y divide-gray-100">
                        @foreach($users as $user)
                            <tr class="text-xs hover:bg-gray-50">
                                <td class="py-3 px-4 font-medium">{{ $user->name }}</td>
                                <td class="py-3 px-4">{{ $user->email }}</td>
                                <td class="py-3 px-4">
                                    @if($user->roles && $user->roles->count() > 0)
                                        {{ $user->getRoleNames()->first() }}
                                    @else
                                        No Role
                                    @endif
                                </td>
                                @if($isAdmin && $tab === 'organizer')
                                    <td class="py-3 px-4">
                                        @if($user->parent)
                                            <a href="{{ route('user.show', $user->parent->id) }}" class="text-primary-DEFAULT hover:underline">{{ $user->parent->name }}</a>
                                        @else
                                            <span class="text-gray-400">—</span>
                                        @endif
                                    </td>
                                @endif
                                <td class="py-3 px-4">
                                    @if($isSubAdmin)
                                        {{-- The Sub Admin sees the allocation; the dates are its own. --}}
                                    @elseif($user->package_expires_at)
                                        <span>{{ $user->package?->name ?? 'Package' }}</span> <span class="whitespace-nowrap">· {{ \App\Support\SystemSettings::date($user->package_expires_at) }}</span>
                                        @if($user->package_expires_at->lte(now()))
                                            <span class="ml-1 bg-red-100 text-red-700 px-2 py-0.5 rounded-full text-[11px]">Expired</span>
                                        @elseif($user->package_expires_at->lte(now()->addDays(7)))
                                            <span class="ml-1 bg-amber-100 text-amber-800 px-2 py-0.5 rounded-full text-[11px]">Expiring</span>
                                        @endif
                                    @else
                                        <span class="text-gray-600">Permanent</span>
                                    @endif
                                    @php($rowQuota = \App\Support\CertificateQuota::summary($user))
                                    @php($rowPool = $tab === 'sub_admin' ? \App\Support\SubAdminPool::summary($user) : null)
                                    @if($rowPool)
                                        <div class="text-[11px] mt-0.5 text-gray-600">
                                            Pool {{ number_format($rowPool['total']) }} · allocated {{ number_format($rowPool['allocated']) }} · own use {{ number_format($rowPool['own_used']) }} · <span class="{{ $rowPool['available'] === 0 ? 'text-red-600' : 'text-green-700' }}">{{ number_format($rowPool['available']) }} free</span>
                                        </div>
                                        <div class="text-[11px] text-gray-500">{{ number_format($rowPool['organizers']) }} organizer(s)</div>
                                    @elseif($tab === 'sub_admin')
                                        <div class="text-[11px] mt-0.5 text-gray-500">Pool unlimited · {{ number_format(\App\Models\User::where('parent_id', $user->id)->count()) }} organizer(s)</div>
                                    @elseif($rowQuota)
                                        <div class="text-[11px] mt-0.5 {{ $rowQuota['remaining'] === 0 ? 'text-red-600' : ($rowQuota['percent'] >= 80 ? 'text-amber-700' : 'text-gray-500') }}">
                                            Certificates {{ number_format($rowQuota['used']) }}/{{ number_format($rowQuota['limit']) }}@if($rowQuota['pending'] > 0), {{ number_format($rowQuota['pending']) }} waiting @endif
                                        </div>
                                    @elseif($isSubAdmin)
                                        <span class="text-gray-600">Unlimited</span>
                                    @endif
                                </td>
                                <td class="py-3 px-4">{{ $user->created_at instanceof \DateTime ? $user->created_at->format('d M Y - H:i:s') : ($user->created_at ?? 'N/A') }}</td>
                                <td class="py-3 px-4">{{ $user->last_login_at instanceof \DateTime ? $user->last_login_at->format('d M Y - H:i:s') : ($user->last_login_at ?? 'Never') }}</td>
                                <td class="py-3 px-4">
                                    @if($user->status === 'active')
                                        <span class="bg-status-active-bg text-status-active-text px-2 py-1 rounded-full text-xs">Active</span>
                                    @elseif($user->status === 'inactive')
                                        <span class="bg-status-pending-bg text-status-pending-text px-2 py-1 rounded-full text-xs">Inactive</span>
                                    @elseif($user->status === 'banned')
                                        <span class="bg-status-inactive-bg text-status-inactive-text px-2 py-1 rounded-full text-xs">Banned</span>
                                    @endif
                                </td>
                                <td class="py-3 px-4">
                                    @php($rowManage = \App\Support\AccountScope::canManageUser(auth()->user(), $user))
                                    <div class="flex justify-center space-x-2">
                                        <a href="{{ route('user.show', $user->id) }}" class="p-1 bg-blue-50 rounded hover:bg-blue-100 border border-blue-100" title="View">
                                            <span class="material-icons-outlined text-primary-DEFAULT text-xs">visibility</span>
                                        </a>
                                        @if($rowManage && $user->hasAnyRole(['Organizer', 'Sub Administrator']))
                                        <a href="{{ route('user.show', $user->id) }}#guide" class="p-1 bg-green-50 rounded hover:bg-green-100 border border-green-100" title="Personal Organizer Guide (PDF)">
                                            <span class="material-icons-outlined text-green-700 text-xs">menu_book</span>
                                        </a>
                                        @endif
                                        @if($rowManage)
                                        @can('users.update')
                                        <a href="{{ route('user.edit', $user->id) }}" class="p-1 bg-yellow-50 rounded hover:bg-yellow-100 border border-yellow-100" title="Edit">
                                            <span class="material-icons-outlined text-yellow-600 text-xs">edit</span>
                                        </a>
                                        @endcan
                                        
                                        <div class="relative" x-data="{ statusDropdownOpen{{ $user->id }}: false }">
                                            @can('users.update')
                                            <button @click="statusDropdownOpen{{ $user->id }} = !statusDropdownOpen{{ $user->id }}" class="p-1 bg-purple-50 rounded hover:bg-purple-100 border border-purple-100" title="Status Actions">
                                                <span class="material-icons-outlined text-purple-600 text-xs">settings</span>
                                            </button>
                                            @endcan
                                            <div x-show="statusDropdownOpen{{ $user->id }}" @click.outside="statusDropdownOpen{{ $user->id }} = false" class="absolute right-0 mt-2 z-50 w-48 bg-white rounded-md shadow-lg">
                                                <div class="py-1 border border-gray-200 rounded-md">
                                                    @can('users.update')
                                                    <form method="POST" action="{{ route('user.status', ['user' => $user->id, 'status' => 'active']) }}">
                                                        @csrf
                                                        @method('PATCH')
                                                        <button type="submit" class="block w-full text-left px-4 py-2 text-xs text-gray-700 hover:bg-gray-100 {{ $user->status === 'active' ? 'bg-gray-100' : '' }}">
                                                            <span class="inline-block w-3 h-3 rounded-full bg-green-500 mr-2"></span>
                                                            Set Active
                                                        </button>
                                                    </form>
                                                    
                                                    <form method="POST" action="{{ route('user.status', ['user' => $user->id, 'status' => 'inactive']) }}">
                                                        @csrf
                                                        @method('PATCH')
                                                        <button type="submit" class="block w-full text-left px-4 py-2 text-xs text-gray-700 hover:bg-gray-100 {{ $user->status === 'inactive' ? 'bg-gray-100' : '' }}">
                                                            <span class="inline-block w-3 h-3 rounded-full bg-yellow-500 mr-2"></span>
                                                            Set Inactive
                                                        </button>
                                                    </form>
                                                    
                                                    <form method="POST" action="{{ route('user.status', ['user' => $user->id, 'status' => 'banned']) }}">
                                                        @csrf
                                                        @method('PATCH')
                                                        <button type="submit" class="block w-full text-left px-4 py-2 text-xs text-gray-700 hover:bg-gray-100 {{ $user->status === 'banned' ? 'bg-gray-100' : '' }}">
                                                            <span class="inline-block w-3 h-3 rounded-full bg-red-500 mr-2"></span>
                                                            Set Banned
                                                        </button>
                                                    </form>
                                                    @endcan
                                                </div>
                                            </div>
                                        </div>

                                        @can('users.delete')
                                        <form method="POST" action="{{ route('user.destroy', $user->id) }}" onsubmit="return confirm('Are you sure you want to delete this user?')" class="inline-block">
                                            @csrf
                                            @method('DELETE')
                                            <button type="submit" class="p-1 bg-red-50 rounded hover:bg-red-100 border border-red-100" title="Delete">
                                                <span class="material-icons-outlined text-red-600 text-xs">delete</span>
                                            </button>
                                        </form>
                                        @endcan
                                        @endif
                                    </div>
                                </td>
                            </tr>
                        @endforeach
                    </tbody>
                </table>
            </div>
            
            <!-- Pagination -->
            <div class="mt-6 flex flex-col sm:flex-row sm:items-center sm:justify-between">
                <div class="mb-2 sm:mb-0 text-xs text-gray-500">
                    @if($users->total() > 0)
                        Showing <span class="font-medium">{{ $users->firstItem() }}</span> to <span class="font-medium">{{ $users->lastItem() }}</span> of <span class="font-medium">{{ $users->total() }}</span> entries
                    @else
                        Showing <span class="font-medium">0</span> to <span class="font-medium">0</span> of <span class="font-medium">0</span> entries
                    @endif
                </div>
                <div class="flex justify-end">
                    {{ $users->appends(request()->query())->links('components.pagination-modern') }}
                </div>
            </div>
        </div>
    </div>

    <!-- JavaScript for search debounce -->
    <script>
        document.addEventListener('DOMContentLoaded', function() {
            const searchInput = document.getElementById('searchInput');
            let searchTimeout;

            searchInput.addEventListener('input', function() {
                clearTimeout(searchTimeout);
                searchTimeout = setTimeout(() => {
                    this.form.submit();
                }, 500);
            });
        });
    </script>
</x-app-layout> 