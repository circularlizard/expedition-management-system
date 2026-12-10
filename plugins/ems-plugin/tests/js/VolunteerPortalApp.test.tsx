import React from 'react';
import { describe, it, expect, vi, beforeEach, afterEach } from 'vitest';
import { render, screen, fireEvent, waitFor, within } from '@testing-library/react';
import type {
    VolunteerPortalEventDTO,
    VolunteerPortalStateDTO,
    VolunteerSignupPayloadDTO,
} from '@seee/contracts';
import { VolunteerPortalApp } from '../../resources/js/volunteer-portal/VolunteerPortalApp';
import { CANONICAL_PERMIT_OPTIONS } from '../../resources/js/volunteer-portal/constants';

const SAMPLE_EVENTS: VolunteerPortalEventDTO[] = [
    {
        id: 101,
        title: 'Bronze Training Weekend',
        code: 'TRN-01',
        stage: 'training',
        awardLevel: 'Bronze',
        transportMode: 'Foot',
        startDate: '2026-05-02',
        endDate: '2026-05-03',
        location: 'Pentland Hills',
        details: 'Navigation and campcraft training.',
    },
    {
        id: 102,
        title: 'Silver Practice Expedition',
        code: 'PRC-02',
        stage: 'practice',
        awardLevel: 'Silver',
        transportMode: 'Cycle',
        startDate: '2026-06-13',
        endDate: '2026-06-15',
        location: 'Lammermuirs',
        details: 'Cycle practice expedition.',
    },
    {
        id: 103,
        title: 'Gold Qualifier Expedition',
        code: 'QLF-03',
        stage: 'qualifier',
        awardLevel: 'Gold',
        transportMode: 'Foot',
        startDate: '2026-07-10',
        endDate: '2026-07-13',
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

describe('VolunteerPortalApp', () => {
    const fetchMock = vi.fn();

    beforeEach(() => {
        fetchMock.mockReset();
        vi.stubGlobal('fetch', fetchMock);
    });

    afterEach(() => {
        vi.unstubAllGlobals();
    });

    it('handles dual-pathway flow: non_event skips matrix and shows external role links, expeditions & both show matrix', async () => {
        fetchMock.mockResolvedValueOnce({
            ok: true,
            json: async () => createNewPortalState(),
        });

        render(<VolunteerPortalApp />);

        await waitFor(() => {
            expect(screen.getByText('Bronze Training Weekend')).toBeInTheDocument();
        });

        // External role description links open in new tab safely
        const roleLinks = screen.getAllByRole('link', { name: /Read role description/i });
        expect(roleLinks.length).toBeGreaterThanOrEqual(2);
        roleLinks.forEach((link) => {
            expect(link).toHaveAttribute('target', '_blank');
            expect(link).toHaveAttribute('rel', 'noopener noreferrer');
        });

        // Default pathway is expeditions -> matrix visible
        expect(screen.getByText('Expedition Weekend Availability')).toBeInTheDocument();

        // Switch to non_event -> matrix hidden
        fireEvent.click(screen.getByLabelText(/Non-Event \/ Support Roles Only/i));
        expect(screen.queryByText('Expedition Weekend Availability')).not.toBeInTheDocument();
        expect(screen.queryByText('Bronze Training Weekend')).not.toBeInTheDocument();

        // Switch to both -> matrix visible again
        fireEvent.click(screen.getByLabelText(/^Both/i));
        expect(screen.getByText('Expedition Weekend Availability')).toBeInTheDocument();
        expect(screen.getByText('Bronze Training Weekend')).toBeInTheDocument();
    });

    it('submits non_event pathway without availability entries', async () => {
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

        await waitFor(() => {
            expect(screen.getByText('Kit & Logistics Support')).toBeInTheDocument();
        });

        fireEvent.click(screen.getByLabelText(/Non-Event \/ Support Roles Only/i));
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

        // Selecting Other permit reveals free-text notes input
        expect(screen.queryByLabelText(/Other Permit \/ Qualification Details/i)).not.toBeInTheDocument();
        fireEvent.click(screen.getByLabelText('Other'));
        expect(screen.getByLabelText(/Other Permit \/ Qualification Details/i)).toBeInTheDocument();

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

    it('filters Doodle matrix, marks only remaining visible as No, toggles Full/Partial, and clears partial notes on No', async () => {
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

        await waitFor(() => {
            expect(screen.getByText('Bronze Training Weekend')).toBeInTheDocument();
        });

        // Mark Bronze Training Weekend as Yes -> Partial with notes
        const bronzeRow = screen.getByText('Bronze Training Weekend').closest('article')!;
        fireEvent.click(within(bronzeRow).getByRole('button', { name: 'Yes' }));
        fireEvent.click(within(bronzeRow).getByRole('button', { name: 'Partial' }));
        fireEvent.change(within(bronzeRow).getByLabelText(/Partial \/ Non-Overnight Attendance Notes/i), {
            target: { value: 'Saturday day only' },
        });

        // Mark Silver Practice Expedition as If Needed -> Partial with notes, then switch to No (clears notes)
        const silverRow = screen.getByText('Silver Practice Expedition').closest('article')!;
        fireEvent.click(within(silverRow).getByRole('button', { name: 'If Needed' }));
        fireEvent.click(within(silverRow).getByRole('button', { name: 'Partial' }));
        fireEvent.change(within(silverRow).getByLabelText(/Partial \/ Non-Overnight Attendance Notes/i), {
            target: { value: 'Sunday morning only' },
        });
        fireEvent.click(within(silverRow).getByRole('button', { name: 'No' }));
        expect(
            within(silverRow).queryByLabelText(/Partial \/ Non-Overnight Attendance Notes/i)
        ).not.toBeInTheDocument();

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

        // Reset filter to All Stages and verify Bronze is still Yes with its partial note
        fireEvent.change(screen.getByLabelText('Stage'), { target: { value: 'all' } });
        const bronzeRowAfter = screen.getByText('Bronze Training Weekend').closest('article')!;
        expect(within(bronzeRowAfter).getByRole('button', { name: 'Yes' })).toHaveAttribute(
            'aria-pressed',
            'true'
        );
        expect(
            within(bronzeRowAfter).getByLabelText(/Partial \/ Non-Overnight Attendance Notes/i)
        ).toHaveValue('Saturday day only');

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
            partialNotes: '',
        });
        const bronzeEntry = payload.availability.find((a) => a.expeditionPostId === 101);
        expect(bronzeEntry).toEqual({
            expeditionPostId: 101,
            status: 'yes',
            attendanceScope: 'partial',
            partialNotes: 'Saturday day only',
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
            expect(screen.getByText(/Welcome back, Morgan Blair/i)).toBeInTheDocument();
        });

        // Mismatched email warning
        expect(screen.getByText(/Separate Account Notice/i)).toBeInTheDocument();

        // Event details shown for Yes event, not for No event
        expect(screen.getByText('Bronze Training Weekend')).toBeInTheDocument();
        expect(screen.getByText('Navigation and campcraft training.')).toBeInTheDocument();
        expect(screen.getByText(/Arriving Saturday morning/i)).toBeInTheDocument();
        expect(screen.queryByText('Silver Practice Expedition')).not.toBeInTheDocument();

        // Can switch into edit mode
        fireEvent.click(screen.getByRole('button', { name: /Edit & Update Availability/i }));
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
});
