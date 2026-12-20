<?php

namespace App\Support;

use App\Enums\Role;
use App\Models\User;
use Carbon\CarbonInterface;

/**
 * The 32-character public ID of a user (`users.unique_id`), separate from the
 * database primary key. It shows where a user belongs:
 *
 *   Super Admin / Admin / Sub Admin  SA|AD|SB + timestamp(12) + random(18)
 *   Supervisor                       SP + Sub Admin code(6) + timestamp(12) + random(12)
 *   Vendor                           VN + Sub Admin code(6) + supervisor code(6) + timestamp(12) + random(6)
 *
 * A code is the last 6 characters of that person's own ID. The timestamp is
 * the account's creation time (yymmddHHMMSS). "000000" = not assigned yet.
 */
final class UniqueUserId
{
    public const LENGTH = 32;

    public const CODE_LENGTH = 6;

    private const UNASSIGNED = '000000';

    /** No 0/O or 1/I, so an ID can be read out; "000000" can never be a real code. */
    private const ALPHABET = '23456789ABCDEFGHJKLMNPQRSTUVWXYZ';

    private const PREFIX = [
        'SuperAdmin' => 'SA', 'Admin' => 'AD', 'SubAdmin' => 'SB', 'Supervisor' => 'SP', 'Vendor' => 'VN',
    ];

    public static function generate(User $user): string
    {
        $head = self::head($user);
        $time = $user->created_at instanceof CarbonInterface ? $user->created_at : now();
        $head .= $time->format('ymdHis');

        do {
            $id = $head.self::random(self::LENGTH - strlen($head));
        } while (self::taken($user, $id));

        return $id;
    }

    /** Same ID, with the Sub Admin / supervisor codes of the current parents. */
    public static function withCurrentParents(User $user): string
    {
        $head = self::head($user);

        return $head.substr($user->unique_id, strlen($head));
    }

    /** The part of a Sub Admin's / supervisor's ID that their team's IDs contain. */
    public static function code(?string $uniqueId): string
    {
        return $uniqueId === null ? self::UNASSIGNED : substr($uniqueId, -self::CODE_LENGTH);
    }

    private static function head(User $user): string
    {
        $parent = fn (?int $id): string => self::code($id === null ? null : User::whereKey($id)->value('unique_id'));

        return self::PREFIX[$user->role->value].match ($user->role) {
            Role::Supervisor => $parent($user->onboarded_by),
            Role::Vendor => $parent($user->onboarded_by).$parent($user->supervisor_user_id),
            default => '',
        };
    }

    /** Codes must be unique among Sub Admins and supervisors, or a team could not be told apart. */
    private static function taken(User $user, string $id): bool
    {
        if (in_array($user->role, [Role::SubAdmin, Role::Supervisor], true)) {
            return User::ofRole(Role::SubAdmin, Role::Supervisor)->where('unique_id', 'like', '%'.self::code($id))->exists();
        }

        return User::where('unique_id', $id)->exists();
    }

    private static function random(int $length): string
    {
        $out = '';
        for ($i = 0; $i < $length; $i++) {
            $out .= self::ALPHABET[random_int(0, strlen(self::ALPHABET) - 1)];
        }

        return $out;
    }
}
