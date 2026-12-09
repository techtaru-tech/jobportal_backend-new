<?php

namespace App\Support;

/**
 * What an admin-panel operator may do.
 *
 * The panel is split into sections; each section has a `view` permission
 * (see it at all) and zero or more actions (`jobs.approve`, `billing.refund`).
 * Any action of a section implies its `view`.
 *
 * Roles are data: every role except Super admin lives in `admin_roles` and a
 * super admin creates, edits and deletes them on the Team page, ticking the
 * permissions below. Super admin alone is fixed in code — it always has
 * everything — so nobody can edit the panel into a state no one can fix.
 */
final class AdminPermissions
{
    /** The one fixed role: everything, including the admin team. */
    public const SUPER_ADMIN = 'super_admin';

    /** Older accounts were created with `admin` before roles existed. */
    public const LEGACY_ALIASES = ['admin' => self::SUPER_ADMIN];

    /**
     * section => [label, what view covers, [action => what it allows]].
     *
     * @var array<string, array{0: string, 1: string, 2: array<string, string>}>
     */
    public const SECTIONS = [
        'dashboard' => ['Dashboard', 'Numbers and charts', []],
        'users' => ['Users (employers & job seekers)', 'See accounts and their details', [
            'signout' => 'Sign a user out of every device',
        ]],
        'jobs' => ['Posted jobs', 'See all job posts', [
            'approve' => 'Approve or reject job posts',
            'edit' => 'Pause, resume, close jobs and change their expiry',
        ]],
        'applications' => ['Job applications', 'See applications', [
            'status' => "Change an application's status",
        ]],
        'organisations' => ['Companies & documents', 'See companies and their documents', [
            'verify' => 'Verify or un-verify companies and approve their waiting jobs',
            'documents' => 'Upload company documents and send document reminders',
        ]],
        'activity' => ['Activity & alerts', 'See the activity feed and alerts', []],
        'billing' => ['Plans, subscribers & payments', 'See plans, subscribers and payments', [
            'plans' => 'Add and change plans and prices',
            'refund' => 'Refund payments and test the payment gateway',
        ]],
        'catalog' => ['Dropdown options & search filters', 'See dropdown lists and filters', [
            'manage' => 'Add, edit, reorder and reset them',
        ]],
        'content' => ['Help & legal pages', 'See pages and FAQs', [
            'manage' => 'Edit pages and FAQs',
        ]],
        'audit' => ['Audit log', 'See who changed what', []],
        'team' => ['Admin team & roles', 'See admins and roles', [
            'manage' => 'Add admins, set passwords, create roles and give permissions',
        ]],
    ];

    /**
     * The roles a fresh install starts with (seeded into `admin_roles` by a
     * migration). After that they are ordinary rows a super admin can edit
     * or delete.
     *
     * @var array<string, array{name: string, description: string, permissions: list<string>}>
     */
    public const DEFAULT_ROLES = [
        'manager' => [
            'name' => 'Manager',
            'description' => 'Runs the whole platform, but cannot manage the admin team.',
            'permissions' => [
                'dashboard.view', 'users.signout', 'jobs.approve', 'jobs.edit', 'applications.status',
                'organisations.verify', 'organisations.documents', 'activity.view', 'billing.plans',
                'billing.refund', 'catalog.manage', 'content.manage', 'audit.view',
            ],
        ],
        'moderator' => [
            'name' => 'Moderator',
            'description' => 'Approves job posts and verifies companies.',
            'permissions' => [
                'dashboard.view', 'jobs.approve', 'jobs.edit', 'organisations.verify',
                'organisations.documents', 'users.view', 'applications.view', 'activity.view',
            ],
        ],
        'viewer' => [
            'name' => 'Viewer (read only)',
            'description' => 'Can see everything except the admin team, and change nothing.',
            'permissions' => [
                'dashboard.view', 'users.view', 'jobs.view', 'applications.view', 'organisations.view',
                'activity.view', 'billing.view', 'catalog.view', 'content.view', 'audit.view',
            ],
        ],
    ];

    /** @return list<string> every valid permission string */
    public static function all(): array
    {
        $all = [];
        foreach (self::SECTIONS as $section => [, , $actions]) {
            $all[] = "{$section}.view";
            foreach (array_keys($actions) as $action) {
                $all[] = "{$section}.{$action}";
            }
        }

        return $all;
    }

    /**
     * Cleans a list: unknown strings dropped, every action adds its section's
     * `view`, sorted and de-duplicated. A pre-actions `x.manage` on a section
     * that no longer has `manage` becomes all of that section's actions.
     *
     * @param  list<string>  $permissions
     * @return list<string>
     */
    public static function normalise(array $permissions): array
    {
        if (in_array('*', $permissions, true)) {
            return self::all();
        }

        $valid = self::all();
        $out = [];
        foreach ($permissions as $p) {
            [$section, $action] = array_pad(explode('.', (string) $p, 2), 2, '');
            if ($action === 'manage' && ! in_array($p, $valid, true) && isset(self::SECTIONS[$section])) {
                foreach (array_keys(self::SECTIONS[$section][2]) as $a) {
                    $out[] = "{$section}.{$a}";
                }
                $out[] = "{$section}.view";

                continue;
            }
            if (! in_array($p, $valid, true)) {
                continue;
            }
            $out[] = $p;
            $out[] = "{$section}.view";
        }
        $out = array_values(array_unique($out));
        sort($out);

        return $out;
    }

    /** @param  list<string>  $granted  already normalised, or ['*'] */
    public static function allows(array $granted, string $permission): bool
    {
        return in_array('*', $granted, true) || in_array($permission, $granted, true);
    }

    /** @return list<array<string, mixed>> what the Team page draws its checkboxes from */
    public static function catalogue(): array
    {
        $sections = [];
        foreach (self::SECTIONS as $key => [$label, $view, $actions]) {
            $sections[] = [
                'key' => $key,
                'label' => $label,
                'view' => $view,
                'actions' => array_map(
                    fn ($a, $text) => ['key' => "{$key}.{$a}", 'label' => $text],
                    array_keys($actions), array_values($actions),
                ),
            ];
        }

        return $sections;
    }
}
