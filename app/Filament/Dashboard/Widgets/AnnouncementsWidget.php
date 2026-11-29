<?php

namespace App\Filament\Dashboard\Widgets;

use App\Models\Announcement;
use Illuminate\Support\Collection;
use Marcelodelgado\Announcements\Filament\Widgets\AnnouncementsWidget as VendorAnnouncementsWidget;

/**
 * mount(), polling and dismiss() are inherited unchanged from the vendor
 * widget. getAnnouncements() adds
 * App\Models\Announcement::visibleToUser() (tier/specific-subscriber
 * targeting, absent from the vendor package) to the same
 * visibleForDashboard()/orderedForDisplay()/dismissal-exclusion query it
 * already built. The Blade view is a copy of the package's view, changed only
 * to print titleFor()/bodyHtmlFor(); compare the two after a package upgrade.
 */
class AnnouncementsWidget extends VendorAnnouncementsWidget
{
    protected string $view = 'filament.dashboard.widgets.announcements';

    /**
     * @return Collection<int, Announcement>
     */
    public function getAnnouncements(): Collection
    {
        $userId = auth()->id();

        return Announcement::query()
            ->visibleForDashboard()
            ->visibleToUser(auth()->user())
            ->orderedForDisplay()
            ->whereDoesntHave('users', function ($query) use ($userId): void {
                $query->where('users.id', $userId)
                    ->whereNotNull('announcement_user.dismissed_at');
            })
            ->get();
    }
}
