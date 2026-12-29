<?php

return [
    // The site's own code. Updates never write here.
    'custom_path' => env('CMS_CUSTOM_PATH', base_path('custom')),

    // Set by bootstrap/app.php on a site with no site.php and no key: show the setup wizard.
    'needs_setup' => (bool) env('CMS_NEEDS_SETUP', false),

    'setup_code_file' => storage_path('app/setup-code.php'),
    'site_file' => base_path('site.php'),

    // Where the Updates screen looks. The repository has to be public.
    'repository' => 'simsanderson/cms',

    // Apply database changes on the first visit after new files are copied in.
    'auto_update' => (bool) env('CMS_AUTO_UPDATE', true),

    'version_file' => storage_path('app/installed-version'),

    // What the installed package shipped, to know what a newer one dropped.
    'files_file' => storage_path('app/installed-files.txt'),
];
