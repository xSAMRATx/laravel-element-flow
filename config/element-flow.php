<?php

/*
|--------------------------------------------------------------------------
| Element Flow settings
|--------------------------------------------------------------------------
|
| Everything works without touching this file. Change a value with a line
| in your .env file, or publish this file with:
|
|   php artisan vendor:publish --tag=element-flow-config
|
*/

return [

    /*
    | On or off. Leave it empty (null) and Element Flow turns itself on only
    | when APP_ENV=local and APP_DEBUG=true. In production it is ALWAYS off,
    | even if you set this to true by mistake.
    */
    'enabled' => env('ELEMENT_FLOW_ENABLED'),

    /*
    | The address of the Element Flow screen: http://your-app.test/element-flow
    */
    'path' => env('ELEMENT_FLOW_PATH', 'element-flow'),

    /*
    | Where traces are saved (plain JSON files, no database needed).
    */
    'storage_path' => env('ELEMENT_FLOW_STORAGE', storage_path('element-flow')),

    /*
    | How many traces to keep. The oldest ones are removed automatically.
    | Pinned traces are never removed and do not count towards this number.
    */
    'keep' => (int) env('ELEMENT_FLOW_KEEP', 50),

    /*
    | Which editor opens when you click a file:line link.
    | Supported: vscode, cursor, phpstorm, sublime, idea
    */
    'editor' => env('ELEMENT_FLOW_EDITOR', 'vscode'),

    /*
    | Only needed for Docker, WSL or a VM, where the path inside the server
    | is different from the path on your computer. Example:
    |   ELEMENT_FLOW_LOCAL_PATH="D:/SAMRAT/PROJECTS/bio-vault"
    | Leave empty when you run "php artisan serve" on your own PC.
    */
    'local_path' => env('ELEMENT_FLOW_LOCAL_PATH'),

    /*
    | Add <script src="/element-flow/client.js"> to every HTML page, so
    | Alt+click works without any setup.
    */
    'inject_script' => env('ELEMENT_FLOW_INJECT', true),

    /*
    | Add a small data-ef-src="file:line" attribute to HTML tags in your Blade
    | views, so Element Flow knows the exact line of every element.
    | Run "php artisan view:clear" after changing this.
    */
    'annotate_blade' => env('ELEMENT_FLOW_ANNOTATE_BLADE', true),

    /*
    | After an Alt+click, every request the page sends during this many
    | milliseconds belongs to the trace.
    */
    'capture_window_ms' => (int) env('ELEMENT_FLOW_WINDOW_MS', 1500),

    /*
    | Warnings shown in the trace.
    */
    'slow_query_ms' => (int) env('ELEMENT_FLOW_SLOW_QUERY_MS', 100),
    'n_plus_one_threshold' => (int) env('ELEMENT_FLOW_N_PLUS_ONE', 3),

    /*
    | Source scanning: where Element Flow looks for the template, CSS and
    | JavaScript of the element you clicked. Paths are relative to your
    | project, or absolute.
    |
    | Separate frontend project (for example a Nuxt app in another folder)?
    | Add it with ELEMENT_FLOW_EXTRA_PATHS, several paths separated by commas:
    |   ELEMENT_FLOW_EXTRA_PATHS="D:/SAMRAT/PROJECTS/travel-web"
    */
    'scan' => [
        'paths' => ['resources', 'public/js', 'public/css'],
        'extra_paths' => array_filter(explode(',', (string) env('ELEMENT_FLOW_EXTRA_PATHS', ''))),
        'ignore_dirs' => ['node_modules', 'vendor', 'build', 'dist', '.nuxt', '.output', '.git', 'storage', 'coverage'],
        'extensions' => ['php', 'html', 'vue', 'js', 'mjs', 'ts', 'jsx', 'tsx', 'css', 'scss', 'sass', 'less', 'svelte'],
        'max_file_kb' => 500,
    ],

    /*
    | Request fields whose values are hidden in traces. Fields whose name
    | merely looks secret (new_password, access_token, otp, ...) and secret
    | values in URL query strings are hidden too, listed here or not.
    */
    'hide_fields' => ['password', 'password_confirmation', 'current_password', 'token', '_token', 'secret', 'card', 'cvv', 'api_key'],

];
