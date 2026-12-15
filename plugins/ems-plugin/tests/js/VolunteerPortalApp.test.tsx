import React from 'react';
import { describe, it, expect, vi, beforeEach, afterEach } from 'vitest';
import { render, screen, fireEvent, waitFor, within } from '@testing-library/react';
import type {
    VolunteerPortalEventDTO,
    VolunteerPortalStateDTO,
    VolunteerSignupPayloadDTO,
} from '@seee/contracts';
import { VolunteerPortalApp } from '../../resources/js/volunteer-portal/VolunteerPortalApp';
import {
    formatExpeditionDateRange,
    formatExpeditionDateTimeRange,
    getExpeditionPartialSlots,
} from '../../resources/js/volunteer-portal/dateUtils';
import { CANONICAL_PERMIT_OPTIONS } from '../../resources/js/volunteer-portal/constants';

const SAMPLE_EVENTS: VolunteerPortalEventDTO[] = [
    {
        id: 101,
        title: 'Bronze Training Weekend',
        code: 'TRN-01',
        stage: 'training',
        awardLevel: 'bronze',
        transportMode: 'Foot',
        startDate: '2026-05-02',
        endDate: '2026-05-03',
        startTime: '09:00',
        endTime: '16:30',
        location: 'Pentland Hills',
        details: 'Navigation and campcraft training.',
    },
    {
        id: 102,
        title: 'Silver Practice Expedition',
        code: 'PRC-02',
        stage: 'practice',
        awardLevel: 'silver',
        transportMode: 'Cycle',
        startDate: '2026-06-13',
        endDate: '2026-06-15',
        startTime: '08:30',
        endTime: '17:00',
        location: 'Lammermuirs',
        details: 'Cycle practice expedition.',
    },
    {
        id: 103,
        title: 'Gold Qualifier Expedition',
        code: 'QLF-03',
        stage: 'qualifier',
        awardLevel: 'gold',
        transportMode: 'Foot',
        startDate: '2026-07-10',
        endDate: '2026-07-13',
        startTime: '08:00',
        endTime: '18:00',
        location: 'Cairngorms',
        details: 'Four-day Gold qualifying expedition.',
    },
];

function createNewPortalState(events = SAMPLE_EVENTS): VolunteerPortalStateDTO {
    return {
        mode: 'new',
        profile: null,
        availability: [],
        events,
        nonEventRoles: [
            {
                slug: 'kit_logistics',
                label: 'Kit & Logistics Support',
                description: 'Help prepare group kit.',
                infoUrl: 'https://example.org/roles/kit',
                enabled: true,
            },
            {
                slug: 'transport_driver',
                label: 'Minibus Driver',
                description: 'Drive expedition minibuses.',
                infoUrl: 'https://example.org/roles/driver',
                enabled: true,
            },
        ],
        accountExists: false,
        emailMismatch: false,
    };
}

async function skipLoggedOutGate() {
    const skipBtn = await screen.findByRole('button', {
        name: /Continue without signing in/i,
    });
    fireEvent.click(skipBtn);
}

