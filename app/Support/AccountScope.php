<?php

namespace App\Support;

use App\Models\User;

/**
 * Who may see and act on whose records.
 *
 *  - Administrator: everything.
 *  - Sub Administrator: its own records, and read-only access to the records of
 *    the Organizer accounts under it (users.parent_id = its id). It manages
 *    those accounts in User Management, but never another Sub Administrator's.
 *  - Organizer (and any other role): its own records only, as before.
 *
 * "Records" are owned through user_id (events, and everything hanging off an
 * event). Viewing and changing are separate questions: a Sub Administrator may
 * view an Organizer's event but only the owner (or an Administrator) changes it.
 */
class AccountScope
{
    public const ADMINISTRATOR = 'Administrator';

    public const SUB_ADMIN = 'Sub Administrator';

    public const ORGANIZER = 'Organizer';

    /**
     * @var array<int, list<int>>
     */
    private static array $managed = [];

    public static function flush(): void
    {
        static::$managed = [];
    }

    public static function isAdministrator(?User $user): bool
    {
        return static::hasRole($user, self::ADMINISTRATOR);
    }

    public static function isSubAdmin(?User $user): bool
    {
        return static::hasRole($user, self::SUB_ADMIN);
    }

    public static function isOrganizer(?User $user): bool
    {
        return static::hasRole($user, self::ORGANIZER);
    }

    /**
     * True when this account belongs to a Sub Administrator.
     */
    public static function isManaged(?User $user): bool
    {
        return $user !== null && ! empty($user->parent_id);
    }

    public static function parentOf(?User $user): ?User
    {
        if (! static::isManaged($user)) {
            return null;
        }

        return User::withTrashed()->with('package')->find($user->parent_id);
    }

    /**
     * Ids of the (not deleted) Organizer accounts under a Sub Administrator.
     *
     * @return list<int>
     */
    public static function managedIds(User $subAdmin): array
    {
        if (! array_key_exists($subAdmin->id, static::$managed)) {
            static::$managed[$subAdmin->id] = User::where('parent_id', $subAdmin->id)
                ->pluck('id')
                ->map(fn ($id) => (int) $id)
                ->all();
        }

        return static::$managed[$subAdmin->id];
    }

    /**
     * The user_id values whose records this account may see, or null for all.
     *
     * @return list<int>|null
     */
    public static function visibleOwnerIds(?User $user): ?array
    {
        if (! $user) {
            return [];
        }

        if (static::isAdministrator($user)) {
            return null;
        }

        if (static::isSubAdmin($user)) {
            return array_values(array_unique(array_merge([(int) $user->id], static::managedIds($user))));
        }

        return [(int) $user->id];
    }

    /**
     * Restrict a query on an owner column to what this account may see.
     *
     * @template TQuery of \Illuminate\Database\Eloquent\Builder|\Illuminate\Database\Query\Builder
     *
     * @param  TQuery  $query
     * @return TQuery
     */
    public static function scope($query, ?User $user, string $column = 'user_id')
    {
        $ids = static::visibleOwnerIds($user);

        if ($ids !== null) {
            $query->whereIn($column, $ids);
        }

        return $query;
    }

    public static function canView(?User $user, $ownerId): bool
    {
        $ids = static::visibleOwnerIds($user);

        return $ids === null || ($ownerId !== null && in_array((int) $ownerId, $ids, true));
    }

    /**
     * Changing a record: its owner or an Administrator.
     */
    public static function canManage(?User $user, $ownerId): bool
    {
        if (! $user) {
            return false;
        }

        return static::isAdministrator($user) || ($ownerId !== null && (int) $ownerId === (int) $user->id);
    }

    /**
     * Whether $actor may manage the account $target in User Management.
     */
    public static function canManageUser(?User $actor, User $target): bool
    {
        if (! $actor) {
            return false;
        }

        if (static::isAdministrator($actor)) {
            return true;
        }

        return static::isSubAdmin($actor)
            && (int) $target->parent_id === (int) $actor->id
            && (int) $target->id !== (int) $actor->id;
    }

    /**
     * Whether $actor may open the account $target's details page.
     */
    public static function canViewUser(?User $actor, User $target): bool
    {
        return $actor !== null
            && ((int) $actor->id === (int) $target->id || static::canManageUser($actor, $target));
    }

    private static function hasRole(?User $user, string $role): bool
    {
        if (! $user) {
            return false;
        }

        try {
            return $user->hasRole($role);
        } catch (\Throwable) {
            // No roles tables in a minimal test schema.
            return false;
        }
    }
}
