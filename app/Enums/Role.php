<?php

namespace App\Enums;

/**
 * Account types. The values match the role strings stored by the Node/Mongo
 * app, so tokens, the React app and imported data all speak the same names.
 */
enum Role: string
{
    case SuperAdmin = 'SuperAdmin';
    case Admin = 'Admin';
    case SubAdmin = 'SubAdmin';
    case Supervisor = 'Supervisor';
    case Vendor = 'Vendor';

    /** Roles that sign in with email + role and may hold a password. */
    public function isStaff(): bool
    {
        return in_array($this, [self::SuperAdmin, self::Admin, self::SubAdmin], true);
    }

    /** Roles that may use the Admin area of the app. */
    public function isAdminLike(): bool
    {
        return in_array($this, [self::SuperAdmin, self::Admin], true);
    }
}
