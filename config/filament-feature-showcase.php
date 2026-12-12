<?php

/*
 * Release notes shown on the Admin panel ("What's new"). Literal values only: no env(),
 * helpers or class references. The version is stored without a leading "v".
 */
return [

    'current' => '0.0.24',

    // The nullable JSON column on users, and the key in it, that records the last version seen.
    'user_column' => 'preferences',

    'preference_key' => 'last_seen_version',

    // The package registers this URI, named "filament-feature-showcase.dismiss".
    'dismiss_route' => '/admin/dismiss-version-showcase',

    // Keyed by version, one entry per release.
    'changelog' => [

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
