import type { VolunteerNonEventRoleDTO, VolunteerPermitOptionDTO } from '@seee/contracts';

export const PERMIT_CATEGORIES: string[] = [
    'Scouts Hillwalking Permits (Summer)',
    'Scouts Biking Permits (Summer / Off-Road Cycling)',
    'Mountain Training / MTA Qualifications',
    'Minibus Licence, First Aid & Other',
];

export const CANONICAL_PERMIT_OPTIONS: VolunteerPermitOptionDTO[] = [
    // Scouts Hillwalking Permits (Summer)
    {
        slug: 'hillwalking_t1_summer_leadership',
        label: 'Terrain 1 — Leadership',
        category: 'Scouts Hillwalking Permits (Summer)',
    },
    {
        slug: 'hillwalking_t1_summer_supervisory',
        label: 'Terrain 1 — Supervisory',
        category: 'Scouts Hillwalking Permits (Summer)',
    },
    {
        slug: 'hillwalking_t2_summer_leadership',
        label: 'Terrain 2 — Leadership',
        category: 'Scouts Hillwalking Permits (Summer)',
    },
    {
        slug: 'hillwalking_t2_summer_supervisory',
        label: 'Terrain 2 — Supervisory',
        category: 'Scouts Hillwalking Permits (Summer)',
    },
    {
        slug: 'hillwalking_summer_restricted',
        label: 'Restricted / Other',
        category: 'Scouts Hillwalking Permits (Summer)',
        requiresNotes: true,
    },

    // Scouts Biking Permits (Summer / Off-Road Cycling)
    {
        slug: 'biking_e1_summer_leadership',
        label: 'Environment 1 — Leadership',
        category: 'Scouts Biking Permits (Summer / Off-Road Cycling)',
    },
    {
        slug: 'biking_e1_summer_supervisory',
        label: 'Environment 1 — Supervisory',
        category: 'Scouts Biking Permits (Summer / Off-Road Cycling)',
    },
    {
        slug: 'biking_e2_summer_leadership',
        label: 'Environment 2 — Leadership',
        category: 'Scouts Biking Permits (Summer / Off-Road Cycling)',
    },
    {
        slug: 'biking_e2_summer_supervisory',
        label: 'Environment 2 — Supervisory',
        category: 'Scouts Biking Permits (Summer / Off-Road Cycling)',
    },
    {
        slug: 'biking_summer_restricted',
        label: 'Restricted / Other',
        category: 'Scouts Biking Permits (Summer / Off-Road Cycling)',
        requiresNotes: true,
    },

    // Mountain Training / MTA Qualifications
    {
        slug: 'mta_lowland_leader',
        label: 'Lowland Leader (LL)',
        category: 'Mountain Training / MTA Qualifications',
    },
    {
        slug: 'mta_hill_moorland_leader',
        label: 'Hill and Moorland Leader (HML)',
        category: 'Mountain Training / MTA Qualifications',
    },
    {
        slug: 'mta_mountain_leader_summer',
        label: 'Mountain Leader (ML) Summer',
        category: 'Mountain Training / MTA Qualifications',
    },
    {
        slug: 'mta_mountain_leader_winter',
        label: 'Mountain Leader (ML) Winter',
        category: 'Mountain Training / MTA Qualifications',
    },
    {
        slug: 'mta_other',
        label: 'Other Qualification',
        category: 'Mountain Training / MTA Qualifications',
        requiresNotes: true,
    },

    // Minibus Licence, First Aid & Other
    {
        slug: 'minibus_licence',
        label: 'Minibus Licence / Driver Status',
        category: 'Minibus Licence, First Aid & Other',
    },
    {
        slug: 'first_aid',
        label: 'First Aid Qualification',
        category: 'Minibus Licence, First Aid & Other',
    },
    {
        slug: 'other',
        label: 'Other',
        category: 'Minibus Licence, First Aid & Other',
        requiresNotes: true,
    },
];

export function hasOtherPermitSelected(selectedSlugs: string[]): boolean {
    return CANONICAL_PERMIT_OPTIONS.some(
        (opt) => Boolean(opt.requiresNotes) && selectedSlugs.includes(opt.slug)
    );
}

export const DEFAULT_NON_EVENT_ROLES: VolunteerNonEventRoleDTO[] = [
    {
        slug: 'kit_logistics',
        label: 'Kit & Logistics Support',
        description: 'Help prepare, check, and maintain group expedition kit and equipment.',
        infoUrl: 'https://www.sesscouts.org.uk/expeditions',
        enabled: true,
    },
    {
        slug: 'transport_driver',
        label: 'Transport / Minibus Driver',
        description: 'Support weekend drop-offs, pick-ups, or equipment transport between venues.',
        infoUrl: 'https://www.sesscouts.org.uk/expeditions',
        enabled: true,
    },
    {
        slug: 'admin_coordinator',
        label: 'Admin & Parent Communications',
        description: 'Assist with pre-event paperwork, route card admin, and participant communications.',
        infoUrl: 'https://www.sesscouts.org.uk/expeditions',
        enabled: true,
    },
];
