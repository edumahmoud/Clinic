<?php

declare(strict_types=1);

namespace App\Support;

use App\Membership\Workspace;
use Illuminate\Support\Facades\DB;

/**
 * What the shell shows: the clinic and branch names, and the sections this person may
 * open in this clinic.
 *
 * This is presentation only. It reads the same rows the screens already read and decides
 * nothing: a section is offered where the caller holds the grant its route checks again
 * on the way in.
 */
final class ShellContext
{
    /**
     * @return array{clinic: ?string, branch: ?string}
     */
    public static function names(?string $providerId, ?string $branchId): array
    {
        $clinic = $providerId === null
            ? null
            : DB::table('providers')->where('id', $providerId)->value('display_name');

        $branch = $branchId === null
            ? null
            : DB::table('branches')->where('id', $branchId)->value('name');

        return [
            'clinic' => $clinic === null ? null : (string) $clinic,
            'branch' => $branch === null ? null : (string) $branch,
        ];
    }

    /** The person's role in this clinic, for the header. Null when they hold none. */
    public static function roleLabel(string $userId, ?string $providerId): ?string
    {
        if ($providerId === null) {
            return null;
        }

        foreach (app(Workspace::class)->forUser($userId) as $entry) {
            if ((string) $entry['provider_id'] !== $providerId) {
                continue;
            }

            $role = $entry['roles'][0] ?? null;

            return $role === null ? null : __('app.roles.'.$role);
        }

        return null;
    }

    /** A timezone as the screen shows it: the city's name, never the technical identifier. */
    public static function timezoneLabel(string $timezone): string
    {
        $cities = [
            'Africa/Cairo' => 'القاهرة',
            'Africa/Alexandria' => 'الإسكندرية',
            'Asia/Riyadh' => 'الرياض',
            'Asia/Dubai' => 'دبي',
            'Asia/Amman' => 'عمّان',
            'Asia/Kuwait' => 'الكويت',
            'Africa/Casablanca' => 'الدار البيضاء',
        ];

        $city = $cities[$timezone] ?? null;

        if ($city !== null) {
            return $city;
        }

        // An identifier nobody mapped still reads as a place, not as a path.
        $tail = str_contains($timezone, '/') ? substr($timezone, (int) strrpos($timezone, '/') + 1) : $timezone;

        return str_replace('_', ' ', $tail);
    }

    /** The clinic a screen belongs to when the URL names none: the person's first one. */
    public static function defaultProvider(string $userId): ?string
    {
        $entries = app(Workspace::class)->forUser($userId);

        return $entries === [] ? null : (string) $entries[0]['provider_id'];
    }

