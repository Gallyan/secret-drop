<?php

namespace App\Enums;

use App\Models\MagicLink;
use Illuminate\Support\Facades\Config;

/** The two areas opened by a magic link: the owner's secrets (admin) and the global statistics (superadmin). */
enum AdminArea: string
{
    case Admin = 'admin';
    case SuperAdmin = 'superadmin';

    public function sessionKey(): string
    {
        return match ($this) {
            self::Admin => 'admin_email_hash',
            self::SuperAdmin => 'super_admin_verified',
        };
    }

    public function sessionExpiresKey(): string
    {
        return match ($this) {
            self::Admin => 'admin_expires_at',
            self::SuperAdmin => 'super_admin_expires_at',
        };
    }

    /** Session lifetime in minutes, slid forward on each dashboard visit. */
    public function sessionTtl(): int
    {
        return match ($this) {
            self::Admin => Config::integer('secrets.admin_session_ttl'),
            self::SuperAdmin => Config::integer('secrets.super_admin_session_ttl'),
        };
    }

    /** Super-admin links open only the superadmin area, owner links only the admin area. */
    public function accepts(MagicLink $magicLink): bool
    {
        return match ($this) {
            self::Admin => ! $magicLink->isSuperAdmin(),
            self::SuperAdmin => $magicLink->isSuperAdmin(),
        };
    }

    /** Value stored under the session key: the owner's email hash, or a plain flag for the super-admin. */
    public function sessionValue(MagicLink $magicLink): string|true
    {
        return match ($this) {
            self::Admin => $magicLink->email_hash,
            self::SuperAdmin => true,
        };
    }

    public function routeName(string $suffix): string
    {
        return "{$this->value}.{$suffix}";
    }

    /** @return view-string */
    public function invalidLinkView(): string
    {
        return match ($this) {
            self::Admin => 'admin.invalid-link',
            self::SuperAdmin => 'superadmin.invalid-link',
        };
    }

    /** @return view-string */
    public function verifyConfirmView(): string
    {
        return match ($this) {
            self::Admin => 'admin.verify-confirm',
            self::SuperAdmin => 'superadmin.verify-confirm',
        };
    }
}
