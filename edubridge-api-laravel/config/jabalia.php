<?php

return [
    /*
    | Jabalia account model (docs/adr/0001-director-and-teacher-accounts-only.md).
    |
    | Only the school director (users.role = institution, an active owner/admin
    | member of the jabalia organization) and teachers (users.role = teacher,
    | active teacher members) may sign in. Enforced at login AND on every
    | authenticated request, so a previously issued token stops working too.
    |
    | restrict_login defaults to true. The legacy EduBridge test suite disables
    | it in phpunit.xml; dedicated Jabalia tests enable it explicitly.
    */
    'restrict_login' => filter_var(env('JABALIA_RESTRICT_LOGIN', true), FILTER_VALIDATE_BOOL),

    'organization_slug' => env('JABALIA_ORGANIZATION_SLUG', 'jabalia'),

    // Features answered with 404 by the jabalia.disabled middleware (ADR 0002).
    'disabled_features' => array_values(array_filter(array_map('trim', explode(',', (string) env('JABALIA_DISABLED_FEATURES', 'noor'))))),

    // Membership roles in organization_user that make an institution user the director.
    'director_membership_roles' => ['owner', 'admin', 'school_admin'],

    /*
    | Director-only student health notes (docs/JABALIA_HEALTH_NOTES.md).
    | Off by default: every endpoint answers 404 until the operator has verified
    | the separate 30-day health backup, its exclusion from ordinary database
    | backups, the restore lock and upload handling on the target host.
    */
    'health_notes' => [
        'enabled' => filter_var(env('JABALIA_HEALTH_NOTES_ENABLED', false), FILTER_VALIDATE_BOOL),
        'storage_directory' => 'jabalia-health-notes',
        'max_body_length' => 2000,
        'max_attachments_per_note' => 5,
        'max_attachment_kilobytes' => 5120,
    ],
];