    /**
     * The sections to show, grouped, with the one whose route is open marked.
     *
     * The conditions are the ones the destinations already enforce: the desk needs
     * `operations` on the branch, the doctor's list needs the doctor role, setup needs
     * `provider_supervisor`, and finance needs `reports`, `finance` or the supervisor role.
     *
     * @return array<string, array<int, array{label: string, route: string, active: bool, icon: string}>>
     */
    public static function nav(string $userId, ?string $providerId, ?string $branchId): array
    {
        $entry = self::entryFor($userId, $providerId);

        $daily = [[
            'label' => __('app.nav.workspace'),
            'icon' => 'workspace',
            'route' => route('app.home'),
            'active' => request()->routeIs('app.home'),
        ]];

        $admin = [];

        if ($entry === null) {
            return ['daily' => $daily, 'admin' => []];
        }

        $provider = (string) $entry['provider_id'];
        $branch = $branchId ?? ($entry['branch_id'] ?? null);
        $roles = $entry['roles'];
        $capabilities = $entry['capabilities'];
        $supervisor = in_array('provider_supervisor', $roles, true);

        if (in_array('operations', $capabilities, true) || $supervisor) {
            $daily[] = [
                'label' => __('app.nav.desk'),
                'icon' => 'desk',
                'route' => route('desk', ['provider' => $provider, 'branch' => $branch]),
                'active' => request()->routeIs('desk'),
            ];
        }

        if (in_array('doctor', $roles, true)) {
            $daily[] = [
                'label' => __('app.nav.doctor'),
                'icon' => 'doctor',
                'route' => route('doctor.panel', ['provider' => $provider]),
                'active' => request()->routeIs('doctor.*'),
            ];
        }

        if ($supervisor) {
            // The settings open as one section that carries its own five pages: the sidebar
            // lists them under it and every page is the same setup screen on one section.
            $onSettings = request()->routeIs('settings');
            $section = $onSettings ? (string) (request()->route('section') ?? 'clinic') : '';

            $admin[] = [
                'label' => __('app.nav.settings'),
                'icon' => 'settings',
                'route' => route('settings'),
                'active' => $onSettings,
                'children' => [
                    [
                        'label' => __('app.nav.settings_clinic'),
                        'icon' => 'clinic',
                        'route' => route('settings', ['section' => 'clinic']),
                        'active' => $section === 'clinic',
                    ],
                    [
                        'label' => __('app.nav.settings_branches'),
                        'icon' => 'branches',
                        'route' => route('settings', ['section' => 'branches']),
                        'active' => $section === 'branches',
                    ],
                    [
                        'label' => __('app.nav.settings_specialties'),
                        'icon' => 'specialties',
                        'route' => route('settings', ['section' => 'specialties']),
                        'active' => $section === 'specialties',
                    ],
                    [
                        'label' => __('app.nav.settings_services'),
                        'icon' => 'services',
                        'route' => route('settings', ['section' => 'services']),
                        'active' => $section === 'services',
                    ],
                    [
                        'label' => __('app.nav.settings_notifications'),
                        'icon' => 'notifications',
                        'route' => route('settings', ['section' => 'notifications']),
                        'active' => $section === 'notifications',
                    ],
                ],
            ];
            $admin[] = [
                'label' => __('app.nav.team'),
                'icon' => 'team',
                'route' => route('admin', ['provider' => $provider, 'view' => 'team']).'#team',
                'active' => request()->routeIs('admin') && request()->query('view') === 'team',
            ];
        }

        if ($supervisor || in_array('reports', $capabilities, true) || in_array('finance', $capabilities, true)) {
            $admin[] = [
                'label' => __('app.nav.finance'),
                'icon' => 'finance',
                'route' => route('finance', ['provider' => $provider, 'branch' => $branch]),
                'active' => request()->routeIs('finance'),
            ];
        }

        return ['daily' => $daily, 'admin' => $admin];
    }

    /**
     * The three sections a patient's own shell carries.
     *
     * @return array<string, array<int, array{label: string, route: string, active: bool, icon: string}>>
     */
    public static function patientNav(): array
    {
        return ['daily' => [
            [
                'label' => __('app.patient.nav_appointments'),
                'icon' => 'calendar',
                'route' => route('patient.app'),
                'active' => request()->routeIs('patient.app'),
            ],
            [
                'label' => __('app.patient.nav_book'),
                'icon' => 'plus',
                'route' => route('patient.app'),
                'active' => request()->routeIs('patient.app'),
            ],
            [
                'label' => __('app.patient.nav_profile'),
                'icon' => 'profile',
                'route' => route('patient.app'),
                'active' => false,
            ],
        ], 'admin' => []];
    }

    /**
     * The membership row a screen works from: the named clinic's, or the first one.
     *
     * @return array<string, mixed>|null
     */
    public static function entryFor(string $userId, ?string $providerId): ?array
    {
        $entries = app(Workspace::class)->forUser($userId);

        if ($entries === []) {
            return null;
        }

        if ($providerId === null) {
            return $entries[0];
        }

        foreach ($entries as $entry) {
            if ((string) $entry['provider_id'] === $providerId) {
                return $entry;
            }
        }

        return $entries[0];
    }
}
