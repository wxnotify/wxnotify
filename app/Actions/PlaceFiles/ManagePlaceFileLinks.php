<?php

namespace App\Actions\PlaceFiles;

use App\Enums\PlaceFileKind;
use App\Models\User;
use Illuminate\Support\Str;

/**
 * The private place file links: a link is a random token shown once, and only its SHA-256 is stored, so a
 * database read never gives a working link. Each kind has its own token; issuing replaces the old one, revoking
 * clears it. A token is looked up by its hash alone and is never written to a log.
 */
class ManagePlaceFileLinks
{
    /**
     * The new plain token. It exists only in this return value.
     */
    public function issue(User $user, PlaceFileKind $kind): string
    {
        $token = Str::random(40);

        $user->forceFill([$kind->column() => hash('sha256', $token)])->saveQuietly();

        return $token;
    }

    public function revoke(User $user, PlaceFileKind $kind): void
    {
        $user->forceFill([$kind->column() => null])->saveQuietly();
    }

    public function isActive(User $user, PlaceFileKind $kind): bool
    {
        return $user->getAttribute($kind->column()) !== null;
    }

    public function userFor(string $token, PlaceFileKind $kind): ?User
    {
        if ($token === '') {
            return null;
        }

        return User::query()->where($kind->column(), hash('sha256', $token))->first();
    }
}
