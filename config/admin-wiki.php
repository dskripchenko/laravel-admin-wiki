<?php

declare(strict_types=1);

return [
    /*
    |--------------------------------------------------------------------------
    | Migrations
    |--------------------------------------------------------------------------
    | The pack loads its migrations itself. Turn this off when the host
    | publishes them (`vendor:publish --tag=admin-wiki-migrations`) or runs
    | them per tenant through its own migrator.
    */
    'run_migrations' => true,

    /*
    |--------------------------------------------------------------------------
    | Access control
    |--------------------------------------------------------------------------
    | The class implementing Contracts\WikiAccess. The default lets every
    | user see and edit every space; the host binds its own rules here or
    | in a service provider.
    */
    'access' => Dskripchenko\LaravelAdminWiki\Access\PermissiveAccess::class,

    /*
    |--------------------------------------------------------------------------
    | Users
    |--------------------------------------------------------------------------
    | The model whose names are shown as authors. null falls back to the
    | panel's user model (admin.auth.model). The attributes are tried in
    | order.
    */
    'users' => [
        'model' => null,
        'name_attributes' => ['name', 'email'],
    ],

    /*
    |--------------------------------------------------------------------------
    | Content
    |--------------------------------------------------------------------------
    | max_body — the largest page body in bytes.
    | include_depth — how deep {{include:…}} macros may nest.
    | diff_context — unchanged lines shown around a change in a diff.
    | diff_max_edits — beyond this many edits a diff block is shown as
    |   a whole replacement instead of being refined further.
    */
    'content' => [
        'max_body' => 1024 * 1024,
        'include_depth' => 3,
        'diff_context' => 3,
        'diff_max_edits' => 2000,
    ],

    /*
    |--------------------------------------------------------------------------
    | Review
    |--------------------------------------------------------------------------
    | auto_publish — publish a version as soon as its reviewers approve it.
    |   Turn it off to publish from your own process (a process engine, a
    |   schedule) with PageReviews::publishApproved() on ReviewCompleted.
    */
    'review' => [
        'auto_publish' => true,
    ],

    /*
    |--------------------------------------------------------------------------
    | Panel
    |--------------------------------------------------------------------------
    | recent_limit — entries in "recently viewed"; versions_limit — the
    | versions listed on a page screen.
    */
    'panel' => [
        'recent_limit' => 20,
        'versions_limit' => 50,
    ],

    /*
    |--------------------------------------------------------------------------
    | Search
    |--------------------------------------------------------------------------
    | The group "Wiki" in the ⌘K palette of the panel. false keeps it out, for
    | a host that searches its pages another way.
    */
    'search' => true,

    /*
    |--------------------------------------------------------------------------
    | Shortcut in the menu of the mascot
    |--------------------------------------------------------------------------
    | With dskripchenko/laravel-admin-mascot installed, the pack adds "Wiki" to
    | the menu that opens when a person clicks the mascot. false keeps it out.
    | Without the mascot this does nothing.
    */
    'mascot_menu' => true,
];