describe('VolunteerPortalApp', () => {
    const fetchMock = vi.fn();

    beforeEach(() => {
        fetchMock.mockReset();
        vi.stubGlobal('fetch', fetchMock);
    });

    afterEach(() => {
        vi.unstubAllGlobals();
    });

    it('renders streamlined top flow with sequential numbering, collapsed non-event roles, skip link jump, and external role links', async () => {
        fetchMock.mockResolvedValueOnce({
            ok: true,
            json: async () => createNewPortalState(),
        });

        render(<VolunteerPortalApp configOverride={{ pluginUrl: 'https://example.org/wp-content/plugins/ems-plugin/' }} />);

        await skipLoggedOutGate();

        await waitFor(() => {
            expect(screen.getByText('Bronze Training Weekend')).toBeInTheDocument();
        });

        // Old 3-card pathway selector is removed
        expect(screen.queryByText(/How would you like to volunteer/i)).not.toBeInTheDocument();

        // Sequential section numbering in reading order (Expeditions first, Training second, Non-Expedition Roles third, Details fourth)
        const headings = screen.getAllByRole('heading', { level: 2 }).map((h) => h.textContent?.trim());
        expect(headings[0]).toMatch(/^1\. Expeditions/);
        expect(headings[1]).toMatch(/^2\. Training/);
        expect(headings[2]).toMatch(/^3\. Non-Expedition & Support Roles/);
        expect(headings[3]).toMatch(/^4\. Your Details, Scouts Role & Permits/);

        // Award-coloured left date panel with compact bold dates, award logo, title-cased award levels, and explicit date+times in details
        const bronzeRow = screen.getByText('Bronze Training Weekend').closest('article')!;
        const bronzePanel = bronzeRow.querySelector('.ems-vp-event-date-panel')!;
        expect(bronzePanel).toHaveClass('ems-vp-award--bronze');
        expect(within(bronzePanel as HTMLElement).getByText('2–3 May 2026').tagName).toBe('STRONG');
        expect(within(bronzePanel as HTMLElement).getByAltText('Bronze Award Logo')).toHaveAttribute(
            'src',
            'https://example.org/wp-content/plugins/ems-plugin/assets/images/dofe_logo_bronze.png'
        );
        expect(
            within(bronzeRow).getByText('Saturday, 2 May 2026, 09:00 to Sunday, 3 May 2026, 16:30')
        ).toBeInTheDocument();
        expect(screen.getByText('13–15 Jun 2026')).toBeInTheDocument();
        expect(screen.queryByText('silver')).not.toBeInTheDocument();
        expect(screen.queryByText('gold')).not.toBeInTheDocument();

        // Deduplicated permit labels under clear group headings
        expect(screen.getByText('Terrain 1 — Leadership')).toBeInTheDocument();
        expect(screen.getByText('Environment 1 — Leadership')).toBeInTheDocument();
        expect(screen.getByText('Lowland Leader (LL)')).toBeInTheDocument();
        expect(screen.queryByText(/Hillwalking — Terrain 1/)).not.toBeInTheDocument();
        expect(screen.queryByText(/Biking \(Summer\) — Environment 1/)).not.toBeInTheDocument();

        // Non-event roles section is collapsed by default
        const toggleBtn = screen.getByRole('button', { name: /Show support roles/i });
        expect(toggleBtn).toHaveAttribute('aria-expanded', 'false');
        expect(screen.queryByText('Kit & Logistics Support')).not.toBeInTheDocument();

        // Clicking the top skip link expands non-expedition roles and reveals external role links
        fireEvent.click(
            screen.getByRole('button', {
                name: /Not looking for expedition weekends\? Go to non-expedition roles/i,
            })
        );
        expect(screen.getByText('Kit & Logistics Support')).toBeInTheDocument();

        const roleLinks = screen.getAllByRole('link', { name: /Read role description/i });
        expect(roleLinks.length).toBeGreaterThanOrEqual(2);
        roleLinks.forEach((link) => {
            expect(link).toHaveAttribute('target', '_blank');
            expect(link).toHaveAttribute('rel', 'noopener noreferrer');
        });
    });

    it('submits non_event pathway when only non-event support roles are selected', async () => {
        fetchMock
            .mockResolvedValueOnce({
                ok: true,
                json: async () => createNewPortalState(),
            })
            .mockResolvedValueOnce({
                ok: true,
                json: async () => ({
                    success: true,
                    volunteerId: 42,
                    isUpdate: false,
                    accountExists: false,
                }),
            });

        render(<VolunteerPortalApp />);

        await skipLoggedOutGate();

        await waitFor(() => {
            expect(screen.getByText('Bronze Training Weekend')).toBeInTheDocument();
        });

        fireEvent.click(
            screen.getByRole('button', {
                name: /Not looking for expedition weekends\? Go to non-expedition roles/i,
            })
        );
        fireEvent.click(screen.getByLabelText('Kit & Logistics Support'));
        fireEvent.change(screen.getByLabelText(/First Name/i), { target: { value: 'Alex' } });
        fireEvent.change(screen.getByLabelText(/Last Name/i), { target: { value: 'Mercer' } });
        fireEvent.change(screen.getByLabelText(/Email Address/i), {
            target: { value: 'alex@example.org' },
        });
        fireEvent.click(screen.getByRole('radio', { name: 'No' }));
        fireEvent.click(screen.getByRole('radio', { name: 'In progress' }));

        fireEvent.click(screen.getByRole('button', { name: /Submit Volunteer Availability/i }));

        await waitFor(() => {
            expect(screen.getByText(/Thank You for Volunteering/i)).toBeInTheDocument();
        });

        const submitCall = fetchMock.mock.calls[1];
        const payload = JSON.parse(submitCall[1].body as string) as VolunteerSignupPayloadDTO;
        expect(payload.pathway).toBe('non_event');
        expect(payload.nonEventRoles).toEqual(['kit_logistics']);
        expect(payload.availability).toEqual([]);
        expect(payload.holdsScoutsPvg).toBe('in_progress');
    });

    it('enforces conditional compliance, hides PVG when Adult Role = Yes with no info banner, and excludes winter/climbing permits', async () => {
        fetchMock.mockResolvedValueOnce({
            ok: true,
            json: async () => createNewPortalState(),
        });

        // Verify canonical permits exclude winter hillwalking/biking and climbing permits
        const labels = CANONICAL_PERMIT_OPTIONS.map((p) => p.label.toLowerCase());
        const slugs = CANONICAL_PERMIT_OPTIONS.map((p) => p.slug.toLowerCase());
        expect(slugs.some((s) => s.includes('climbing'))).toBe(false);
        expect(labels.some((l) => l.includes('climbing'))).toBe(false);
        expect(slugs.some((s) => s.includes('hillwalking') && s.includes('winter'))).toBe(false);
        expect(slugs.some((s) => s.includes('biking') && s.includes('winter'))).toBe(false);

        render(<VolunteerPortalApp />);

        await skipLoggedOutGate();

        await waitFor(() => {
            expect(screen.getByText(/Do you currently hold an adult role in Scouts/i)).toBeInTheDocument();
        });

        // Adult Role = No -> shows PVG
        const adultRoleGroup = screen
            .getByText(/Do you currently hold an adult role in Scouts/i)
            .closest('fieldset')!;
        fireEvent.click(within(adultRoleGroup).getByLabelText('No'));
        expect(screen.getByText(/Do you hold a Scouts PVG/i)).toBeInTheDocument();

        // Adult Role = Yes -> hides PVG completely, requires membership number, and shows no PVG info banner
        fireEvent.click(within(adultRoleGroup).getByLabelText('Yes'));
        expect(screen.queryByText(/Do you hold a Scouts PVG/i)).not.toBeInTheDocument();
        expect(screen.queryByText(/adult roles require/i)).not.toBeInTheDocument();
        expect(screen.getByLabelText(/Scouts Membership Number/i)).toBeRequired();

        // Free-text notes input is always visible and generic Other checkboxes are removed
        expect(
            screen.getByLabelText(/Additional Permit \/ Qualification Notes \(Optional\)/i)
        ).toBeInTheDocument();
        expect(screen.queryByLabelText(/^Other Qualification$/i)).not.toBeInTheDocument();
        expect(screen.queryByLabelText(/^Other$/i)).not.toBeInTheDocument();
        const restrictedBoxes = screen.getAllByLabelText('Restricted Permit');
        expect(restrictedBoxes).toHaveLength(2);

        // Attempt submit without membership number -> validation error
        fireEvent.change(screen.getByLabelText(/First Name/i), { target: { value: 'Sam' } });
        fireEvent.change(screen.getByLabelText(/Last Name/i), { target: { value: 'Reid' } });
        fireEvent.change(screen.getByLabelText(/Email Address/i), {
            target: { value: 'sam@example.org' },
        });
        fireEvent.click(screen.getByRole('button', { name: /Submit Volunteer Availability/i }));

        expect(
            screen.getByText(/Scouts Membership Number is required when you hold an adult role/i)
        ).toBeInTheDocument();
    });

    it('filters Doodle matrix, marks only remaining visible as No, toggles Full/Partial with day checkboxes + notes, and clears partial details on No', async () => {
        fetchMock
            .mockResolvedValueOnce({
                ok: true,
                json: async () => createNewPortalState(),
            })
            .mockResolvedValueOnce({
                ok: true,
                json: async () => ({
                    success: true,
                    volunteerId: 99,
                    isUpdate: false,
                    accountExists: true,
                }),
            });

        render(<VolunteerPortalApp />);

        await skipLoggedOutGate();

        await waitFor(() => {
            expect(screen.getByText('Bronze Training Weekend')).toBeInTheDocument();
        });

        // Mark Bronze Training Weekend as Yes -> Some of it with interleaved day/overnight checkboxes + notes
        const bronzeRow = screen.getByText('Bronze Training Weekend').closest('article')!;
        const bronzeMain = bronzeRow.querySelector('.ems-vp-event-main')!;
        const bronzeChildren = Array.from(bronzeMain.children);
        const infoIdx = bronzeChildren.findIndex((el) => el.classList.contains('ems-vp-event-info'));
        const controlsIdx = bronzeChildren.findIndex((el) => el.classList.contains('ems-vp-event-controls'));
        expect(infoIdx).toBeGreaterThanOrEqual(0);
        expect(controlsIdx).toBeGreaterThan(infoIdx);

        fireEvent.click(within(bronzeRow).getByRole('button', { name: 'Yes' }));
        expect(within(bronzeRow).getByRole('button', { name: 'Entire event' })).toBeInTheDocument();
        fireEvent.click(within(bronzeRow).getByRole('button', { name: 'Some of it' }));
        // Partial panel sits full-width inside .ems-vp-event-main (not inside .ems-vp-event-controls)
        const bronzePartialPanel = bronzeRow.querySelector('.ems-vp-partial-panel')!;
        expect(bronzePartialPanel.parentElement).toHaveClass('ems-vp-event-main');
        // Separate Overnight availability radio row is removed
        expect(within(bronzeRow).queryByText(/Overnight availability/i)).not.toBeInTheDocument();
        expect(within(bronzeRow).queryByLabelText('Yes, can stay overnight')).not.toBeInTheDocument();
        expect(within(bronzeRow).queryByLabelText('No, daytime only')).not.toBeInTheDocument();

        // Interleaved chronological checkboxes: Sat 2 May, Sat 2 May Overnight, Sun 3 May
        // Overnight chips carry distinct .is-overnight class while day chips do not
        const bronzeChips = Array.from(bronzePartialPanel.querySelectorAll('.ems-vp-day-chip'));
        expect(bronzeChips.map((el) => el.querySelector('span')?.textContent)).toEqual([
            'Sat 2 May',
            'Sat 2 May Overnight',
            'Sun 3 May',
        ]);
        expect(bronzeChips[0]).not.toHaveClass('is-overnight');
        expect(bronzeChips[1]).toHaveClass('is-overnight');
        expect(bronzeChips[2]).not.toHaveClass('is-overnight');

        fireEvent.click(within(bronzeRow).getByLabelText('Sat 2 May'));
        fireEvent.click(within(bronzeRow).getByLabelText('Sat 2 May Overnight'));
        expect(bronzeChips[0]).toHaveClass('is-checked');
        expect(bronzeChips[1]).toHaveClass('is-checked');
        fireEvent.change(within(bronzeRow).getByLabelText(/Additional notes/i), {
            target: { value: 'Saturday night only' },
        });

        // Mark Silver Practice Expedition as If Needed -> Some of it with day + overnight + notes, switch to Entire event (clears), then No
        const silverRow = screen.getByText('Silver Practice Expedition').closest('article')!;
        fireEvent.click(within(silverRow).getByRole('button', { name: 'If Needed' }));
        fireEvent.click(within(silverRow).getByRole('button', { name: 'Some of it' }));
        fireEvent.click(within(silverRow).getByLabelText('Sun 14 Jun'));
        fireEvent.click(within(silverRow).getByLabelText('Sun 14 Jun Overnight'));
        fireEvent.change(within(silverRow).getByLabelText(/Additional notes/i), {
            target: { value: 'Sunday morning only' },
        });
        // Switching back to Entire event clears partial inputs
        fireEvent.click(within(silverRow).getByRole('button', { name: 'Entire event' }));
        expect(within(silverRow).queryByLabelText(/Additional notes/i)).not.toBeInTheDocument();
        fireEvent.click(within(silverRow).getByRole('button', { name: 'Some of it' }));
        expect(within(silverRow).getByLabelText('Sun 14 Jun')).not.toBeChecked();
        expect(within(silverRow).getByLabelText('Sun 14 Jun Overnight')).not.toBeChecked();
        expect(within(silverRow).getByLabelText(/Additional notes/i)).toHaveValue('');

        // Re-select and then switch to No (clears all)
        fireEvent.click(within(silverRow).getByLabelText('Sun 14 Jun'));
        fireEvent.click(within(silverRow).getByRole('button', { name: 'No' }));
        expect(within(silverRow).queryByLabelText(/Additional notes/i)).not.toBeInTheDocument();
        expect(within(silverRow).queryByLabelText('Sun 14 Jun')).not.toBeInTheDocument();
        expect(within(silverRow).queryByLabelText('Sun 14 Jun Overnight')).not.toBeInTheDocument();

        // Filter to Qualifier only -> only Gold Qualifier Expedition is visible
        fireEvent.change(screen.getByLabelText('Stage'), { target: { value: 'qualifier' } });
        expect(screen.queryByText('Bronze Training Weekend')).not.toBeInTheDocument();
        expect(screen.getByText('Gold Qualifier Expedition')).toBeInTheDocument();

        // Bulk mark remaining visible as No -> marks Gold Qualifier as No, does not touch Bronze (already Yes)
        fireEvent.click(screen.getByRole('button', { name: /Mark remaining visible as No/i }));
        const goldRow = screen.getByText('Gold Qualifier Expedition').closest('article')!;
        expect(within(goldRow).getByRole('button', { name: 'No' })).toHaveAttribute(
            'aria-pressed',
            'true'
        );

        // Reset filter to All Stages and verify Bronze is still Yes with its selected day & partial note
        fireEvent.change(screen.getByLabelText('Stage'), { target: { value: 'all' } });
        const bronzeRowAfter = screen.getByText('Bronze Training Weekend').closest('article')!;
        expect(within(bronzeRowAfter).getByRole('button', { name: 'Yes' })).toHaveAttribute(
            'aria-pressed',
            'true'
        );
        expect(within(bronzeRowAfter).getByLabelText('Sat 2 May')).toBeChecked();
        expect(within(bronzeRowAfter).getByLabelText('Sat 2 May Overnight')).toBeChecked();
        expect(within(bronzeRowAfter).getByLabelText(/Additional notes/i)).toHaveValue(
            'Saturday night only'
        );

        // Fill compliance & submit to verify payload
        fireEvent.change(screen.getByLabelText(/First Name/i), { target: { value: 'Jamie' } });
        fireEvent.change(screen.getByLabelText(/Last Name/i), { target: { value: 'Scott' } });
        fireEvent.change(screen.getByLabelText(/Email Address/i), {
            target: { value: 'jamie@example.org' },
        });
        const adultRoleGroup = screen
            .getByText(/Do you currently hold an adult role in Scouts/i)
            .closest('fieldset')!;
        fireEvent.click(within(adultRoleGroup).getByLabelText('Yes'));
        fireEvent.change(screen.getByLabelText(/Scouts Membership Number/i), {
            target: { value: '987654' },
        });

        fireEvent.click(screen.getByRole('button', { name: /Submit Volunteer Availability/i }));

        await waitFor(() => {
            expect(screen.getByText(/Thank You for Volunteering/i)).toBeInTheDocument();
        });

        const submitCall = fetchMock.mock.calls[1];
        const payload = JSON.parse(submitCall[1].body as string) as VolunteerSignupPayloadDTO;
        const silverEntry = payload.availability.find((a) => a.expeditionPostId === 102);
        expect(silverEntry).toEqual({
            expeditionPostId: 102,
            status: 'no',
            attendanceScope: 'full',
            partialDays: [],
            partialNights: [],
            partialOvernight: '',
            partialNotes: '',
            partialDetails: null,
        });
        const bronzeEntry = payload.availability.find((a) => a.expeditionPostId === 101);
        expect(bronzeEntry).toEqual({
            expeditionPostId: 101,
            status: 'yes',
            attendanceScope: 'partial',
            partialDays: ['2026-05-02'],
            partialNights: ['2026-05-02'],
            partialOvernight: '',
            partialNotes: 'Saturday night only',
            partialDetails: {
                days: ['2026-05-02'],
                nights: ['2026-05-02'],
                canStayOvernight: '',
            },
        });
    });

    it('renders returning view with valid magic link, event details, mismatched email warning, and account creation prompt', async () => {
        const returningState: VolunteerPortalStateDTO = {
            mode: 'returning',
            profile: {
                id: 7,
                firstName: 'Morgan',
                lastName: 'Blair',
                email: 'morgan@example.org',
                pathway: 'both',
                holdsAdultRole: true,
                scoutsMembershipNumber: '555111',
                holdsScoutsPvg: null,
                permitsQualifications: ['first_aid'],
                nonEventRoles: ['kit_logistics'],
                updatedAt: '2026-12-01 10:00:00',
            },
            availability: [
                {
                    expeditionPostId: 101,
                    status: 'yes',
                    attendanceScope: 'partial',
                    partialNotes: 'Arriving Saturday morning',
                },
                {
                    expeditionPostId: 102,
                    status: 'no',
                    attendanceScope: 'full',
                },
            ],
            events: SAMPLE_EVENTS,
            nonEventRoles: createNewPortalState().nonEventRoles,
            accountExists: false,
            emailMismatch: true,
            magicTokenValid: true,
        };

        fetchMock.mockResolvedValueOnce({
            ok: true,
            json: async () => returningState,
        });

        render(
            <VolunteerPortalApp
                configOverride={{
                    magicToken: 'valid-token-123',
                    currentUser: {
                        id: 5,
                        email: 'other-user@example.org',
                        firstName: 'Other',
                        lastName: 'User',
                        displayName: 'Other User',
                    },
                    registerUrl: 'https://example.org/register',
                    loginUrl: 'https://example.org/login',
                }}
            />
        );

        await waitFor(() => {
            expect(screen.getByRole('heading', { name: /^Welcome back$/i })).toBeInTheDocument();
        });

        // No redundant name or email in the greeting header
        expect(screen.queryByText(/Welcome back, Morgan Blair/i)).not.toBeInTheDocument();
        expect(screen.queryByText(/Email:\s*morgan@example\.org/i)).not.toBeInTheDocument();

        // Lightweight season summary sub-line
        expect(
            screen.getByText(
                /You're signed up for 1 expedition · 2 other upcoming expeditions and 2 behind-the-scenes support roles are also available/i
            )
        ).toBeInTheDocument();

        // Mismatched email warning
        expect(screen.getByText(/Separate Account Notice/i)).toBeInTheDocument();

        // Event details shown for Yes event, not for No event while collapsed
        expect(screen.getByText('Bronze Training Weekend')).toBeInTheDocument();
        expect(screen.getByText('Navigation and campcraft training.')).toBeInTheDocument();
        expect(screen.getByText(/Arriving Saturday morning/i)).toBeInTheDocument();
        expect(screen.queryByText('Silver Practice Expedition')).not.toBeInTheDocument();

        // Expanding Other Upcoming Expeditions (2) reveals the muted remaining events
        const otherToggle = screen.getByRole('button', {
            name: /Other Upcoming Expeditions \(2\)/i,
        });
        expect(otherToggle).toHaveAttribute('aria-expanded', 'false');
        fireEvent.click(otherToggle);
        expect(otherToggle).toHaveAttribute('aria-expanded', 'true');
        const otherTitle = screen.getByText('Silver Practice Expedition');
        expect(otherTitle).toBeInTheDocument();
        expect(otherTitle.closest('.ems-vp-other-event-card')).toBeInTheDocument();

        // Non-expedition & support roles prompt is visible
        expect(screen.getByText(/Non-Expedition & Support Roles:/i)).toBeInTheDocument();

        // Can switch into edit mode
        fireEvent.click(screen.getByRole('button', { name: /^Edit & Update Availability$/i }));
        expect(screen.getByRole('button', { name: /Update Availability/i })).toBeInTheDocument();
    });

    it('surfaces unchosen expeditions in Other Upcoming Expeditions and enters edit mode from the support roles prompt', async () => {
        const returningWithUnchosen: VolunteerPortalStateDTO = {
            mode: 'returning',
            profile: {
                id: 11,
                firstName: 'Alex',
                lastName: 'Reid',
                email: 'alex@example.org',
                pathway: 'expeditions',
                holdsAdultRole: true,
                holdsScoutsPvg: null,
                permitsQualifications: [],
                nonEventRoles: [],
            },
            availability: [],
            events: SAMPLE_EVENTS,
            nonEventRoles: createNewPortalState().nonEventRoles,
            accountExists: true,
            emailMismatch: false,
            magicTokenValid: true,
        };

        fetchMock.mockResolvedValueOnce({
            ok: true,
            json: async () => returningWithUnchosen,
        });

        render(
            <VolunteerPortalApp
                configOverride={{
                    currentUser: {
                        id: 11,
                        email: 'alex@example.org',
                        firstName: 'Alex',
                        lastName: 'Reid',
                        displayName: 'Alex Reid',
                    },
                }}
            />
        );

        await waitFor(() => {
            expect(screen.getByRole('heading', { name: /^Welcome back$/i })).toBeInTheDocument();
        });

        expect(
            screen.getByText(
                /You're signed up for 0 expeditions · 3 other upcoming expeditions and 2 behind-the-scenes support roles are also available/i
            )
        ).toBeInTheDocument();

        fireEvent.click(
            screen.getByRole('button', { name: /Other Upcoming Expeditions \(3\)/i })
        );
        expect(screen.getByText('Bronze Training Weekend')).toBeInTheDocument();
        expect(screen.getByText('Silver Practice Expedition')).toBeInTheDocument();
        expect(screen.getAllByText('Not selected')).toHaveLength(3);

        fireEvent.click(
            screen.getByRole('button', { name: /Explore via Edit & Update Availability/i })
        );
        expect(screen.getByRole('button', { name: /Update Availability/i })).toBeInTheDocument();
    });

    it('shows create account prompt when accountExists is false and sign-in prompt when accountExists is true', async () => {
        const baseReturning: VolunteerPortalStateDTO = {
            mode: 'returning',
            profile: {
                id: 8,
                firstName: 'Taylor',
                lastName: 'Grant',
                email: 'taylor@example.org',
                pathway: 'expeditions',
                holdsAdultRole: false,
                holdsScoutsPvg: 'yes',
                permitsQualifications: [],
                nonEventRoles: [],
            },
            availability: [],
            events: SAMPLE_EVENTS,
            nonEventRoles: [],
            accountExists: false,
            emailMismatch: false,
            magicTokenValid: true,
        };

        fetchMock.mockResolvedValueOnce({
            ok: true,
            json: async () => baseReturning,
        });

        const { unmount } = render(
            <VolunteerPortalApp
                configOverride={{
                    magicToken: 'tok-1',
                    currentUser: null,
                    registerUrl: 'https://example.org/register',
                    loginUrl: 'https://example.org/login',
                }}
            />
        );

        await waitFor(() => {
            expect(screen.getByRole('link', { name: /Create an account/i })).toHaveAttribute(
                'href',
                'https://example.org/register'
            );
        });
        unmount();

        fetchMock.mockResolvedValueOnce({
            ok: true,
            json: async () => ({ ...baseReturning, accountExists: true }),
        });

        render(
            <VolunteerPortalApp
                configOverride={{
                    magicToken: 'tok-2',
                    currentUser: null,
                    registerUrl: 'https://example.org/register',
                    loginUrl: 'https://example.org/login',
                }}
            />
        );

        await waitFor(() => {
            expect(
                screen.getByRole('link', { name: /Sign in to manage your profile/i })
            ).toHaveAttribute('href', 'https://example.org/login');
        });
    });

    it('renders invalid/tampered token error cleanly', async () => {
        fetchMock.mockResolvedValueOnce({
            ok: false,
            status: 403,
            json: async () => ({
                mode: 'invalid_token',
                error: 'Magic link token is invalid or has been tampered with.',
                profile: null,
                availability: [],
                events: [],
                nonEventRoles: [],
                accountExists: false,
                emailMismatch: false,
            }),
        });

        render(
            <VolunteerPortalApp
                configOverride={{
                    magicToken: 'tampered-token',
                }}
            />
        );

        await waitFor(() => {
            expect(screen.getByText(/Invalid or Expired Link/i)).toBeInTheDocument();
        });
        expect(
            screen.getByText(/Magic link token is invalid or has been tampered with/i)
        ).toBeInTheDocument();
    });

    it('formats explicit start/end date-times cleanly as Friday, 4 June 2027, 16:00 to Sunday, 6 June 2027, 16:00 and interleaves multi-day slots while omitting single-day overnights', async () => {
        expect(formatExpeditionDateRange('2027-06-04', '2027-06-06')).toBe('4–6 Jun 2027');
        expect(formatExpeditionDateTimeRange('2027-06-04', '16:00', '2027-06-06', '16:00')).toBe(
            'Friday, 4 June 2027, 16:00 to Sunday, 6 June 2027, 16:00'
        );
        expect(getExpeditionPartialSlots('2027-06-04', '2027-06-06')).toEqual([
            { kind: 'day', date: '2027-06-04', label: 'Fri 4 Jun' },
            { kind: 'night', date: '2027-06-04', label: 'Fri 4 Jun Overnight' },
            { kind: 'day', date: '2027-06-05', label: 'Sat 5 Jun' },
            { kind: 'night', date: '2027-06-05', label: 'Sat 5 Jun Overnight' },
            { kind: 'day', date: '2027-06-06', label: 'Sun 6 Jun' },
        ]);
        expect(getExpeditionPartialSlots('2027-06-04', '2027-06-04')).toEqual([
            { kind: 'day', date: '2027-06-04', label: 'Fri 4 Jun' },
        ]);

        const customEvents: VolunteerPortalEventDTO[] = [
            {
                id: 201,
                title: 'June Multi-Day Expedition',
                code: 'JUN-01',
                stage: 'practice',
                awardLevel: 'gold',
                transportMode: 'Foot',
                startDate: '2027-06-04',
                endDate: '2027-06-06',
                startTime: '16:00',
                endTime: '16:00',
                location: 'Pentland Hills',
                details: 'Multi-day expedition.',
            },
            {
                id: 202,
                title: 'Single-Day Navigation',
                code: 'DAY-01',
                stage: 'training',
                awardLevel: 'bronze',
                transportMode: 'Foot',
                startDate: '2027-06-12',
                endDate: '2027-06-12',
                startTime: '09:00',
                endTime: '16:00',
                location: 'Edinburgh',
                details: 'Single-day training.',
            },
        ];

        fetchMock.mockResolvedValueOnce({
            ok: true,
            json: async () => createNewPortalState(customEvents),
        });

        render(<VolunteerPortalApp />);

        await skipLoggedOutGate();

        await waitFor(() => {
            expect(screen.getByText('June Multi-Day Expedition')).toBeInTheDocument();
        });

        const multiRow = screen.getByText('June Multi-Day Expedition').closest('article')!;
        expect(within(multiRow).getByText('4–6 Jun 2027').tagName).toBe('STRONG');
        expect(
            within(multiRow).getByText('Friday, 4 June 2027, 16:00 to Sunday, 6 June 2027, 16:00')
        ).toBeInTheDocument();
        fireEvent.click(within(multiRow).getByRole('button', { name: 'Yes' }));
        fireEvent.click(within(multiRow).getByRole('button', { name: 'Some of it' }));
        const multiLabels = Array.from(
            multiRow.querySelectorAll('.ems-vp-day-chip span')
        ).map((el) => el.textContent);
        expect(multiLabels).toEqual([
            'Fri 4 Jun',
            'Fri 4 Jun Overnight',
            'Sat 5 Jun',
            'Sat 5 Jun Overnight',
            'Sun 6 Jun',
        ]);

        const singleRow = screen.getByText('Single-Day Navigation').closest('article')!;
        fireEvent.click(within(singleRow).getByRole('button', { name: 'Yes' }));
        fireEvent.click(within(singleRow).getByRole('button', { name: 'Some of it' }));
        const singleLabels = Array.from(
            singleRow.querySelectorAll('.ems-vp-day-chip span')
        ).map((el) => el.textContent);
        expect(singleLabels).toEqual(['Sat 12 Jun']);
    });

    it('blocks submission when Some of it has no day/overnight selected and no note, and unblocks once provided', async () => {
        fetchMock
            .mockResolvedValueOnce({
                ok: true,
                json: async () => createNewPortalState(),
            })
            .mockResolvedValueOnce({
                ok: true,
                json: async () => ({
                    success: true,
                    volunteerId: 55,
                    isUpdate: false,
                    accountExists: false,
                }),
            });

        render(<VolunteerPortalApp />);

        await skipLoggedOutGate();

        await waitFor(() => {
            expect(screen.getByText('Bronze Training Weekend')).toBeInTheDocument();
        });

        const bronzeRow = screen.getByText('Bronze Training Weekend').closest('article')!;
        fireEvent.click(within(bronzeRow).getByRole('button', { name: 'Yes' }));
        fireEvent.click(within(bronzeRow).getByRole('button', { name: 'Some of it' }));

        // Fill required compliance details
        fireEvent.change(screen.getByLabelText(/First Name/i), { target: { value: 'Robin' } });
        fireEvent.change(screen.getByLabelText(/Last Name/i), { target: { value: 'Hood' } });
        fireEvent.change(screen.getByLabelText(/Email Address/i), {
            target: { value: 'robin@example.org' },
        });
        const adultRoleGroup = screen
            .getByText(/Do you currently hold an adult role in Scouts/i)
            .closest('fieldset')!;
        fireEvent.click(within(adultRoleGroup).getByLabelText('Yes'));
        fireEvent.change(screen.getByLabelText(/Scouts Membership Number/i), {
            target: { value: '123456' },
        });

        // Attempt submit with no slot and no note -> blocked with inline error
        fireEvent.click(screen.getByRole('button', { name: /Submit Volunteer Availability/i }));

        expect(
            within(bronzeRow).getByText(
                /Please select at least one day\/overnight slot or enter notes for Bronze Training Weekend \(Some of it\)\./i
            )
        ).toBeInTheDocument();
        expect(fetchMock).toHaveBeenCalledTimes(1);

        // Select an overnight slot -> inline error clears and submit succeeds
        fireEvent.click(within(bronzeRow).getByLabelText('Sat 2 May Overnight'));
        expect(
            within(bronzeRow).queryByText(
                /Please select at least one day\/overnight slot or enter notes/i
            )
        ).not.toBeInTheDocument();

        fireEvent.click(screen.getByRole('button', { name: /Submit Volunteer Availability/i }));

        await waitFor(() => {
            expect(screen.getByText(/Thank You for Volunteering/i)).toBeInTheDocument();
        });
        expect(fetchMock).toHaveBeenCalledTimes(2);
    });

    it('renders generalLocation alongside date/time and persists max practice, qualifier, and total event limits', async () => {
        const fetchMock = vi.fn();
        global.fetch = fetchMock as unknown as typeof fetch;

        const eventsWithLocation = [
            {
                id: 400,
                title: 'Pentlands Silver Practice 1',
                code: 'PSP-27-1',
                stage: 'practice',
                awardLevel: 'Silver',
                transportMode: 'Hillwalking',
                startDate: '2027-04-10',
                endDate: '2027-04-12',
                startTime: '09:00',
                endTime: '16:00',
                location: 'Pentland Hills',
                generalLocation: 'Pentland Hills',
                details: 'Practice 1.',
            },
            {
                id: 402,
                title: 'Pentlands Silver Practice 2',
                code: 'PSP-27-2',
                stage: 'practice',
                awardLevel: 'Silver',
                transportMode: 'Hillwalking',
                startDate: '2027-05-08',
                endDate: '2027-05-10',
                startTime: '09:00',
                endTime: '16:00',
                location: 'Lammermuirs',
                generalLocation: 'Lammermuir Hills',
                details: 'Practice 2.',
            },
            {
                id: 401,
                title: 'Pentlands Gold Qualifier',
                code: 'PGQ-27',
                stage: 'qualifier',
                awardLevel: 'Gold',
                transportMode: 'Hillwalking',
                startDate: '2027-06-04',
                endDate: '2027-06-06',
                startTime: '16:00',
                endTime: '16:00',
                location: '55.864200, -3.188300',
                generalLocation: 'Pentland Hills',
                details: 'Meet at Flotterstone.',
            },
            {
                id: 403,
                title: 'Cairngorms Gold Qualifier 2',
                code: 'CGQ-27',
                stage: 'qualifier',
                awardLevel: 'Gold',
                transportMode: 'Hillwalking',
                startDate: '2027-07-02',
                endDate: '2027-07-05',
                startTime: '08:00',
                endTime: '17:00',
                location: 'Cairngorms',
                generalLocation: 'Cairngorms',
                details: 'Qualifier 2.',
            },
        ];

        fetchMock
            .mockResolvedValueOnce({
                ok: true,
                json: async () => ({
                    mode: 'new',
                    profile: null,
                    availability: [],
                    events: eventsWithLocation,
                    nonEventRoles: [],
                    accountExists: false,
                    emailMismatch: false,
                }),
            })
            .mockResolvedValueOnce({
                ok: true,
                json: async () => ({
                    success: true,
                    volunteerId: 91,
                    isUpdate: false,
                    accountExists: false,
                    profile: {
                        id: 91,
                        pathway: 'expeditions',
                        firstName: 'Sam',
                        lastName: 'Reid',
                        email: 'sam@example.org',
                        holdsAdultRole: true,
                        scoutsMembershipNumber: '556677',
                        permitsQualifications: [],
                        nonEventRoles: [],
                        maxPracticeEvents: 2,
                        maxQualifierEvents: 1,
                        maxTotalEvents: 3,
                    },
                }),
            });

        render(<VolunteerPortalApp />);

        await skipLoggedOutGate();

        await waitFor(() => {
            expect(screen.getByText('Pentlands Gold Qualifier')).toBeInTheDocument();
        });

        const card = screen.getByText('Pentlands Gold Qualifier').closest('article')!;
        expect(within(card).getByText('Pentland Hills')).toBeInTheDocument();
        expect(
            within(card).getByText('Friday, 4 June 2027, 16:00 to Sunday, 6 June 2027, 16:00')
        ).toBeInTheDocument();
        expect(within(card).queryByText('55.864200, -3.188300')).not.toBeInTheDocument();

        // Mark Yes and set optional event limit preferences
        fireEvent.click(within(card).getByRole('button', { name: 'Yes' }));
        fireEvent.change(screen.getByLabelText(/Max Practice events/i), {
            target: { value: '2' },
        });
        fireEvent.change(screen.getByLabelText(/Max Qualifier events/i), {
            target: { value: '1' },
        });
        fireEvent.change(screen.getByLabelText(/Max Total events overall/i), {
            target: { value: '3' },
        });

        // Required compliance details
        fireEvent.change(screen.getByLabelText(/First Name/i), { target: { value: 'Sam' } });
        fireEvent.change(screen.getByLabelText(/Last Name/i), { target: { value: 'Reid' } });
        fireEvent.change(screen.getByLabelText(/Email Address/i), {
            target: { value: 'sam@example.org' },
        });
        const adultRoleGroup = screen
            .getByText(/Do you currently hold an adult role in Scouts/i)
            .closest('fieldset')!;
        fireEvent.click(within(adultRoleGroup).getByLabelText('Yes'));
        fireEvent.change(screen.getByLabelText(/Scouts Membership Number/i), {
            target: { value: '556677' },
        });

        fireEvent.click(screen.getByRole('button', { name: /Submit Volunteer Availability/i }));

        await waitFor(() => {
            expect(screen.getByText(/Thank You for Volunteering/i)).toBeInTheDocument();
        });

        const postCall = fetchMock.mock.calls[1];
        const submittedBody = JSON.parse((postCall[1] as RequestInit).body as string);
        expect(submittedBody.maxPracticeEvents).toBe(2);
        expect(submittedBody.maxQualifierEvents).toBe(1);
        expect(submittedBody.maxTotalEvents).toBe(3);

        // Confirmation summary displays saved limits
        expect(screen.getByText(/Saved Event Limit Preferences/i)).toBeInTheDocument();
        expect(screen.getByText(/Max Practice events:/i)).toBeInTheDocument();

        // Returning summary view also displays generalLocation & event limits
        fireEvent.click(screen.getByRole('button', { name: /View Saved Summary/i }));
        await waitFor(() => {
            expect(screen.getByText(/Event Limit Preferences/i)).toBeInTheDocument();
        });
        expect(screen.getByText('Pentland Hills')).toBeInTheDocument();
    });

    it('keeps unchecked overnight chips unselected, highlights Browse support roles, and enforces whole-number event limits', async () => {
        const multiCategoryEvents: VolunteerPortalEventDTO[] = [
            ...SAMPLE_EVENTS,
            {
                id: 104,
                title: 'Bronze Practice Weekend 2',
                code: 'PRC-04',
                stage: 'practice',
                awardLevel: 'bronze',
                transportMode: 'Foot',
                startDate: '2026-06-20',
                endDate: '2026-06-21',
                startTime: '09:00',
                endTime: '16:00',
                location: 'Moorfoots',
                details: 'Second practice weekend.',
            },
            {
                id: 105,
                title: 'Silver Qualifier Expedition 2',
                code: 'QLF-05',
                stage: 'qualifier',
                awardLevel: 'silver',
                transportMode: 'Foot',
                startDate: '2026-08-14',
                endDate: '2026-08-16',
                startTime: '09:00',
                endTime: '16:00',
                location: 'Ochil Hills',
                details: 'Second qualifier weekend.',
            },
        ];

        fetchMock
            .mockResolvedValueOnce({
                ok: true,
                json: async () => createNewPortalState(multiCategoryEvents),
            })
            .mockResolvedValueOnce({
                ok: true,
                json: async () => ({
                    success: true,
                    volunteerId: 88,
                    isUpdate: false,
                    accountExists: false,
                }),
            });

        render(<VolunteerPortalApp />);

        await skipLoggedOutGate();

        await waitFor(() => {
            expect(screen.getByText('Bronze Training Weekend')).toBeInTheDocument();
        });

        // 1. Show/Hide support roles uses the unified secondary collapse button style across all 3 sections, and shows Read role description links when expanded
        const showRolesBtn = screen.getByRole('button', { name: /Show support roles/i });
        expect(showRolesBtn).toHaveClass('ems-vp-btn-secondary', 'ems-vp-collapse-btn');
        fireEvent.click(showRolesBtn);
        const hideBtn = screen.getByRole('button', { name: /Hide support roles/i });
        expect(hideBtn).toHaveClass('ems-vp-btn-secondary', 'ems-vp-collapse-btn');
        const roleLinks = screen.getAllByRole('link', { name: /Read role description ↗/i });
        expect(roleLinks.length).toBeGreaterThanOrEqual(2);
        roleLinks.forEach((link) => {
            expect(link).toHaveAttribute('target', '_blank');
            expect(link).toHaveAttribute('rel', 'noopener noreferrer');
        });

        // 2. Unchecked overnight chip does not have is-checked; only gains is-checked when checked
        const bronzeRow = screen.getByText('Bronze Training Weekend').closest('article')!;
        fireEvent.click(within(bronzeRow).getByRole('button', { name: 'Yes' }));
        fireEvent.click(within(bronzeRow).getByRole('button', { name: 'Some of it' }));

        const overnightCheckbox = within(bronzeRow).getByLabelText('Sat 2 May Overnight');
        const overnightChip = overnightCheckbox.closest('label')!;
        expect(overnightChip).toHaveClass('is-overnight');
        expect(overnightChip).not.toHaveClass('is-checked');
        expect(overnightCheckbox).not.toBeChecked();

        fireEvent.click(overnightCheckbox);
        expect(overnightChip).toHaveClass('is-overnight', 'is-checked');
        expect(overnightCheckbox).toBeChecked();

        // 3. Non-numeric and negative inputs on Max Practice, Max Qualifier, and Max Total events show inline errors and block submit
        const maxPracticeInput = screen.getByLabelText(/Max Practice events/i);
        const maxQualifierInput = screen.getByLabelText(/Max Qualifier events/i);
        const maxTotalInput = screen.getByLabelText(/Max Total events overall/i);

        // Fill required compliance fields first
        fireEvent.change(screen.getByLabelText(/First Name/i), { target: { value: 'Jamie' } });
        fireEvent.change(screen.getByLabelText(/Last Name/i), { target: { value: 'Blair' } });
        fireEvent.change(screen.getByLabelText(/Email Address/i), {
            target: { value: 'jamie@example.org' },
        });
        const adultRoleGroup = screen
            .getByText(/Do you currently hold an adult role in Scouts/i)
            .closest('fieldset')!;
        fireEvent.click(within(adultRoleGroup).getByLabelText('Yes'));
        fireEvent.change(screen.getByLabelText(/Scouts Membership Number/i), {
            target: { value: '246810' },
        });

        fireEvent.change(maxPracticeInput, { target: { value: 'e' } });
        fireEvent.change(maxQualifierInput, { target: { value: '-2' } });
        fireEvent.change(maxTotalInput, { target: { value: '1.5' } });

        expect(maxPracticeInput).toHaveAttribute('aria-invalid', 'true');
        expect(maxQualifierInput).toHaveAttribute('aria-invalid', 'true');
        expect(maxTotalInput).toHaveAttribute('aria-invalid', 'true');
        expect(
            screen.getByText('Max Practice events must be a whole number of 0 or greater.')
        ).toBeInTheDocument();
        expect(
            screen.getByText('Max Qualifier events must be a whole number of 0 or greater.')
        ).toBeInTheDocument();
        expect(
            screen.getByText('Max Total events overall must be a whole number of 0 or greater.')
        ).toBeInTheDocument();

        fireEvent.click(screen.getByRole('button', { name: /Submit Volunteer Availability/i }));
        expect(fetchMock).toHaveBeenCalledTimes(1);

        // Clearing to empty (No limit) or entering valid whole numbers clears errors and allows submit
        fireEvent.change(maxPracticeInput, { target: { value: '' } });
        fireEvent.change(maxQualifierInput, { target: { value: '0' } });
        fireEvent.change(maxTotalInput, { target: { value: '2' } });

        expect(maxPracticeInput).toHaveAttribute('aria-invalid', 'false');
        expect(maxQualifierInput).toHaveAttribute('aria-invalid', 'false');
        expect(maxTotalInput).toHaveAttribute('aria-invalid', 'false');

        fireEvent.click(screen.getByRole('button', { name: /Submit Volunteer Availability/i }));
        await waitFor(() => {
            expect(screen.getByText(/Thank You for Volunteering/i)).toBeInTheDocument();
        });

        const submitCall = fetchMock.mock.calls[1];
        const payload = JSON.parse((submitCall[1] as RequestInit).body as string);
        expect(payload.maxPracticeEvents).toBeNull();
        expect(payload.maxQualifierEvents).toBe(0);
        expect(payload.maxTotalEvents).toBe(2);
    });

    it('gates the volunteer form behind a calm logged-out sign-in card, shows accurate non-OSM guidance, handles logo fallback, and reveals the form on skip login', async () => {
        fetchMock.mockResolvedValueOnce({
            ok: true,
            json: async () => createNewPortalState(),
        });

        render(
            <VolunteerPortalApp
                configOverride={{
                    currentUser: null,
                    loginUrl: 'https://example.org/wp-login.php?redirect_to=https%3A%2F%2Fexample.org%2Fvolunteer-portal%2F',
                }}
            />
        );

        // Calm logged-out sign-in card is visible with concise heading and no shouty badge or repeated skip note
        const osmHeading = await screen.findByRole('heading', {
            name: /^Sign in to load your profile$/i,
        });
        expect(osmHeading).toBeInTheDocument();
        expect(screen.queryByText(/Recommended/i)).not.toBeInTheDocument();
        expect(screen.queryByText(/Prefer to skip login/i)).not.toBeInTheDocument();

        // Accurate non-OSM guidance: does not tell unregistered users to sign in with a portal account
        expect(screen.queryByText(/sign in on the login page/i)).not.toBeInTheDocument();
        expect(screen.queryByText(/using their portal account/i)).not.toBeInTheDocument();
        expect(screen.getByText(/no account signup needed/i)).toBeInTheDocument();
        expect(screen.getByText(/personal link to update your response anytime/i)).toBeInTheDocument();

        // No separate leaders/admin login link inside the card
        const loginGate = osmHeading.closest('section');
        expect(loginGate).not.toBeNull();
        expect(within(loginGate as HTMLElement).getAllByRole('link')).toHaveLength(1);

        // Form is gated/hidden until user chooses to continue without signing in
        expect(screen.queryByText('Bronze Training Weekend')).not.toBeInTheDocument();
        expect(
            screen.queryByRole('button', { name: /Submit Volunteer Availability/i })
        ).not.toBeInTheDocument();

        // Purple OSM button with /wp-content/uploads/2026/02/osm-logo-wo.webp and redirect_to preserved
        const osmLink = screen.getByRole('link', { name: /Sign in with OSM/i });
        expect(osmLink).toHaveClass('ems-vp-osm-btn', 'oauth-login-button--osm');
        expect(osmLink).toHaveAttribute(
            'href',
            'https://example.org/wp-login.php?redirect_to=https%3A%2F%2Fexample.org%2Fvolunteer-portal%2F'
        );
        const osmLogo = within(osmLink).getByAltText('OSM');
        expect(osmLogo).toHaveAttribute('src', '/wp-content/uploads/2026/02/osm-logo-wo.webp');

        // Logo error triggers clean fallback badge without broken image
        fireEvent.error(osmLogo);
        expect(within(osmLink).queryByAltText('OSM')).not.toBeInTheDocument();
        expect(within(osmLink).getByText('OSM')).toHaveClass('ems-vp-osm-btn-fallback');

        // Clicking "Continue without signing in" reveals the volunteer form and keeps a compact OSM sign-in banner
        fireEvent.click(screen.getByRole('button', { name: /Continue without signing in/i }));
        expect(screen.getByText('Bronze Training Weekend')).toBeInTheDocument();
        expect(
            screen.getByRole('button', { name: /Submit Volunteer Availability/i })
        ).toBeInTheDocument();
        expect(screen.queryByText(/users without OSM can still sign in with their email/i)).not.toBeInTheDocument();
        expect(screen.getByRole('link', { name: /Sign in with OSM/i })).toHaveAttribute(
            'href',
            'https://example.org/wp-login.php?redirect_to=https%3A%2F%2Fexample.org%2Fvolunteer-portal%2F'
        );
    });

    it('bypasses the logged-out gate immediately when currentUser is signed in', async () => {
        fetchMock.mockResolvedValueOnce({
            ok: true,
            json: async () => createNewPortalState(),
        });

        render(
            <VolunteerPortalApp
                configOverride={{
                    currentUser: {
                        id: 7,
                        email: 'leader@example.org',
                        firstName: 'Alex',
                        lastName: 'Leader',
                        displayName: 'Alex Leader',
                    },
                    loginUrl: 'https://example.org/wp-login.php',
                }}
            />
        );

        await waitFor(() => {
            expect(screen.getByText('Bronze Training Weekend')).toBeInTheDocument();
        });
        expect(
            screen.queryByRole('button', { name: /Continue without signing in/i })
        ).not.toBeInTheDocument();
        expect(
            screen.queryByRole('heading', { name: /Sign in to load your profile/i })
        ).not.toBeInTheDocument();
    });

    it('reads ?token= from the URL and opens the personal returning view instead of the logged-out sign-in gate', async () => {
        const returningState: VolunteerPortalStateDTO = {
            mode: 'returning',
            profile: {
                id: 14,
                firstName: 'Sam',
                lastName: 'Kerr',
                email: 'sam@example.org',
                pathway: 'expeditions',
                holdsAdultRole: true,
                holdsScoutsPvg: null,
                permitsQualifications: [],
                nonEventRoles: [],
            },
            availability: [],
            events: SAMPLE_EVENTS,
            nonEventRoles: [],
            accountExists: false,
            emailMismatch: false,
            magicTokenValid: true,
        };

        fetchMock.mockResolvedValueOnce({
            ok: true,
            json: async () => returningState,
        });

        window.history.replaceState({}, '', '/volunteer-portal/?token=email-link-tok-999');
        try {
            render(<VolunteerPortalApp configOverride={{ currentUser: null }} />);

            await waitFor(() => {
                expect(screen.getByRole('heading', { name: /^Welcome back$/i })).toBeInTheDocument();
            });
            expect(fetchMock).toHaveBeenCalledWith(
                '/wp-json/ems/v1/volunteers/portal-state?token=email-link-tok-999',
                expect.any(Object)
            );
            expect(
                screen.queryByRole('heading', { name: /Sign in to load your profile/i })
            ).not.toBeInTheDocument();
        } finally {
            window.history.replaceState({}, '', '/');
        }
    });

    it('displays plain-language availability in returning summary matching confirmation emails', async () => {
        const returningState: VolunteerPortalStateDTO = {
            mode: 'returning',
            profile: {
                id: 15,
                firstName: 'Alex',
                lastName: 'Reid',
                email: 'alex@example.org',
                pathway: 'expeditions',
                holdsAdultRole: true,
                holdsScoutsPvg: null,
                permitsQualifications: [],
                nonEventRoles: [],
            },
            availability: [
                {
                    expeditionPostId: 101,
                    status: 'yes',
                    attendanceScope: 'full',
                    partialDays: [],
                    partialNights: [],
                },
                {
                    expeditionPostId: 102,
                    status: 'if_needed',
                    attendanceScope: 'partial',
                    partialDays: ['2026-06-06'],
                    partialNights: [],
                    partialOvernight: 'no',
                },
            ],
            events: SAMPLE_EVENTS,
            nonEventRoles: [],
            accountExists: false,
            emailMismatch: false,
            magicTokenValid: true,
        };

        fetchMock.mockResolvedValueOnce({
            ok: true,
            json: async () => returningState,
        });

        render(
            <VolunteerPortalApp
                configOverride={{ currentUser: null, magicToken: 'valid-magic-tok' }}
            />
        );

        await waitFor(() => {
            expect(screen.getByText(/Yes, entire event/i)).toBeInTheDocument();
        });
        expect(screen.getByText(/If Needed, some of it/i)).toBeInTheDocument();
    });

    it('renders non-mandatory permits note without working-toward copy and allows general helpers to submit without optional fields', async () => {
        fetchMock
            .mockResolvedValueOnce({
                ok: true,
                json: async () => createNewPortalState(),
            })
            .mockResolvedValueOnce({
                ok: true,
                json: async () => ({
                    success: true,
                    volunteerId: 88,
                    isUpdate: false,
                    accountExists: false,
                }),
            });

        const { container } = render(<VolunteerPortalApp />);
        await skipLoggedOutGate();

        await waitFor(() => {
            expect(screen.getByText('Bronze Training Weekend')).toBeInTheDocument();
        });

        // Non-mandatory permits note is present and clear
        expect(
            screen.getByText(/Permits and qualifications are not mandatory at all to volunteer/i)
        ).toBeInTheDocument();
        expect(
            screen.getByText(/operational planning and matching you to suitable roles/i)
        ).toBeInTheDocument();

        // No "working toward" copy anywhere in the rendered form
        expect(container.textContent).not.toMatch(/working\s+towards?/i);

        // Availability card controls & partial notes label
        const bronzeRow = screen.getByText('Bronze Training Weekend').closest('article')!;
        fireEvent.click(within(bronzeRow).getByRole('button', { name: /^Yes$/i }));
        fireEvent.click(within(bronzeRow).getByRole('button', { name: /^Some of it$/i }));
        expect(within(bronzeRow).getByLabelText(/Additional notes \(optional\)/i)).toBeInTheDocument();
        fireEvent.change(within(bronzeRow).getByLabelText(/Additional notes \(optional\)/i), {
            target: { value: 'Daytime helper only' },
        });

        // General helper without adult role, without membership number, without PVG yet, and without permits
        fireEvent.change(screen.getByLabelText(/First Name/i), { target: { value: 'Sam' } });
        fireEvent.change(screen.getByLabelText(/Last Name/i), { target: { value: 'Helper' } });
        fireEvent.change(screen.getByLabelText(/Email Address/i), {
            target: { value: 'sam.helper@example.org' },
        });

        const adultRoleGroup = screen.getByRole('group', {
            name: /Do you currently hold an adult role in Scouts/i,
        });
        fireEvent.click(within(adultRoleGroup).getByLabelText(/^No$/i));
        expect(
            screen.getByText(/No PVG yet\? You can still submit your availability/i)
        ).toBeInTheDocument();

        const pvgGroup = screen.getByRole('group', {
            name: /Do you hold a Scouts PVG/i,
        });
        fireEvent.click(within(pvgGroup).getByLabelText(/^No$/i));

        fireEvent.click(screen.getByRole('button', { name: /Submit Volunteer Availability/i }));

        await waitFor(() => {
            expect(screen.getByText(/Thank You for Volunteering!/i)).toBeInTheDocument();
        });

        const postCall = fetchMock.mock.calls[1];
        const payload = JSON.parse(postCall[1].body as string) as VolunteerSignupPayloadDTO;
        expect(payload.holdsAdultRole).toBe(false);
        expect(payload.scoutsMembershipNumber).toBe('');
        expect(payload.holdsScoutsPvg).toBe('no');
        expect(payload.permitsQualifications).toEqual([]);
    });

    it('preserves award-level left border while rendering distinct Training, Practice, and Qualifier stage badges', async () => {
        const eventsWithQualifyingAlias: VolunteerPortalEventDTO[] = [
            ...SAMPLE_EVENTS,
            {
                id: 104,
                title: 'Bronze Qualifying Expedition',
                code: 'QLF-04',
                stage: 'qualifying',
                awardLevel: 'bronze',
                transportMode: 'Foot',
                startDate: '2026-08-14',
                endDate: '2026-08-16',
                startTime: '09:00',
                endTime: '16:00',
                location: 'Moffat Hills',
                details: 'Bronze qualifying expedition.',
            },
        ];

        fetchMock.mockResolvedValueOnce({
            ok: true,
            json: async () => createNewPortalState(eventsWithQualifyingAlias),
        });

        render(<VolunteerPortalApp />);
        await skipLoggedOutGate();

        await waitFor(() => {
            expect(screen.getByText('Bronze Training Weekend')).toBeInTheDocument();
        });

        const trainingRow = screen.getByText('Bronze Training Weekend').closest('article')!;
        const trainingPanel = trainingRow.querySelector('.ems-vp-event-date-panel')!;
        expect(trainingPanel).toHaveClass('ems-vp-award--bronze');
        expect(trainingRow).toHaveClass('ems-vp-stage--training');
        const trainingBadge = within(trainingRow).getByText('Training');
        expect(trainingBadge).toHaveClass('ems-vp-badge-stage', 'ems-vp-badge-stage--training');

        const practiceRow = screen.getByText('Silver Practice Expedition').closest('article')!;
        const practicePanel = practiceRow.querySelector('.ems-vp-event-date-panel')!;
        expect(practicePanel).toHaveClass('ems-vp-award--silver');
        expect(practiceRow).toHaveClass('ems-vp-stage--practice');
        const practiceBadge = within(practiceRow).getByText('Practice');
        expect(practiceBadge).toHaveClass('ems-vp-badge-stage', 'ems-vp-badge-stage--practice');

        const qualifierRow = screen.getByText('Gold Qualifier Expedition').closest('article')!;
        const qualifierPanel = qualifierRow.querySelector('.ems-vp-event-date-panel')!;
        expect(qualifierPanel).toHaveClass('ems-vp-award--gold');
        expect(qualifierRow).toHaveClass('ems-vp-stage--qualifier');
        const qualifierBadge = within(qualifierRow).getByText('Qualifier');
        expect(qualifierBadge).toHaveClass('ems-vp-badge-stage', 'ems-vp-badge-stage--qualifier');

        const aliasRow = screen.getByText('Bronze Qualifying Expedition').closest('article')!;
        expect(aliasRow.querySelector('.ems-vp-event-date-panel')).toHaveClass('ems-vp-award--bronze');
        const aliasBadge = within(aliasRow).getByText('Qualifier');
        expect(aliasBadge).toHaveClass('ems-vp-badge-stage', 'ems-vp-badge-stage--qualifier');
    });

    it('renders distinct stage badges and preserves award-level left border in returning portal view', async () => {
        window.history.replaceState({}, '', '?token=stage-view-token');
        fetchMock.mockResolvedValueOnce({
            ok: true,
            json: async () => ({
                mode: 'returning',
                profile: {
                    id: 77,
                    firstName: 'Alex',
                    lastName: 'Leader',
                    email: 'alex@example.org',
                    pathway: 'expeditions',
                    holdsAdultRole: true,
                    scoutsMembershipNumber: '123456',
                    holdsScoutsPvg: 'yes',
                    permitsQualifications: [],
                    nonEventRoles: [],
                },
                availability: [
                    {
                        expeditionPostId: 101,
                        status: 'yes',
                        attendanceScope: 'full',
                    },
                    {
                        expeditionPostId: 103,
                        status: 'if_needed',
                        attendanceScope: 'full',
                    },
                ],
                events: SAMPLE_EVENTS,
                nonEventRoles: [],
                accountExists: true,
                emailMismatch: false,
            } satisfies VolunteerPortalStateDTO),
        });

        render(<VolunteerPortalApp />);

        await waitFor(() => {
            expect(screen.getByText('Bronze Training Weekend')).toBeInTheDocument();
        });

        const selectedTrainingCard = screen.getByText('Bronze Training Weekend').closest('article')!;
        expect(selectedTrainingCard.querySelector('.ems-vp-event-date-panel')).toHaveClass('ems-vp-award--bronze');
        expect(selectedTrainingCard).toHaveClass('ems-vp-stage--training');
        expect(within(selectedTrainingCard).getByText('Training')).toHaveClass(
            'ems-vp-badge-stage',
            'ems-vp-badge-stage--training'
        );

        const selectedQualifierCard = screen.getByText('Gold Qualifier Expedition').closest('article')!;
        expect(selectedQualifierCard.querySelector('.ems-vp-event-date-panel')).toHaveClass('ems-vp-award--gold');
        expect(selectedQualifierCard).toHaveClass('ems-vp-stage--qualifier');
        expect(within(selectedQualifierCard).getByText('Qualifier')).toHaveClass(
            'ems-vp-badge-stage',
            'ems-vp-badge-stage--qualifier'
        );

        fireEvent.click(screen.getByRole('button', { name: /Other Upcoming Expeditions/i }));

        const otherPracticeCard = screen.getByText('Silver Practice Expedition').closest('article')!;
        expect(otherPracticeCard.querySelector('.ems-vp-event-date-panel')).toHaveClass('ems-vp-award--silver');
        expect(otherPracticeCard).toHaveClass('ems-vp-stage--practice');
        expect(within(otherPracticeCard).getByText('Practice')).toHaveClass(
            'ems-vp-badge-stage',
            'ems-vp-badge-stage--practice'
        );
        window.history.replaceState({}, '', '/');
    });

    it('orders Expeditions before Training in chronological order and renumbers sequentially when filtered', async () => {
        const unsortedEvents: VolunteerPortalEventDTO[] = [
            {
                id: 201,
                title: 'Late Training Day',
                code: 'TRN-LATE',
                stage: 'training',
                awardLevel: 'silver',
                transportMode: 'Foot',
                startDate: '2026-08-15',
                endDate: '2026-08-15',
                location: 'Pentlands',
                details: 'Late training session.',
            },
            {
                id: 202,
                title: 'Early Training Weekend',
                code: 'TRN-EARLY',
                stage: 'training',
                awardLevel: 'bronze',
                transportMode: 'Foot',
                startDate: '2026-04-10',
                endDate: '2026-04-11',
                location: 'Bavelaw',
                details: 'Early training weekend.',
            },
            {
                id: 203,
                title: 'July Qualifier',
                code: 'QLF-JUL',
                stage: 'qualifier',
                awardLevel: 'gold',
                transportMode: 'Foot',
                startDate: '2026-07-10',
                endDate: '2026-07-13',
                location: 'Cairngorms',
                details: 'July qualifying expedition.',
            },
            {
                id: 204,
                title: 'May Practice',
                code: 'PRC-MAY',
                stage: 'practice',
                awardLevel: 'bronze',
                transportMode: 'Cycle',
                startDate: '2026-05-15',
                endDate: '2026-05-17',
                location: 'Lammermuirs',
                details: 'May practice expedition.',
            },
        ];

        fetchMock.mockResolvedValueOnce({
            ok: true,
            json: async () => createNewPortalState(unsortedEvents),
        });

        render(<VolunteerPortalApp />);
        await skipLoggedOutGate();

        await waitFor(() => {
            expect(screen.getByText('May Practice')).toBeInTheDocument();
        });

        // Expeditions section appears before Training section, and events inside each are chronological
        const expSection = document.getElementById('ems-vp-expeditions-section')!;
        const trnSection = document.getElementById('ems-vp-training-section')!;
        expect(
            expSection.compareDocumentPosition(trnSection) & Node.DOCUMENT_POSITION_FOLLOWING
        ).toBeTruthy();

        const expTitles = Array.from(expSection.querySelectorAll('.ems-vp-event-title')).map(
            (el) => el.textContent
        );
        expect(expTitles).toEqual(['May Practice', 'July Qualifier']);

        const trnTitles = Array.from(trnSection.querySelectorAll('.ems-vp-event-title')).map(
            (el) => el.textContent
        );
        expect(trnTitles).toEqual(['Early Training Weekend', 'Late Training Day']);

        // Filter to Training -> Expeditions section disappears (no empty clutter) and Training becomes step 1
        fireEvent.change(screen.getByLabelText('Stage'), { target: { value: 'training' } });
        expect(document.getElementById('ems-vp-expeditions-section')).not.toBeInTheDocument();
        expect(document.getElementById('ems-vp-training-section')).toBeInTheDocument();
        let headings = screen.getAllByRole('heading', { level: 2 }).map((h) => h.textContent?.trim());
        expect(headings[0]).toMatch(/^1\. Training/);
        expect(headings[1]).toMatch(/^2\. Non-Expedition & Support Roles/);
        expect(headings[2]).toMatch(/^3\. Your Details, Scouts Role & Permits/);

        // Filter to Qualifier -> Training section disappears and Expeditions becomes step 1
        fireEvent.change(screen.getByLabelText('Stage'), { target: { value: 'qualifier' } });
        expect(document.getElementById('ems-vp-expeditions-section')).toBeInTheDocument();
        expect(document.getElementById('ems-vp-training-section')).not.toBeInTheDocument();
        headings = screen.getAllByRole('heading', { level: 2 }).map((h) => h.textContent?.trim());
        expect(headings[0]).toMatch(/^1\. Expeditions/);
        expect(headings[1]).toMatch(/^2\. Non-Expedition & Support Roles/);
        expect(headings[2]).toMatch(/^3\. Your Details, Scouts Role & Permits/);

        // Filter combination matching nothing -> single empty message, no empty Expeditions/Training sections
        fireEvent.change(screen.getByLabelText('Transport Mode'), { target: { value: 'Cycle' } });
        expect(document.getElementById('ems-vp-expeditions-section')).not.toBeInTheDocument();
        expect(document.getElementById('ems-vp-training-section')).not.toBeInTheDocument();
        expect(
            screen.getByText(/No upcoming expeditions match your selected filters/i)
        ).toBeInTheDocument();
    });

    it('supports manual collapse/expand with summary lines across Expeditions, Training, and Non-Expedition Roles', async () => {
        fetchMock.mockResolvedValueOnce({
            ok: true,
            json: async () => createNewPortalState(),
        });

        render(<VolunteerPortalApp />);
        await skipLoggedOutGate();

        await waitFor(() => {
            expect(screen.getByText('Silver Practice Expedition')).toBeInTheDocument();
        });

        // Both Expeditions and Training are expanded by default (no silent auto-collapse)
        const hideExpBtn = screen.getByRole('button', { name: /Hide expeditions/i });
        const hideTrnBtn = screen.getByRole('button', { name: /Hide training/i });
        expect(hideExpBtn).toHaveAttribute('aria-expanded', 'true');
        expect(hideTrnBtn).toHaveAttribute('aria-expanded', 'true');

        // Select availability in Expeditions (Silver = Yes + Some of it, Gold = If Needed)
        const silverRow = screen.getByText('Silver Practice Expedition').closest('article')!;
        fireEvent.click(within(silverRow).getByRole('button', { name: 'Yes' }));
        fireEvent.click(within(silverRow).getByRole('button', { name: 'Some of it' }));

        const goldRow = screen.getByText('Gold Qualifier Expedition').closest('article')!;
        fireEvent.click(within(goldRow).getByRole('button', { name: 'If Needed' }));

        // Select availability in Training (Bronze = Yes)
        const bronzeRow = screen.getByText('Bronze Training Weekend').closest('article')!;
        fireEvent.click(within(bronzeRow).getByRole('button', { name: 'Yes' }));

        // Collapse Expeditions -> hides rows and displays concise summary on header
        fireEvent.click(hideExpBtn);
        const showExpBtn = screen.getByRole('button', { name: /Show expeditions/i });
        expect(showExpBtn).toHaveAttribute('aria-expanded', 'false');
        expect(screen.queryByText('Silver Practice Expedition')).not.toBeInTheDocument();
        const expSection = document.getElementById('ems-vp-expeditions-section')!;
        expect(
            within(expSection).getByText(/1 Yes · 1 If Needed · 1 Some of it · 2 total/i)
        ).toBeInTheDocument();

        // Collapse Training -> hides rows and displays concise summary on header
        fireEvent.click(hideTrnBtn);
        const showTrnBtn = screen.getByRole('button', { name: /Show training/i });
        expect(showTrnBtn).toHaveAttribute('aria-expanded', 'false');
        expect(screen.queryByText('Bronze Training Weekend')).not.toBeInTheDocument();
        const trnSection = document.getElementById('ems-vp-training-section')!;
        expect(within(trnSection).getByText(/1 Yes · 1 total/i)).toBeInTheDocument();

        // All 3 sections use the unified secondary Show/Hide button style, and Expeditions has no "hardest to staff" copy
        expect(screen.queryByText(/hardest to staff/i)).not.toBeInTheDocument();
        expect(hideExpBtn).toHaveClass('ems-vp-btn-secondary', 'ems-vp-collapse-btn');
        expect(hideTrnBtn).toHaveClass('ems-vp-btn-secondary', 'ems-vp-collapse-btn');

        // Non-Expedition Roles collapsed summary updates when roles are selected and collapsed again
        const rolesSection = document.getElementById('ems-vp-non-event-roles')!;
        expect(within(rolesSection).getByText(/No support roles selected · 2 available/i)).toBeInTheDocument();
        const showRolesBtn = within(rolesSection).getByRole('button', { name: /Show support roles/i });
        expect(showRolesBtn).toHaveClass('ems-vp-btn-secondary', 'ems-vp-collapse-btn');
        fireEvent.click(showRolesBtn);
        fireEvent.click(screen.getByLabelText('Kit & Logistics Support'));
        fireEvent.click(within(rolesSection).getByRole('button', { name: /Hide support roles/i }));
        expect(
            within(rolesSection).getByText(/1 role selected: Kit & Logistics Support/i)
        ).toBeInTheDocument();

        // Re-expanding Expeditions preserves selections and omits the event limits block when no category has 2+ events
        fireEvent.click(showExpBtn);
        expect(screen.getByText('Silver Practice Expedition')).toBeInTheDocument();
        const expBody = document.getElementById('ems-vp-expeditions-body')!;
        expect(within(expBody).queryByText(/Optional Event Limit Preferences/i)).not.toBeInTheDocument();
        expect(within(expBody).queryByLabelText(/Max Practice events/i)).not.toBeInTheDocument();
        expect(within(expBody).queryByLabelText(/Max Qualifier events/i)).not.toBeInTheDocument();
        expect(within(expBody).queryByLabelText(/Max Total events overall/i)).not.toBeInTheDocument();
        const silverRowReopened = screen.getByText('Silver Practice Expedition').closest('article')!;
        expect(within(silverRowReopened).getByRole('button', { name: 'Yes' })).toHaveAttribute(
            'aria-pressed',
            'true'
        );
    });

    it('filters events by ?scope=<tag>, shows active scope banner, resets via Show all events, and avoids empty section clutter', async () => {
        window.history.replaceState({}, '', '?scope=Pentland');
        const scopedState = createNewPortalState();
        scopedState.events = [
            {
                ...scopedState.events[0], // Bronze Training Weekend (Pentland Hills)
                scopes: ['pentland'],
            },
            {
                ...scopedState.events[1], // Silver Practice Expedition
                scopes: ['pentland', 'hillwalking'],
            },
            {
                ...scopedState.events[2], // Gold Qualifier Expedition
                scopes: ['lothian'],
            },
        ];

        fetchMock.mockResolvedValueOnce({
            ok: true,
            json: async () => scopedState,
        });

        render(<VolunteerPortalApp />);
        await skipLoggedOutGate();

        await waitFor(() => {
            expect(screen.getByText('Silver Practice Expedition')).toBeInTheDocument();
        });

        // Active scope banner is visible with reset button
        const scopeBanner = screen.getByRole('status');
        expect(scopeBanner).toHaveTextContent(/Filtered to:\s*Pentland/i);
        const resetBtn = within(scopeBanner).getByRole('button', { name: /Show all events/i });

        // Matching events are shown; non-matching ("lothian") is hidden
        expect(screen.getByText('Silver Practice Expedition')).toBeInTheDocument();
        expect(screen.getByText('Bronze Training Weekend')).toBeInTheDocument();
        expect(screen.queryByText('Gold Qualifier Expedition')).not.toBeInTheDocument();

        // Combining with Stage filter = Practice hides Training section completely (no empty section clutter)
        // and renumbers Non-Expedition Roles to step 2.
        fireEvent.change(screen.getByLabelText('Stage'), { target: { value: 'practice' } });
        expect(document.getElementById('ems-vp-training-section')).not.toBeInTheDocument();
        expect(screen.getByRole('heading', { name: '1. Expeditions' })).toBeInTheDocument();
        expect(
            screen.getByRole('heading', { name: /2\. Non-Expedition & Support Roles/i })
        ).toBeInTheDocument();

        // Resetting Stage back to All Stages restores Training section within Pentland scope
        fireEvent.change(screen.getByLabelText('Stage'), { target: { value: 'all' } });
        expect(screen.getByRole('heading', { name: '2. Training' })).toBeInTheDocument();

        // Clicking "Show all events" clears active scope, hides banner, updates URL, and reveals Gold Qualifier
        fireEvent.click(resetBtn);
        expect(screen.queryByText(/Filtered to:/i)).not.toBeInTheDocument();
        expect(screen.getByText('Gold Qualifier Expedition')).toBeInTheDocument();
        expect(window.location.search).not.toContain('scope=');
    });

    it('shows updated permits without generic Other checkboxes and always displays optional notes field', async () => {
        fetchMock.mockResolvedValueOnce({
            ok: true,
            json: async () => createNewPortalState(),
        });
        fetchMock.mockResolvedValueOnce({
            ok: true,
            json: async () => ({
                success: true,
                volunteerId: 99,
                isUpdate: false,
                accountExists: false,
                message: 'Saved.',
            }),
        });

        render(<VolunteerPortalApp />);
        await skipLoggedOutGate();

        // Updated permits are present; generic "Other" and "Other Qualification" are removed
        expect(screen.getByLabelText('Scouts First Response')).toBeInTheDocument();
        expect(screen.getByLabelText('Scouts Full First Aid')).toBeInTheDocument();
        expect(screen.getByLabelText('Other First Aid Qualification')).toBeInTheDocument();
        expect(screen.getByLabelText('DofE Assessor')).toBeInTheDocument();
        expect(screen.getAllByLabelText('Restricted Permit')).toHaveLength(2);
        expect(screen.queryByLabelText(/^Other$/i)).not.toBeInTheDocument();
        expect(screen.queryByLabelText(/^Other Qualification$/i)).not.toBeInTheDocument();

        // Notes field is always visible even with no checkboxes checked
        const notesInput = screen.getByLabelText(/Additional Permit \/ Qualification Notes \(Optional\)/i);
        expect(notesInput).toBeInTheDocument();

        // Fill minimal required fields + select new permit + enter notes without any "Other" checkbox
        fireEvent.change(screen.getByLabelText(/First Name/i), { target: { value: 'Jamie' } });
        fireEvent.change(screen.getByLabelText(/Last Name/i), { target: { value: 'Reid' } });
        fireEvent.change(screen.getByLabelText(/Email Address/i), { target: { value: 'jamie@example.org' } });
        const adultRoleGroup = screen.getByRole('group', {
            name: /Do you currently hold an adult role in Scouts/i,
        });
        fireEvent.click(within(adultRoleGroup).getByLabelText(/^No$/i));
        const pvgGroup = screen.getByRole('group', {
            name: /Do you hold a Scouts PVG/i,
        });
        fireEvent.click(within(pvgGroup).getByLabelText(/^Yes$/i));

        fireEvent.click(screen.getByLabelText('Scouts First Response'));
        fireEvent.click(screen.getByLabelText('DofE Assessor'));
        fireEvent.change(notesInput, { target: { value: 'Valid until 2028' } });

        fireEvent.click(screen.getByRole('button', { name: /Submit Volunteer Availability/i }));

        await waitFor(() => {
            expect(screen.getByText(/Thank You for Volunteering!/i)).toBeInTheDocument();
        });

        const postCall = fetchMock.mock.calls[1];
        const payload = JSON.parse(postCall[1].body as string) as VolunteerSignupPayloadDTO;
        expect(payload.permitsQualifications).toEqual(['scouts_first_response', 'dofe_assessor']);
        expect(payload.permitsOtherDetails).toBe('Valid until 2028');
    });

    it('hides category max-event inputs when fewer than 2 events of that type are listed and omits the limits block when only 1 event is listed overall', async () => {
        const singleEventOnly: VolunteerPortalEventDTO[] = [SAMPLE_EVENTS[1]]; // 1 Practice only

        fetchMock
            .mockResolvedValueOnce({
                ok: true,
                json: async () => createNewPortalState(singleEventOnly),
            })
            .mockResolvedValueOnce({
                ok: true,
                json: async () => ({
                    success: true,
                    volunteerId: 95,
                    isUpdate: false,
                    accountExists: false,
                }),
            });

        render(<VolunteerPortalApp />);
        await skipLoggedOutGate();

        await waitFor(() => {
            expect(screen.getByText('Silver Practice Expedition')).toBeInTheDocument();
        });

        expect(screen.queryByText(/Optional Event Limit Preferences/i)).not.toBeInTheDocument();
        expect(screen.queryByLabelText(/Max Practice events/i)).not.toBeInTheDocument();
        expect(screen.queryByLabelText(/Max Qualifier events/i)).not.toBeInTheDocument();
        expect(screen.queryByLabelText(/Max Total events overall/i)).not.toBeInTheDocument();

        // Submitting with only 1 event listed succeeds cleanly without false limit validation errors
        fireEvent.change(screen.getByLabelText(/First Name/i), { target: { value: 'Alex' } });
        fireEvent.change(screen.getByLabelText(/Last Name/i), { target: { value: 'Kerr' } });
        fireEvent.change(screen.getByLabelText(/Email Address/i), { target: { value: 'alex@example.org' } });
        const adultRoleGroup = screen.getByRole('group', {
            name: /Do you currently hold an adult role in Scouts/i,
        });
        fireEvent.click(within(adultRoleGroup).getByLabelText(/^Yes$/i));
        fireEvent.change(screen.getByLabelText(/Scouts Membership Number/i), { target: { value: '998877' } });

        fireEvent.click(screen.getByRole('button', { name: /Submit Volunteer Availability/i }));

        await waitFor(() => {
            expect(screen.getByText(/Thank You for Volunteering/i)).toBeInTheDocument();
        });
    });

    it('shows Max Practice and Max Total when 2+ practice events and 1 qualifier event are listed, and does not validate hidden caps', async () => {
        const twoPracticeOneQualifier: VolunteerPortalEventDTO[] = [
            SAMPLE_EVENTS[1], // Practice 1
            {
                ...SAMPLE_EVENTS[1],
                id: 202,
                title: 'Silver Practice Expedition 2',
                code: 'PRC-09',
                startDate: '2026-07-04',
                endDate: '2026-07-06',
            },
            SAMPLE_EVENTS[2], // Qualifier 1
        ];

        fetchMock
            .mockResolvedValueOnce({
                ok: true,
                json: async () => ({
                    ...createNewPortalState(twoPracticeOneQualifier),
                    profile: {
                        id: 50,
                        pathway: 'expeditions',
                        firstName: 'Robin',
                        lastName: 'Watt',
                        email: 'robin@example.org',
                        holdsAdultRole: true,
                        scoutsMembershipNumber: '112233',
                        permitsQualifications: [],
                        nonEventRoles: [],
                        maxPracticeEvents: 1,
                        maxQualifierEvents: 1,
                        maxTotalEvents: 2,
                    },
                }),
            })
            .mockResolvedValueOnce({
                ok: true,
                json: async () => ({
                    success: true,
                    volunteerId: 50,
                    isUpdate: true,
                    accountExists: true,
                }),
            });

        render(<VolunteerPortalApp />);
        await skipLoggedOutGate();

        await waitFor(() => {
            expect(screen.getByText('Silver Practice Expedition 2')).toBeInTheDocument();
        });

        expect(screen.getByLabelText(/Max Practice events/i)).toBeInTheDocument();
        expect(screen.getByLabelText(/Max Total events overall/i)).toBeInTheDocument();
        expect(screen.queryByLabelText(/Max Qualifier events/i)).not.toBeInTheDocument();

        // Filtering to Qualifier (1 event) hides the entire Optional Event Limit Preferences block
        fireEvent.change(screen.getByLabelText(/^Stage$/i), { target: { value: 'qualifier' } });
        expect(screen.queryByText(/Optional Event Limit Preferences/i)).not.toBeInTheDocument();
        expect(screen.queryByLabelText(/Max Practice events/i)).not.toBeInTheDocument();
        expect(screen.queryByLabelText(/Max Total events overall/i)).not.toBeInTheDocument();

        // Reset filter and submit
        fireEvent.change(screen.getByLabelText(/^Stage$/i), { target: { value: 'all' } });
        fireEvent.click(screen.getByRole('button', { name: /Submit Volunteer Availability/i }));

        await waitFor(() => {
            expect(screen.getByText(/Volunteer Availability Updated/i)).toBeInTheDocument();
        });
    });

    it('hides the entire Optional Event Limit Preferences block when only 2 training events (or 1 of each type) are listed', async () => {
        const twoTrainingOnly: VolunteerPortalEventDTO[] = [
            SAMPLE_EVENTS[0],
            {
                ...SAMPLE_EVENTS[0],
                id: 302,
                title: 'Silver Training Weekend',
                code: 'TRN-02',
                awardLevel: 'silver',
                startDate: '2026-05-16',
                endDate: '2026-05-17',
            },
        ];

        fetchMock.mockResolvedValueOnce({
            ok: true,
            json: async () => createNewPortalState(twoTrainingOnly),
        });

        render(<VolunteerPortalApp />);
        await skipLoggedOutGate();

        await waitFor(() => {
            expect(screen.getByText('Silver Training Weekend')).toBeInTheDocument();
        });

        expect(screen.queryByText(/Optional Event Limit Preferences/i)).not.toBeInTheDocument();
        expect(screen.queryByLabelText(/Max Total events overall/i)).not.toBeInTheDocument();
        expect(screen.queryByLabelText(/Max Practice events/i)).not.toBeInTheDocument();
        expect(screen.queryByLabelText(/Max Qualifier events/i)).not.toBeInTheDocument();
    });
});
