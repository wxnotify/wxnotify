<?php

namespace App\Models;

use App\Enums\AnnouncementScope;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Relations\BelongsToMany;
use Illuminate\Support\HtmlString;
use Illuminate\Support\Str;
use Marcelodelgado\Announcements\Models\Announcement as VendorAnnouncement;

/**
 * Extends the vendor package's model rather than replacing it: the
 * announcements/announcement_user tables, casts, and dismissal-scoping
 * (visibleForDashboard()/orderedForDisplay()) it already defines are reused
 * as-is. This subclass only adds the targeting concept the package doesn't
 * have — scope/tiers columns (added by a local migration) and a dedicated
 * announcement_targeted_users pivot, kept separate from the vendor's own
 * announcement_user dismissal pivot.
 */
class Announcement extends VendorAnnouncement
{
    protected $fillable = [
        'title',
        'body',
        'type',
        'is_active',
        'is_dismissible',
        'starts_at',
        'expires_at',
        'scope',
        'tiers',
    ];

    protected function casts(): array
    {
        return [
            ...parent::casts(),
            'scope' => AnnouncementScope::class,
            'tiers' => 'array',
        ];
    }

    public function targetedUsers(): BelongsToMany
    {
        return $this->belongsToMany(User::class, 'announcement_targeted_users');
    }

    /**
     * The title as plain text, to be escaped by the view. Only a New
     * subscribers announcement fills in {name}.
     */
    public function titleFor(User $user): string
    {
        if ($this->scope !== AnnouncementScope::NewSubscribers) {
            return $this->title;
        }

        return str_replace('{name}', $user->name, $this->title);
    }

    /**
     * The body of a New subscribers announcement as safe HTML, or null for
     * every other audience, whose body stays plain text. The order is a
     * security requirement: the name is untrusted, so it is escaped and
     * inserted only after the unchanged body has been converted from Markdown.
     */
    public function bodyHtmlFor(User $user): ?HtmlString
    {
        if ($this->scope !== AnnouncementScope::NewSubscribers) {
            return null;
        }

        $html = Str::markdown($this->body, [
            'html_input' => 'strip',
            'allow_unsafe_links' => false,
            'renderer' => ['soft_break' => "<br>\n"],
        ]);

        return new HtmlString(str_replace('{name}', e($user->name), $html));
    }

    public function scopeVisibleToUser(Builder $query, User $user): Builder
    {
        return $query->where(function (Builder $query) use ($user) {
            $query->where('scope', AnnouncementScope::AllSubscribers)
                ->orWhere(fn (Builder $q) => $q->where('scope', AnnouncementScope::NewSubscribers)
                    ->when(
                        $user->created_at,
                        fn (Builder $q) => $q->where('created_at', '<=', $user->created_at),
                        fn (Builder $q) => $q->whereRaw('1 = 0'),
                    ))
                ->orWhere(fn (Builder $q) => $q->where('scope', AnnouncementScope::SpecificTiers)
                    ->when(User::hasTiers(), fn (Builder $q) => $q->whereJsonContains('tiers', $user->tier()->value)))
                ->orWhere(fn (Builder $q) => $q->where('scope', AnnouncementScope::SpecificUsers)
                    ->whereHas('targetedUsers', fn (Builder $q) => $q->whereKey($user->id)));
        });
    }
}
