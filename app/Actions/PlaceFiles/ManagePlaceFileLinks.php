<?php

namespace App\Actions\PlaceFiles;

use App\Enums\PlaceFileKind;
use App\Models\User;
use Illuminate\Support\Str;

/**
 * The private place file links: a link is a random token shown once, and only its SHA-256 is stored, so a
 * database read never gives a working link. Each kind has its own token; issuing replaces the old one, revoking
 * clears it, and each change is audit-logged (which file, never the link). A token is looked up by its hash alone and is never written to a log.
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
        $this->record($user, $kind, 'place-file-link-issued', 'Created a radar place file link');

        return $token;
    }

    public function revoke(User $user, PlaceFileKind $kind): void
    {
        $user->forceFill([$kind->column() => null])->saveQuietly();
        $this->record($user, $kind, 'place-file-link-revoked', 'Turned off a radar place file link');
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

    /**
     * An audit entry for a link being made, replaced or turned off, with only which file it was: a link, its hash
     * and the stored column are never written to the log.
     */
    private function record(User $user, PlaceFileKind $kind, string $event, string $description): void
    {
        activity()->performedOn($user)->event($event)->withProperties(['file' => $kind->value])->log($description);
    }
}
