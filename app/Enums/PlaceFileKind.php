<?php

namespace App\Enums;

/**
 * The two private place files of a subscriber, each behind its own link.
 */
enum PlaceFileKind: string
{
    case Places = 'places';
    case Live = 'live';

    /**
     * The users column holding the SHA-256 of this file's link.
     */
    public function column(): string
    {
        return match ($this) {
            self::Places => 'place_file_places_token_hash',
            self::Live => 'place_file_live_token_hash',
        };
    }
}
