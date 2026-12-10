<?php

/*
 * Android App Links: lets links to this site (courses, jobs, events) open in
 * the participant app. Served at /.well-known/assetlinks.json.
 *
 * Android only opens links in the app when the app's signing certificate is
 * listed here. Play-installed apps are signed with Google's app signing key:
 * copy its SHA-256 from Play Console > Test and release > App integrity >
 * App signing, and add it to ANDROID_APP_SHA256 in .env (comma-separated for
 * several). The upload key below covers builds installed directly.
 */
return [
    'android_package' => env('ANDROID_APP_PACKAGE', 'org.elevateher360.app'),

    'android_sha256' => array_values(array_unique(array_filter(array_map(
        fn ($v) => strtoupper(trim($v)),
        array_merge(
            // Upload key (CN=Waks Kenneth, O=WITU).
            ['81:F8:63:0B:E6:E9:A5:9D:61:07:CE:FF:BE:7C:70:5D:1D:3D:92:8D:E1:6C:96:C1:DA:62:E2:EA:50:82:F6:3C'],
            explode(',', (string) env('ANDROID_APP_SHA256', '')),
        ),
    )))),
];
