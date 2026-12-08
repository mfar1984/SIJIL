{{--
    "Managed By" and "Certificate Allocation" of User Management (create and edit).

    Administrator: an Organizer can be placed under a Sub Admin. It then carries
    the Sub Admin's package and period, and its certificate quota is an
    allocation from the Sub Admin's pool instead of a package and quota of its
    own (the Package fields hide while a Sub Admin is chosen).

    Sub Admin: every account it creates is an Organizer under itself, so only
    the allocation is asked for.

    Variables: $user (null on create), $isAdmin, $isSubAdmin, $subAdmins, $actorPool.
--}}
@php
    $editing = isset($user) && $user;
    $initialParent = (string) old('parent_id', $editing ? ($user->parent_id ?? '') : ($isSubAdmin ? auth()->id() : ''));
    $initialAllocation = (string) old('certificate_allocation', $editing && $user->parent_id ? ($user->certificate_quota_override ?? '') : '');
    $childQuota = $editing && $user->parent_id ? \App\Support\CertificateQuota::summary($user) : null;
    $childMinimum = $editing && $user->parent_id ? \App\Support\SubAdminPool::minimum($user) : 0;
@endphp

@if(! ($editing && $user->id === auth()->id()))
<div class="space-y-3" x-data="userManagerFields({ parentId: @js($initialParent), isSubAdmin: @js((bool) $isSubAdmin) })">
    @if($isAdmin)
        <template x-if="isOrganizer">
            <div class="flex flex-col md:flex-row md:items-center gap-3">
                <label for="parent_id" class="text-xs font-medium text-gray-700 md:w-40 flex items-center gap-1">
                    Managed By
                    <div class="tooltip-wrapper" x-data="{ show: false }">
                        <span class="material-icons-outlined text-gray-400 text-sm cursor-help" @mouseenter="show = true" @mouseleave="show = false">help_outline</span>
                        <div x-show="show" x-transition class="tooltip-content">
                            Place this Organizer under a Sub Admin. It then expires with the Sub Admin, and its certificate quota is an allocation from the Sub Admin's pool.
                        </div>
                    </div>
                </label>
                <div class="flex-1">
                    <select name="parent_id" id="parent_id" x-model="parentId"
                            class="w-full h-9 text-xs border-gray-300 rounded px-3 focus:border-primary-light focus:ring focus:ring-primary-light focus:ring-opacity-50">
                        <option value="">No Sub Admin (managed by the Administrator)</option>
                        @foreach($subAdmins as $subAdmin)
                            <option value="{{ $subAdmin['id'] }}" data-available="{{ $subAdmin['available'] ?? '' }}">
                                {{ $subAdmin['name'] }} · {{ $subAdmin['available'] === null ? 'unlimited pool' : number_format($subAdmin['available']).' free' }} · {{ $subAdmin['expires'] === 'Permanent' ? 'no expiry' : 'until '.$subAdmin['expires'] }}
                            </option>
                        @endforeach
                    </select>
                    @if($subAdmins->isEmpty())
                        <p class="text-[11px] text-gray-500 mt-1">No Sub Admin accounts yet. Create a user with the Sub Administrator role first.</p>
                    @endif
                    @error('parent_id')<p class="text-[11px] text-red-600 mt-1">{{ $message }}</p>@enderror
                </div>
            </div>
        </template>
    @else
        <input type="hidden" name="parent_id" value="{{ $initialParent }}">
    @endif

    <template x-if="isOrganizer && parentId">
        <div class="flex flex-col md:flex-row md:items-center gap-3">
            <label for="certificate_allocation" class="text-xs font-medium text-gray-700 md:w-40 flex items-center gap-1">
                Certificate Allocation
                <div class="tooltip-wrapper" x-data="{ show: false }">
                    <span class="material-icons-outlined text-gray-400 text-sm cursor-help" @mouseenter="show = true" @mouseleave="show = false">help_outline</span>
                    <div x-show="show" x-transition class="tooltip-content">
                        Certificates this Organizer may generate in the current period, taken from the Sub Admin's pool. Lowering it gives the unused part back to the pool; it cannot go below what the Organizer already generated.
                    </div>
                </div>
            </label>
            <div class="flex-1">
                <input type="number" name="certificate_allocation" id="certificate_allocation" min="{{ $childMinimum }}" step="1"
                       value="{{ $initialAllocation }}" placeholder="e.g. 10000"
                       class="w-full sm:w-48 h-9 text-xs border-gray-300 rounded px-3 focus:border-primary-light focus:ring focus:ring-primary-light focus:ring-opacity-50">
                <p class="text-[11px] text-gray-500 mt-1">
                    @if($isSubAdmin && $actorPool)
                        Your pool has {{ number_format($actorPool['available']) }} certificates free (of {{ number_format($actorPool['total']) }}, until {{ \App\Support\SystemSettings::date($actorPool['end']) }}).
                    @elseif($isSubAdmin)
                        Your pool is unlimited: leave blank for no limit.
                    @else
                        <span x-text="availableText()"></span>
                    @endif
                    @if($childQuota)
                        Now: {{ number_format($childQuota['used']) }} of {{ number_format($childQuota['limit']) }} used{{ $childQuota['pending'] > 0 ? ', '.number_format($childQuota['pending']).' waiting' : '' }}; the lowest allowed is {{ number_format($childMinimum) }}.
                    @endif
                    The account expires together with its Sub Admin.
                </p>
                @error('certificate_allocation')<p class="text-[11px] text-red-600 mt-1">{{ $message }}</p>@enderror
            </div>
        </div>
    </template>
</div>

<script>
    document.addEventListener('alpine:init', () => {
        Alpine.data('userManagerFields', (initial) => ({
            parentId: initial.parentId,
            isOrganizer: initial.isSubAdmin,

            init() {
                const role = document.getElementById('role');
                const read = () => {
                    const option = role ? role.options[role.selectedIndex] : null;
                    this.isOrganizer = initial.isSubAdmin || (!!option && option.text.trim() === 'Organizer');
                    // Later than every component's init, so the Package fields hear it.
                    const managed = this.isOrganizer && !!this.parentId;
                    setTimeout(() => window.dispatchEvent(new CustomEvent('user-managed-changed', { detail: { managed } })), 0);
                };

                read();

                if (role) {
                    role.addEventListener('change', read);
                }

                this.$watch('parentId', () => read());
            },

            availableText() {
                const option = document.querySelector('#parent_id option[value="' + this.parentId + '"]');

                if (!option) {
                    return '';
                }

                return option.dataset.available === ''
                    ? 'This Sub Admin has an unlimited pool: leave blank for no limit.'
                    : 'This Sub Admin has ' + Number(option.dataset.available).toLocaleString() + ' certificates free.';
            },
        }));
    });
</script>
@endif
