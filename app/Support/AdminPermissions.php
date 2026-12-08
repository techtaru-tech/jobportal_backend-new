<?php

namespace App\Support;

/**
 * What an admin-panel operator may do, by section.
 *
 * Every section has a `view` permission and most have `manage` (change
 * things). `manage` implies `view`. A role is just a named list of these;
 * the preset roles below are always available, and a super admin can add
 * custom ones on the Team page (stored in `admin_roles`).
 */
final class AdminPermissions
{
    /** The role that can do everything, including managing the admin team. */
    public const SUPER_ADMIN = 'super_admin';

    /**
     * Section key => [label, what view covers, what manage covers (null = view only)].
     *
     * @var array<string, array{0: string, 1: string, 2: ?string}>
     */
    public const SECTIONS = [
        'dashboard' => ['Dashboard', 'Numbers and charts', null],
        'users' => ['Users (employers & job seekers)', 'See accounts and their details', 'Sign a user out of every device'],
        'jobs' => ['Posted jobs', 'See all job posts', 'Approve, reject, pause, close and change expiry'],
        'applications' => ['Job applications', 'See applications', 'Change an application\'s status'],
        'organisations' => ['Companies & documents', 'See companies and their documents', 'Verify companies, upload documents, send reminders'],
        'activity' => ['Activity & alerts', 'See the activity feed and alerts', null],
        'billing' => ['Plans, subscribers & payments', 'See plans, subscribers and payments', 'Change prices and plans, refund payments'],
        'catalog' => ['Dropdown options & search filters', 'See dropdown lists and filters', 'Add, edit and reorder them'],
        'content' => ['Help & legal pages', 'See pages and FAQs', 'Edit pages and FAQs'],
        'audit' => ['Audit log', 'See who changed what', null],
        'team' => ['Admin team & roles', 'See admins and roles', 'Add admins, set roles and passwords'],
    ];

    /**
     * The preset roles — kept to four on purpose. `*` = everything.
     *
     * @var array<string, array{name: string, description: string, permissions: list<string>}>
     */
    public const PRESETS = [
        self::SUPER_ADMIN => [
            'name' => 'Super admin',
            'description' => 'Full access, including adding admins and setting their roles.',
            'permissions' => ['*'],
        ],
        'manager' => [
            'name' => 'Operations manager',
            'description' => 'Runs the whole platform, but cannot manage the admin team.',
            'permissions' => [
                'dashboard.view', 'users.manage', 'jobs.manage', 'applications.manage',
                'organisations.manage', 'activity.view', 'billing.manage', 'catalog.manage',
                'content.manage', 'audit.view',
            ],
        ],
        'moderator' => [
            'name' => 'Moderator',
            'description' => 'Approves job posts and verifies companies.',
            'permissions' => [
                'dashboard.view', 'jobs.manage', 'organisations.manage', 'users.view',
                'applications.view', 'activity.view',
            ],
        ],
        'viewer' => [
            'name' => 'Viewer (read only)',
            'description' => 'Can see everything except the admin team, and change nothing.',
            'permissions' => [
                'dashboard.view', 'users.view', 'jobs.view', 'applications.view',
                'organisations.view', 'activity.view', 'billing.view', 'catalog.view',
                'content.view', 'audit.view',
            ],
        ],
    ];

    /** Older accounts were created with `admin` before roles existed. */
    public const LEGACY_ALIASES = ['admin' => self::SUPER_ADMIN];

    /** @return list<string> every valid permission string */
    public static function all(): array
    {
        $all = [];
        foreach (self::SECTIONS as $key => [, , $manage]) {
            $all[] = "{$key}.view";
            if ($manage !== null) {
                $all[] = "{$key}.manage";
            }
        }

        return $all;
    }

    /**
     * Cleans a submitted list: unknown strings dropped, `manage` adds its
     * `view`, sorted and de-duplicated.
     *
     * @param  list<string>  $permissions
     * @return list<string>
     */
    public static function normalise(array $permissions): array
    {
        $valid = self::all();
        $out = [];
        foreach ($permissions as $p) {
            if (! in_array($p, $valid, true)) {
                continue;
            }
            $out[] = $p;
            if (str_ends_with($p, '.manage')) {
                $out[] = str_replace('.manage', '.view', $p);
            }
        }
        $out = array_values(array_unique($out));
        sort($out);

        return $out;
    }

    /** @param  list<string>  $granted */
    public static function allows(array $granted, string $permission): bool
    {
        if (in_array('*', $granted, true) || in_array($permission, $granted, true)) {
            return true;
        }
        // manage implies view
        if (str_ends_with($permission, '.view')) {
            return in_array(str_replace('.view', '.manage', $permission), $granted, true);
        }

        return false;
    }

    /** @return array<string, mixed> the catalogue the Team page draws its checkboxes from */
    public static function catalogue(): array
    {
        $sections = [];
        foreach (self::SECTIONS as $key => [$label, $view, $manage]) {
            $sections[] = ['key' => $key, 'label' => $label, 'view' => $view, 'manage' => $manage];
        }

        return $sections;
    }
}
