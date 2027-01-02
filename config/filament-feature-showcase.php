<?php

/*
 * Release notes shown on the Admin panel ("What's new"). Literal values only: no env(),
 * helpers or class references. The version is stored without a leading "v".
 */
return [

    'current' => '0.0.45',

    // The nullable JSON column on users, and the key in it, that records the last version seen.
    'user_column' => 'preferences',

    'preference_key' => 'last_seen_version',

    // The package registers this URI, named "filament-feature-showcase.dismiss".
    'dismiss_route' => '/admin/dismiss-version-showcase',

    // Keyed by version, one entry per release.
    'changelog' => [

        '0.0.45' => [
            'title' => 'Search the Product Feed',
            'features' => [
                [
                    'icon' => 'heroicon-o-magnifying-glass',
                    'title' => 'Search by name or ID',
                    'description' => 'The Product Feed now has a search box. Enter a product name or ID, such as AFD or AFDMOB, to search products beyond the live list.',
                ],
                [
                    'icon' => 'heroicon-o-adjustments-horizontal',
                    'title' => 'Filters',
                    'description' => 'Narrow a search by product type, issuing office or how recent it is. You can also search with filters alone.',
                ],
                [
                    'icon' => 'heroicon-o-clock',
                    'title' => 'Recent searches',
                    'description' => 'Click the search box to run one of your last 10 searches again, or clear them. They\'re saved in your browser.',
                ],
                [
                    'icon' => 'heroicon-o-signal',
                    'title' => 'Back to live',
                    'description' => 'Results take the place of the live feed while you search. Select Back to live to return to it.',
                ],
                [
                    'icon' => 'heroicon-o-arrow-up-circle',
                    'title' => 'Upgrading',
                    'description' => 'No database migration or new settings, and no mobile app update needed.',
                ],
            ],
        ],
        '0.0.44' => [
            'title' => 'Stay signed in longer',
            'features' => [
                [
                    'icon' => 'heroicon-o-clock',
                    'title' => 'Sign-out after an hour',
                    'description' => 'The web app now signs you out after 60 minutes of inactivity, instead of 15. You still get a warning first.',
                ],
                [
                    'icon' => 'heroicon-o-arrow-up-circle',
                    'title' => 'Upgrading',
                    'description' => 'No database migration or new settings, and no mobile app update needed.',
                ],
            ],
        ],
        '0.0.43' => [
            'title' => 'Jump to your places on the Live Map',
            'features' => [
                [
                    'icon' => 'heroicon-o-map-pin',
                    'title' => 'Locations button',
                    'description' => 'A new button on the Live Map, beside Warnings, lists your saved places. Pick one and the map moves there.',
                ],
                [
                    'icon' => 'heroicon-o-play',
                    'title' => 'Radar waits for Play',
                    'description' => 'The map now opens on the latest radar image. Press Play to start the loop.',
                ],
                [
                    'icon' => 'heroicon-o-arrow-up-circle',
                    'title' => 'Upgrading',
                    'description' => 'No database migration or new settings, and no mobile app update needed.',
                ],
            ],
        ],
        '0.0.42' => [
            'title' => 'Four new alert sounds',
            'features' => [
                [
                    'icon' => 'heroicon-o-musical-note',
                    'title' => 'Chime 1 to Chime 4',
                    'description' => 'Four new sounds you can choose for your phone\'s alert notifications.',
                ],
                [
                    'icon' => 'heroicon-o-device-phone-mobile',
                    'title' => 'Newer app build needed',
                    'description' => 'The chimes are inside the mobile app, so update it before choosing one. An older build still lists them, but can\'t play them.',
                ],
                [
                    'icon' => 'heroicon-o-arrow-up-circle',
                    'title' => 'Upgrading',
                    'description' => 'No database migration or new settings. If you give the app to others, send them the new build before or together with this update.',
                ],
            ],
        ],
        '0.0.41' => [
            'title' => 'Apprise 2.5.0',
            'features' => [
                [
                    'icon' => 'heroicon-o-arrow-path',
                    'title' => 'Newer Apprise',
                    'description' => 'WxNotify now uses Apprise 2.5.0, which delivers to most chat, push and text message channels. Your channels and alerts need no changes.',
                ],
                [
                    'icon' => 'heroicon-o-document-text',
                    'title' => 'Long ntfy alerts',
                    'description' => 'An alert too long for an ntfy message still arrives as a text attachment, and now shows its title too.',
                ],
                [
                    'icon' => 'heroicon-o-arrow-up-circle',
                    'title' => 'Upgrading',
                    'description' => 'No database migration, new settings or app build are needed. The Apprise version is set in your Compose file, so changing WXNOTIFY_VERSION alone does not update it. Download the new release\'s compose.yaml, or change the apprise image to caronc/apprise:2.5.0, then pull. On a four-server setup, do this on server D.',
                ],
            ],
        ],
        '0.0.40' => [
            'title' => 'Outlook graphics',
            'features' => [
                [
                    'icon' => 'heroicon-o-photo',
                    'title' => 'The graphic on the outlook page',
                    'description' => 'Day 1, 2, 3 and 4-8 Convective Outlook pages now show SPC\'s graphic above the text. SPC usually posts it a few minutes after the text, so a new page may say it isn\'t posted yet. Outlooks received before this update show no graphic.',
                ],
                [
                    'icon' => 'heroicon-o-clock',
                    'title' => 'Wait for the outlook graphic',
                    'description' => 'A new setting on each of those four products in your alerts. It holds the alert until the graphic is ready, for up to 20 minutes, then sends it anyway. It\'s off by default, and notifications and emails don\'t include the picture.',
                ],
                [
                    'icon' => 'heroicon-o-device-phone-mobile',
                    'title' => 'Mobile app',
                    'description' => 'A newer app build adds the setting and shows the graphic on the product screen.',
                ],
                [
                    'icon' => 'heroicon-o-arrow-up-circle',
                    'title' => 'Upgrading (database migration)',
                    'description' => 'Update as usual and run the migrations. No new settings. If you run more than one server, OUTLOOK_MAPS_DISK must be storage they all share, as for the outlook report maps.',
                ],
            ],
        ],
        '0.0.39' => [
            'title' => 'Alerts say when an event has ended',
            'features' => [
                [
                    'icon' => 'heroicon-o-no-symbol',
                    'title' => 'Cancellations, expirations and upgrades',
                    'description' => 'When a watch, warning or advisory ends, the alert now says so, for example "Severe Thunderstorm Watch expiration". This applies to default subjects and to {product} in your own subjects.',
                ],
                [
                    'icon' => 'heroicon-o-clock',
                    'title' => '{until} skips ended events',
                    'description' => 'A cancelled or expired event no longer shows an "until" time.',
                ],
                [
                    'icon' => 'heroicon-o-exclamation-triangle',
                    'title' => 'If you use webhooks',
                    'description' => 'The alert.product value now includes the new word. An automation that matches the exact event name will no longer match ended events.',
                ],
                [
                    'icon' => 'heroicon-o-arrow-up-circle',
                    'title' => 'Upgrading',
                    'description' => 'No database migration, new settings or app build are needed.',
                ],
            ],
        ],
        '0.0.38' => [
            'title' => 'Help for new subscribers',
            'features' => [
                [
                    'icon' => 'heroicon-o-book-open',
                    'title' => 'Documentation pages',
                    'description' => 'The Documentation button now opens five short pages: Getting started, Adding a place, Adding a channel, Creating an alert, and Nothing arrived?',
                ],
                [
                    'icon' => 'heroicon-o-question-mark-circle',
                    'title' => 'Help where you need it',
                    'description' => 'My Locations, Notification Channels, the new channel steps and My Alerts have a Help button. It opens the matching page beside your work, so you don\'t lose what you\'ve typed.',
                ],
                [
                    'icon' => 'heroicon-o-photo',
                    'title' => 'Screenshots',
                    'description' => 'Four of the pages show the screens they describe. Select a picture to open it full size.',
                ],
                [
                    'icon' => 'heroicon-o-arrow-up-circle',
                    'title' => 'Upgrading',
                    'description' => 'No database migration, new settings or app build are needed. The pages are in English and describe the web dashboard.',
                ],
            ],
        ],
        '0.0.37' => [
            'title' => 'Better address lookup',
            'features' => [
                [
                    'icon' => 'heroicon-o-map-pin',
                    'title' => 'Geocodio address lookup',
                    'description' => 'Address search and pin-to-address can now use Geocodio, which finds street addresses that OpenStreetMap misses. To turn it on, the owner enters a Geocodio API key under Integrations in the admin settings. Searched addresses and pin or device positions are then sent to Geocodio, and OpenStreetMap is used when Geocodio has no usable answer. Without a key, OpenStreetMap is used as before.',
                ],
                [
                    'icon' => 'heroicon-o-pencil-square',
                    'title' => 'Edit a location\'s address',
                    'description' => 'You can now correct a saved location\'s address, for example to add a unit number. Moving the pin looks the address up again. Editing in the mobile app needs a new app build.',
                ],
                [
                    'icon' => 'heroicon-o-magnifying-glass',
                    'title' => 'Address search in the dashboard',
                    'description' => 'The location map has a new search field with a Search button. The map\'s lookups now go through your server instead of straight from your browser to OpenStreetMap.',
                ],
                [
                    'icon' => 'heroicon-o-arrow-up-circle',
                    'title' => 'Upgrading',
                    'description' => 'This release has one database migration. No new .env settings are needed. The multi-server deploy script handles the settings cache; if you update another way, run php artisan settings:clear-cache after migrating.',
                ],
            ],
        ],
        '0.0.36' => [
            'title' => 'This device on the Channels page',
            'features' => [
                [
                    'icon' => 'heroicon-o-device-phone-mobile',
                    'title' => 'The app can mark its own channel',
                    'description' => 'The channel list now tells the mobile app which phone channel belongs to the device you are using, so it can show "(This device)" next to it. You need an app build that includes the label.',
                ],
                [
                    'icon' => 'heroicon-o-trash',
                    'title' => 'Deploys clean up old images',
                    'description' => 'The multi-server deploy script now keeps the four newest versions of each WxNotify image on each app server and removes older ones. No database migration or new settings are needed.',
                ],
            ],
        ],
        '0.0.35' => [
            'title' => 'Security update',
            'features' => [
                [
                    'icon' => 'heroicon-o-shield-check',
                    'title' => 'Critical security update',
                    'description' => 'Livewire 4.4.8, used by the dashboard, let someone who was not signed in run code on the server (GHSA-cj62-77f8-5j8p). Update as soon as you can. If you think your server was attacked before updating, change APP_KEY and the passwords and keys in your settings.',
                ],
                [
                    'icon' => 'heroicon-o-arrow-path',
                    'title' => 'Other security fixes',
                    'description' => 'Filament, Laravel, Reverb and many other packages are updated to clear the remaining known security advisories.',
                ],
                [
                    'icon' => 'heroicon-o-arrow-up-circle',
                    'title' => 'Upgrading',
                    'description' => 'This release adds database migrations for the cookie banner settings. Run them before using the new version, or pages will show an error. Refresh pages that were already open. No new settings or app build are needed.',
                ],
            ],
        ],
        '0.0.34' => [
            'title' => 'Terms at sign-up',
            'features' => [
                [
                    'icon' => 'heroicon-o-document-check',
                    'title' => 'Terms at sign-up',
                    'description' => 'If you publish terms, a privacy policy or a disclaimer, the sign-up page can now link to them and require people to agree before creating an account. The time they agreed is saved on their account.',
                ],
                [
                    'icon' => 'heroicon-o-user-plus',
                    'title' => 'Google sign-in',
                    'description' => 'The sign-in and sign-up pages say that creating a new account with Google means agreeing to the same pages.',
                ],
                [
                    'icon' => 'heroicon-o-arrow-up-circle',
                    'title' => 'Upgrading',
                    'description' => 'This release adds one database migration. To turn the agreement on, set WXNOTIFY_TERMS_URL, WXNOTIFY_PRIVACY_URL and WXNOTIFY_DISCLAIMER_URL to your page addresses. If you leave them blank, sign-up works as before. Existing accounts aren\'t asked to agree. No new app build is needed.',
                ],
            ],
        ],
        '0.0.33' => [
            'title' => 'Schedule improvements',
            'features' => [
                [
                    'icon' => 'heroicon-o-clock',
                    'title' => 'Schedules are easier to keep track of',
                    'description' => 'The menu now shows how many schedules you have. My Alerts has a new Schedule column showing which schedule each alert uses, or "n/a" if it has none.',
                ],
                [
                    'icon' => 'heroicon-o-bell-alert',
                    'title' => 'Activity alerts for schedules',
                    'description' => 'Activity alert rules can now notify you when a subscriber creates, updates or deletes a schedule. Existing rules don\'t include these until you edit a rule and tick them.',
                ],
                [
                    'icon' => 'heroicon-o-arrow-up-circle',
                    'title' => 'Upgrading',
                    'description' => 'No database migrations or new settings. No new app build is needed. If you are coming from a version before 0.0.32, follow the 0.0.32 steps first.',
                ],
            ],
        ],

        '0.0.32' => [
            'title' => 'Alert schedules',
            'features' => [
                [
                    'icon' => 'heroicon-o-clock',
                    'title' => 'Choose when each alert can notify you',
                    'description' => 'Schedules replace quiet hours. Name a schedule, such as "Office hours", set the hours for each day of the week, and use it on as many alerts as you like. A schedule can be Active (only notify during these hours) or Quiet (hold alerts during these hours). Find them on the new Schedules page, or under Settings in the app. Free on every plan, up to 20 per account.',
                ],
                [
                    'icon' => 'heroicon-o-bolt',
                    'title' => 'Tornado Warnings can still get through',
                    'description' => 'Each schedule has a "Still send Tornado Warnings when this schedule holds alerts" box, ticked on new schedules.',
                ],
                [
                    'icon' => 'heroicon-o-exclamation-triangle',
                    'title' => 'Your quiet hours were carried over, so please check them',
                    'description' => 'Each old quiet-hours window is now a Quiet schedule, named like "Quiet 22:00-07:00". As before, it holds Tornado Warnings too. Tick the box on the schedule if you want them to get through.',
                ],
                [
                    'icon' => 'heroicon-o-bell-alert',
                    'title' => 'Schedules now apply to more alerts',
                    'description' => 'Lightning and threshold alerts follow them, and so do nationwide, office and county alerts, using your profile\'s timezone when there\'s no saved place. Some alerts that used to arrive overnight may now be held. Daily Weather Summary and Outlook Report alerts keep their own send time. A held alert isn\'t sent later.',
                ],
                [
                    'icon' => 'heroicon-o-arrow-up-circle',
                    'title' => 'Upgrading',
                    'description' => 'This release removes the old quiet-hours fields, so don\'t update servers one at a time. Turn on maintenance mode, stop the queue workers on every server, update the code everywhere, back up the database, run the migrations once, then restart the workers. Picking a schedule in the app needs a new app build; update the server first. Older app builds keep working, but their quiet-hours fields no longer do anything. If you are coming from a version before 0.0.25, follow the 0.0.25 steps first.',
                ],
            ],
        ],

        '0.0.31' => [
            'title' => 'Monthly test messages',
            'features' => [
                [
                    'icon' => 'heroicon-o-check-badge',
                    'title' => 'Know your channels still work',
                    'description' => 'Turn on "Monthly test" for any channel and WxNotify sends it a test on the first Tuesday of each month. Set the switch on the Channels page or in the app. It\'s off until you turn it on, it\'s free on every plan, and your profile needs a timezone first.',
                ],
                [
                    'icon' => 'heroicon-o-clock',
                    'title' => 'Your time, and quiet on severe weather days',
                    'description' => 'Tests go out at 10:00 your time unless you choose another time under "Monthly test settings" on the Channels page. If any of your saved places has a Slight risk or higher that day, the test is skipped. You can choose a different risk level there too.',
                ],
                [
                    'icon' => 'heroicon-o-list-bullet',
                    'title' => 'See what happened',
                    'description' => 'Each channel shows its last result: sent, failed or skipped, with the reason. A skipped test isn\'t retried until next month. Test messages don\'t appear in your alert history. SMS and voice tests may be charged by your provider like any other message, and they use a shorter wording.',
                ],
                [
                    'icon' => 'heroicon-o-cog-6-tooth',
                    'title' => 'For administrators',
                    'description' => 'The test day can be changed under App settings, on the General tab.',
                ],
                [
                    'icon' => 'heroicon-o-arrow-up-circle',
                    'title' => 'Upgrading',
                    'description' => 'Run the database migrations on update and restart the queue workers. The scheduler and Docker Compose files need no changes. The switch in the app needs a new app build; update the server first. If you are coming from a version before 0.0.25, follow the 0.0.25 steps first.',
                ],
            ],
        ],

        '0.0.30' => [
            'title' => 'Radar place files for GR2Analyst, GRLevel3 and Supercell-Wx',
            'features' => [
                [
                    'icon' => 'heroicon-o-map',
                    'title' => 'SPC outlooks, discussions and watches on your radar',
                    'description' => 'Six public place files draw the Storm Prediction Center\'s convective outlooks (Day 1, 2, 3 and 4-8), Mesoscale Discussions, and tornado and severe thunderstorm watches on the radar program you already use. They need no account. Copy the addresses from Tools, then Place Files, or from the public page at /place-files. If SPC can\'t be reached, a file says so instead of looking like an all-clear.',
                ],
                [
                    'icon' => 'heroicon-o-map-pin',
                    'title' => 'Your places and live position on the radar',
                    'description' => 'Two private files show your saved places as markers, and your phone\'s and Traccar devices\' last positions with the time of each. Each has its own link, shown once when you create it. Regenerating a link stops the old one, and every create or turn-off is written to the activity log. Live position is off until you turn it on. Anyone who has a link can see what it shows, so treat it like a password.',
                ],
                [
                    'icon' => 'heroicon-o-arrow-up-circle',
                    'title' => 'Upgrading',
                    'description' => 'Run the database migration on update; it adds two empty columns to users. There are no new settings and no new app build. Place Files appears under Tools for every plan. If you serve the site through Cloudflare, don\'t let a cache rule cover /place-files/me/, and make sure the trusted-proxy and client-IP settings are set so the per-address limits see real visitors. If you are coming from a version before 0.0.25, follow the 0.0.25 steps first.',
                ],
            ],
        ],

        '0.0.29' => [
            'title' => 'Phones keep their location when they sign in again',
            'features' => [
                [
                    'icon' => 'heroicon-o-map-pin',
                    'title' => 'Phone location survives a lost sign-in',
                    'description' => 'If the app loses its sign-in and you sign in again, sharing the phone\'s location now reuses the location you already had instead of creating a second one. Its alerts stay attached, and the old sign-in\'s location sharing is switched off. It matches on the phone\'s name, so two phones on one account with the same name would share one location.',
                ],
                [
                    'icon' => 'heroicon-o-arrow-up-circle',
                    'title' => 'Upgrading',
                    'description' => 'No database migration or new settings, and no new app build is needed. A phone that has already made a duplicate keeps it until you delete it from the dashboard. If you are coming from a version before 0.0.25, follow the 0.0.25 upgrade steps.',
                ],
            ],
        ],

        '0.0.28' => [
            'title' => '10-day forecast',
            'features' => [
                [
                    'icon' => 'heroicon-o-calendar-days',
                    'title' => '10-day forecast in the app',
                    'description' => 'The daily forecast under Home\'s hourly conditions now covers 10 days instead of 5. Swipe the row sideways to see the later days. No app update is needed.',
                ],
                [
                    'icon' => 'heroicon-o-squares-2x2',
                    'title' => 'A tidier Layers menu',
                    'description' => 'On the Live map, warning types are now simple checkboxes, matching SPC and My places, and the section can be folded away like the others.',
                ],
                [
                    'icon' => 'heroicon-o-arrow-up-circle',
                    'title' => 'Upgrading',
                    'description' => 'No database migration or new settings. A phone may show 5 days for a short while until the saved forecast refreshes. If you are coming from a version before 0.0.25, follow the 0.0.25 upgrade steps.',
                ],
            ],
        ],

        '0.0.27' => [
            'title' => 'A bigger Live map',
            'features' => [
                [
                    'icon' => 'heroicon-o-map',
                    'title' => 'The map fills the page',
                    'description' => 'The Live map now uses the full width beside the menu and the height of the window.',
                ],
                [
                    'icon' => 'heroicon-o-queue-list',
                    'title' => 'Warnings and Layers on the map',
                    'description' => 'Two buttons at the top right replace the side panel. Warnings lists what is in view. Layers holds the warning types, SPC layers and My places. A button is marked if something inside is unavailable or incomplete.',
                ],
                [
                    'icon' => 'heroicon-o-play',
                    'title' => 'Radar controls on the map',
                    'description' => 'Play controls and the reflectivity legend now sit along the bottom of the map.',
                ],
                [
                    'icon' => 'heroicon-o-device-phone-mobile',
                    'title' => 'Better on phones',
                    'description' => 'The same two buttons replace the bottom drawer, and radar settings are behind a gear button.',
                ],
                [
                    'icon' => 'heroicon-o-book-open',
                    'title' => 'For self-hosters',
                    'description' => 'A rewritten README with screenshots, a security policy for reporting vulnerabilities privately, and forms for bug reports and feature requests.',
                ],
                [
                    'icon' => 'heroicon-o-arrow-up-circle',
                    'title' => 'Upgrading',
                    'description' => 'No database migration or new settings. If you are coming from a version before 0.0.25, follow the 0.0.25 upgrade steps.',
                ],
            ],
        ],

        '0.0.26' => [
            'title' => 'Current Days 4-8 outlook',
            'features' => [
                [
                    'icon' => 'heroicon-o-bolt',
                    'title' => 'Days 4-8 outlook is current again',
                    'description' => 'SPC moved these files, so the Severe Weather Outlook Report was showing an outlook weeks old, with a map marked "No Longer Valid". The data, map and link now come from the new address.',
                ],
                [
                    'icon' => 'heroicon-o-map',
                    'title' => 'New map',
                    'description' => 'The SPC Days 4-8 map is now an animation that steps through the days. Some email apps show only the first one.',
                ],
                [
                    'icon' => 'heroicon-o-clock',
                    'title' => 'Out-of-date outlooks',
                    'description' => 'An outlook whose valid dates have passed is now shown as not available.',
                ],
                [
                    'icon' => 'heroicon-o-envelope',
                    'title' => 'Past reports',
                    'description' => 'Reports already sent keep the old outlook.',
                ],
                [
                    'icon' => 'heroicon-o-arrow-up-circle',
                    'title' => 'Upgrading',
                    'description' => 'No database migration or new settings. If you are coming from a version before 0.0.25, follow the 0.0.25 upgrade steps.',
                ],
            ],
        ],

        '0.0.25' => [
            'title' => 'Phones stay on their alerts after sign-out',
            'features' => [
                [
                    'icon' => 'heroicon-o-device-phone-mobile',
                    'title' => 'Signing out keeps your phone on its alerts',
                    'description' => 'Signing out, an expired sign-in or signing the phone out from the dashboard no longer removes it from alert rules. It receives nothing until it signs in again, then reconnects by itself. Turning notifications off in the app keeps it on your alerts too.',
                ],
                [
                    'icon' => 'heroicon-o-signal-slash',
                    'title' => 'Signed-out phones are marked',
                    'description' => 'The dashboard and app show "signed out" or "notifications off", and "Needs attention" flags alerts that only go to such a phone. Deleting a channel now warns you if the only other one is such a phone.',
                ],
                [
                    'icon' => 'heroicon-o-bell-alert',
                    'title' => 'Alerts that already lost a phone',
                    'description' => 'These are not restored. Add the phone to them again once.',
                ],
                [
                    'icon' => 'heroicon-o-arrow-path',
                    'title' => 'Mobile app',
                    'description' => 'A newer app build also turns notifications back on when you sign in again.',
                ],
                [
                    'icon' => 'heroicon-o-arrow-up-circle',
                    'title' => 'Upgrading (database migration)',
                    'description' => 'Stop the queue service before you update (docker compose stop queue, on server D in a four-server setup). Then update as usual and run the migration. Do not start queue again until every server is on 0.0.25 and the migration has run. No new settings.',
                ],
                [
                    'icon' => 'heroicon-o-arrow-uturn-left',
                    'title' => 'Going back to an older version',
                    'description' => 'Roll the migration back first, while still on 0.0.25. This removes signed-out phones, which older versions would otherwise send alerts to.',
                ],
            ],
        ],

        '0.0.24' => [
            'title' => 'Simpler View Product page',
            'features' => [
                [
                    'icon' => 'heroicon-o-document-text',
                    'title' => 'Original layout switch removed',
                    'description' => 'The public View Product page no longer has the "Original layout" switch. Product text is always shown in the easy-to-read layout, with wrapped lines rejoined. Stored products are unchanged.',
                ],
                [
                    'icon' => 'heroicon-o-arrow-up-circle',
                    'title' => 'Upgrading',
                    'description' => 'No database migration or new settings. Update your containers as usual.',
                ],
            ],
        ],

        '0.0.23' => [
            'title' => 'Laravel update',
            'features' => [
                [
                    'icon' => 'heroicon-o-wrench-screwdriver',
                    'title' => 'Laravel update',
                    'description' => 'WxNotify now runs on Laravel 13.46.0 (from 13.42.0), picking up the framework\'s latest fixes. Nothing changes in how WxNotify looks or behaves.',
                ],
                [
                    'icon' => 'heroicon-o-arrow-up-circle',
                    'title' => 'Upgrading',
                    'description' => 'No database migration or new settings. Update your containers as usual.',
                ],
            ],
        ],

        '0.0.22' => [
            'title' => 'Live products in the mobile app',
            'features' => [
                [
                    'icon' => 'heroicon-o-newspaper',
                    'title' => 'Live products in the mobile app',
                    'description' => 'The server can now send the mobile app the 50 newest weather products, the same selection as the web Product Feed, optionally filtered by category. The app\'s Products screen can then show a Live view that refreshes every 10 seconds, with search still available beside it. It needs an app build that includes this change. Older builds are unaffected.',
                ],
                [
                    'icon' => 'heroicon-o-arrow-up-circle',
                    'title' => 'Upgrading',
                    'description' => 'No database migration or new settings. Update your containers as usual.',
                ],
            ],
        ],

        '0.0.21' => [
            'title' => 'Full alert titles in the mobile app',
            'features' => [
                [
                    'icon' => 'heroicon-o-document-text',
                    'title' => 'Full alert titles in the mobile app',
                    'description' => 'The server now sends the title of a subscriber\'s alert along with its product, so the mobile app can head a product opened from a push notification with that title (such as "Area Forecast Discussion for Home") instead of just the product name. It applies to alerts from the last 7 days and needs an app build that includes this change. Older builds are unaffected.',
                ],
                [
                    'icon' => 'heroicon-o-arrow-up-circle',
                    'title' => 'Upgrading',
                    'description' => 'No database migration or new settings. Update your containers as usual.',
                ],
            ],
        ],

        '0.0.20' => [
            'title' => 'Inbox filters and search in the mobile app',
            'features' => [
                [
                    'icon' => 'heroicon-o-magnifying-glass',
                    'title' => 'Inbox filters and search in the mobile app',
                    'description' => 'The server can now filter a subscriber\'s alerts by kind or unread, and search them by title, so the mobile app can show filter chips and a search button on the Inbox screen. It needs an app build that includes this change. Older builds are unaffected.',
                ],
                [
                    'icon' => 'heroicon-o-arrow-up-circle',
                    'title' => 'Upgrading',
                    'description' => 'No database migration or new settings. Update your containers as usual.',
                ],
            ],
        ],

        '0.0.19' => [
            'title' => 'Place addresses in the mobile app',
            'features' => [
                [
                    'icon' => 'heroicon-o-map-pin',
                    'title' => 'Place addresses in the mobile app',
                    'description' => 'The server now sends each place\'s address with its weather, so the mobile app can show it under the location pills on the Home screen. It needs an app build that includes this change. Older builds are unaffected.',
                ],
                [
                    'icon' => 'heroicon-o-arrow-up-circle',
                    'title' => 'Upgrading',
                    'description' => 'No database migration or new settings. Update your containers as usual.',
                ],
            ],
        ],

        '0.0.18' => [
            'title' => 'Release notes and update notice',
            'features' => [
                [
                    'icon' => 'heroicon-o-sparkles',
                    'title' => 'Release notes and update notice',
                    'description' => 'The admin panel now shows what changed in each release, and tells you when a newer version is available.',
                ],
                [
                    'icon' => 'heroicon-o-shield-check',
                    'title' => 'Safer Google sign-in',
                    'description' => 'Google sign-in no longer links to an existing WxNotify account whose email address is unverified. The button is hidden without credentials. Upgrading: set all three of GOOGLE_CLIENT_ID, GOOGLE_CLIENT_SECRET and GOOGLE_REDIRECT_URI to keep it.',
                ],
                [
                    'icon' => 'heroicon-o-arrow-uturn-left',
                    'title' => 'Back to the list after saving',
                    'description' => 'In the dashboard, saving a location, alert template or Traccar server now returns to its list.',
                ],
                [
                    'icon' => 'heroicon-o-circle-stack',
                    'title' => 'Database migration when upgrading',
                    'description' => 'This release adds a database column. Image installs on one server migrate automatically. On four-server installs, run php artisan migrate --force on server A.',
                ],
            ],
        ],

    ],

];
