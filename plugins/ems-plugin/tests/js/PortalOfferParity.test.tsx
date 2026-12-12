import React from 'react';
import { describe, it, expect, vi, beforeEach } from 'vitest';
import { fireEvent, render, screen, waitFor } from '@testing-library/react';
import { PortalApp } from '../../resources/js/portal/index';

function makeOfferPayload() {
    return {
        cohort_id: 0,
        team_post_id: 501,
        expedition_signup_id: 99,
        team_name: 'H-SP1-1',
        dofe_level: 'silver',
        transport_mode: 'hillwalking',
        notification_status: 'notified',
        offer_status: 'pending',
        deadline: { allowed: true, communicated_date: '2026-12-15' },
        stages: [
            {
                expedition_id: 10,
                expedition_name: 'H-SP1 Practice',
                team_post_id: 501,
                team_code: 'H-SP1-1',
                type: 'practice',
                start_date: '2026-06-12',
                end_date: '2026-06-14',
                teammates: [
                    { first_name: 'Alice', last_initial: 'B.', patrol: 'Pentland' },
                ],
            },
        ],
    };
}

describe('PortalOfferParity', () => {
    beforeEach(() => {
        vi.resetAllMocks();
        global.fetch = vi.fn();
    });

    it('keeps offered dates and teammates visible while disabling Accept/Query/Decline buttons with Awaiting parent/carer approval for under-18 Explorers', async () => {
        (window as unknown as { emsPortal: unknown }).emsPortal = {
            root_url: 'https://example.com/wp-json/ems/v1',
            nonce: 'test-nonce',
            login_url: 'https://example.com/wp-login.php',
            user_data: {
                logged_in: true,
                first_name: 'David',
                last_name: 'Strachan',
                email: 'david@example.com',
                access_type: 'member',
                is_admin: false,
            },
        };

        (global.fetch as ReturnType<typeof vi.fn>).mockImplementation((url: string) => {
            if (url.includes('/portal/me')) {
                return Promise.resolve({
                    ok: true,
                    json: async () => ({
                        logged_in: true,
                        is_admin: false,
                        access_type: 'member',
                        display_name: 'David Strachan',
                        profiles: [{ scout_id: 30001, first_name: 'David', last_name: 'Strachan', patrol: 'Falcons', relationship: 'self', label: 'Myself' }],
                    }),
                });
            }
            if (url.includes('/portal/explorer/30001')) {
                return Promise.resolve({
                    ok: true,
                    json: async () => ({
                        explorer: { scout_id: 30001, first_name: 'David', last_name: 'Strachan', first_aid_level: 'none' },
                        signups: [],
                        events: { training: [], practice: [], qualifying: [] },
                        training_checklist: [],
                        team: null,
                        is_under_18: true,
                        actor_role: 'explorer',
                        can_respond_to_offer: false,
                        offers: [makeOfferPayload()],
                    }),
                });
            }
            return Promise.resolve({ ok: true, json: async () => ({}) });
        });

        render(<PortalApp />);

        await waitFor(() => {
            expect(screen.getByText(/Awaiting parent\/carer approval/i)).toBeDefined();
        });

        // Offered dates and teammates remain visible
        expect(screen.getByText(/Alice B\./i)).toBeDefined();
        expect(screen.getByText(/12th–14th June 2026/i)).toBeDefined();

        // Accept / Query / Decline buttons are rendered but disabled
        const acceptBtn = screen.getByRole('button', { name: 'Accept' }) as HTMLButtonElement;
        const queryBtn = screen.getByRole('button', { name: 'Query' }) as HTMLButtonElement;
        const declineBtn = screen.getByRole('button', { name: 'Decline' }) as HTMLButtonElement;
        expect(acceptBtn.disabled).toBe(true);
        expect(queryBtn.disabled).toBe(true);
        expect(declineBtn.disabled).toBe(true);
    });

    it('keeps full offer controls active for Parents/Carers and adult Networkers', async () => {
        (window as unknown as { emsPortal: unknown }).emsPortal = {
            root_url: 'https://example.com/wp-json/ems/v1',
            nonce: 'test-nonce',
            login_url: 'https://example.com/wp-login.php',
            user_data: {
                logged_in: true,
                first_name: 'Alex',
                last_name: 'Smith',
                email: 'alex@example.com',
                access_type: 'member',
                is_admin: false,
            },
        };

        (global.fetch as ReturnType<typeof vi.fn>).mockImplementation((url: string) => {
            if (url.includes('/portal/me')) {
                return Promise.resolve({
                    ok: true,
                    json: async () => ({
                        logged_in: true,
                        is_admin: false,
                        access_type: 'member',
                        display_name: 'Alex Smith',
                        profiles: [{ scout_id: 40001, first_name: 'Alex', last_name: 'Smith', patrol: 'SEEE Network', relationship: 'self', label: 'Myself' }],
                    }),
                });
            }
            if (url.includes('/portal/explorer/40001')) {
                return Promise.resolve({
                    ok: true,
                    json: async () => ({
                        explorer: { scout_id: 40001, first_name: 'Alex', last_name: 'Smith', first_aid_level: 'none' },
                        signups: [],
                        events: { training: [], practice: [], qualifying: [] },
                        training_checklist: [],
                        team: null,
                        is_under_18: false,
                        actor_role: 'networker',
                        can_respond_to_offer: true,
                        offers: [makeOfferPayload()],
                    }),
                });
            }
            return Promise.resolve({ ok: true, json: async () => ({}) });
        });

        render(<PortalApp />);

        await waitFor(() => {
            expect(screen.getByRole('button', { name: 'Accept' })).toBeDefined();
        });

        expect((screen.getByRole('button', { name: 'Accept' }) as HTMLButtonElement).disabled).toBe(false);
        expect((screen.getByRole('button', { name: 'Query' }) as HTMLButtonElement).disabled).toBe(false);
        expect((screen.getByRole('button', { name: 'Decline' }) as HTMLButtonElement).disabled).toBe(false);
        expect(screen.queryByText(/Awaiting parent\/carer approval/i)).toBeNull();

        // Clicking Accept reveals Acceptance Declaration and gates Confirm Acceptance on checkbox
        fireEvent.click(screen.getByRole('button', { name: 'Accept' }));
        expect(screen.getByText('Acceptance Declaration')).toBeDefined();
        const confirmAcceptBtn = screen.getByRole('button', { name: 'Confirm Acceptance' }) as HTMLButtonElement;
        expect(confirmAcceptBtn.disabled).toBe(true);
        fireEvent.click(screen.getByRole('checkbox'));
        expect(confirmAcceptBtn.disabled).toBe(false);

        // Switching to Decline reveals Decline Notice and Confirm Decline
        fireEvent.click(screen.getByRole('button', { name: 'Decline' }));
        expect(screen.getByText('Decline Notice')).toBeDefined();
        expect(screen.getByRole('button', { name: 'Confirm Decline' })).toBeDefined();
    });

    it('renders single-column Volunteer-style event rows in ascending chronological order with per-event Leader in Charge and Online training tab', async () => {
        (window as unknown as { emsPortal: unknown }).emsPortal = {
            root_url: 'https://example.com/wp-json/ems/v1',
            nonce: 'test-nonce',
            login_url: 'https://example.com/wp-login.php',
            user_data: {
                logged_in: true,
                first_name: 'Sarah',
                last_name: 'Parent',
                email: 'sarah@example.com',
                access_type: 'parent',
                is_admin: false,
            },
        };

        (global.fetch as ReturnType<typeof vi.fn>).mockImplementation((url: string) => {
            if (url.includes('/portal/me')) {
                return Promise.resolve({
                    ok: true,
                    json: async () => ({
                        logged_in: true,
                        is_admin: false,
                        access_type: 'parent',
                        display_name: 'Sarah Parent',
                        profiles: [{ scout_id: 50001, first_name: 'Sam', last_name: 'Parent', patrol: 'Eagles', relationship: 'child', label: 'Sam Parent' }],
                    }),
                });
            }
            if (url.includes('/portal/explorer/50001')) {
                return Promise.resolve({
                    ok: true,
                    json: async () => ({
                        explorer: { scout_id: 50001, first_name: 'Sam', last_name: 'Parent', first_aid_level: 'none' },
                        signups: [],
                        events: {
                            training: [
                                {
                                    id: 101,
                                    name: 'Training · H-ST1-1',
                                    start_date: '2027-02-06',
                                    start_time: '09:00',
                                    end_date: '2027-02-06',
                                    location: 'HQ',
                                    required_first_aid_level: 'none',
                                    level: 'silver',
                                    type: 'training',
                                    event_code: 'Training · H-ST1-1',
                                    osm_event_url: null,
                                    leader_in_charge: { name: '', email: '', phone: '' },
                                },
                            ],
                            practice: [
                                {
                                    id: 102,
                                    name: 'H-SP1-2',
                                    start_date: '2027-05-14',
                                    start_time: '18:00',
                                    end_date: '2027-05-16',
                                    location: 'Pentlands',
                                    required_first_aid_level: 'none',
                                    level: 'silver',
                                    type: 'practice',
                                    event_code: 'H-SP1-2',
                                    osm_event_url: null,
                                    leader_in_charge: { name: 'Jane Doe', email: 'jane@sesscouts.org.uk', phone: '' },
                                },
                            ],
                            qualifying: [
                                {
                                    id: 103,
                                    name: 'H-SQ1-2',
                                    start_date: '2027-08-20',
                                    start_time: '08:30',
                                    end_date: '2027-08-22',
                                    location: 'Cairngorms',
                                    required_first_aid_level: 'none',
                                    level: 'silver',
                                    type: 'qualifying',
                                    event_code: 'H-SQ1-2',
                                    osm_event_url: null,
                                    leader_in_charge: { name: 'John Smith', email: '', phone: '' },
                                },
                            ],
                        },
                        training_checklist: [],
                        team: null,
                        actor_role: 'parent',
                        can_respond_to_offer: true,
                        offers: [
                            {
                                cohort_id: 1,
                                team_post_id: 601,
                                expedition_signup_id: 201,
                                team_name: 'H-ST1-1 / H-SP1-2 / H-SQ1-2',
                                dofe_level: 'silver',
                                transport_mode: 'hillwalking',
                                notification_status: 'notified',
                                offer_status: 'pending',
                                deadline: { allowed: true, communicated_date: '2027-01-06' },
                                stages: [
                                    { expedition_id: 103, expedition_name: 'H-SQ1', event_code: 'H-SQ1', team_code: 'H-SQ1-2', type: 'qualifying', start_date: '2027-08-20', end_date: '2027-08-22' },
                                    { expedition_id: 101, expedition_name: 'Training · H-ST1', event_code: 'Training · H-ST1', team_code: 'H-ST1-1', type: 'training', start_date: '2027-02-06', end_date: '2027-02-06' },
                                    { expedition_id: 102, expedition_name: 'H-SP1', event_code: 'H-SP1', team_code: 'H-SP1-2', type: 'practice', start_date: '2027-05-14', end_date: '2027-05-16' },
                                ],
                            },
                        ],
                    }),
                });
            }
            return Promise.resolve({ ok: true, json: async () => ({}) });
        });

        const { container } = render(<PortalApp />);

        expect(await screen.findByText('Pending Response')).toBeDefined();
        expect(screen.getByRole('tab', { name: 'Online training' })).toBeDefined();
        expect(screen.getByText('You can update your response any time up to 6th January 2027.')).toBeDefined();

        const rows = Array.from(container.querySelectorAll('.ems-portal-nested-expeditions .ems-portal-event-row'));
        expect(rows).toHaveLength(3);
        expect(container.querySelectorAll('.ems-portal-event-date-panel')).toHaveLength(3);
        expect(container.querySelectorAll('.ems-portal-event-main')).toHaveLength(3);

        // Stage headline in left column, no duplicate stage pill in right column
        const stageHeadings = Array.from(
            container.querySelectorAll('.ems-portal-event-date-panel .ems-portal-event-stage-heading')
        ).map((el) => el.textContent);
        expect(stageHeadings).toEqual(['Training', 'Practice', 'Qualifier']);
        expect(container.querySelectorAll('.ems-portal-event-main .ems-portal-stage-badge')).toHaveLength(0);

        const dates = Array.from(container.querySelectorAll('.ems-portal-nested-exp-card__dates')).map((el) => el.textContent);
        expect(dates).toEqual(['6th February 2027', '14th–16th May 2027', '20th–22nd August 2027']);

        // Team codes only (expedition codes H-ST1 / H-SP1 / H-SQ1 are not rendered alongside team codes)
        const codes = Array.from(container.querySelectorAll('.ems-portal-nested-exp-card__code')).map((el) => el.textContent);
        expect(codes).toEqual(['H-ST1-1', 'H-SP1-2', 'H-SQ1-2']);
        expect(screen.queryByText('H-SP1')).toBeNull();
        expect(screen.queryByText('H-SQ1')).toBeNull();

        // Per-event Leader in Charge rendering without suppressing To be confirmed
        expect(screen.getByText('To be confirmed')).toBeDefined();
        expect(screen.getByText('Jane Doe')).toBeDefined();
        expect(screen.getByRole('link', { name: 'jane@sesscouts.org.uk' })).toHaveAttribute('href', 'mailto:jane@sesscouts.org.uk');
        expect(screen.getByText('John Smith')).toBeDefined();
    });

    it('renders unified status callout for Query Sent, Declined, Accepted with waiver, and post-deadline locked notice', async () => {
        (window as unknown as { emsPortal: unknown }).emsPortal = {
            root_url: 'https://example.com/wp-json/ems/v1',
            nonce: 'test-nonce',
            login_url: 'https://example.com/wp-login.php',
            user_data: {
                logged_in: true,
                first_name: 'Sarah',
                last_name: 'Parent',
                email: 'sarah@example.com',
                access_type: 'parent',
                is_admin: false,
            },
        };

        (global.fetch as ReturnType<typeof vi.fn>).mockImplementation((url: string) => {
            if (url.includes('/portal/me')) {
                return Promise.resolve({
                    ok: true,
                    json: async () => ({
                        logged_in: true,
                        is_admin: false,
                        access_type: 'parent',
                        display_name: 'Sarah Parent',
                        profiles: [{ scout_id: 50002, first_name: 'Sam', last_name: 'Parent', patrol: 'Eagles', relationship: 'child', label: 'Sam Parent' }],
                    }),
                });
            }
            if (url.includes('/portal/explorer/50002')) {
                return Promise.resolve({
                    ok: true,
                    json: async () => ({
                        explorer: { scout_id: 50002, first_name: 'Sam', last_name: 'Parent', first_aid_level: 'none' },
                        signups: [],
                        events: { training: [], practice: [], qualifying: [] },
                        training_checklist: [],
                        team: null,
                        actor_role: 'parent',
                        can_respond_to_offer: true,
                        offers: [
                            {
                                cohort_id: 1,
                                team_post_id: 701,
                                expedition_signup_id: 301,
                                team_name: 'Team Query',
                                dofe_level: 'silver',
                                transport_mode: 'hillwalking',
                                offer_status: 'queried',
                                offer_query_message: 'Can we swap dates?',
                                deadline: { allowed: true, communicated_date: '2027-01-06' },
                                stages: [],
                            },
                            {
                                cohort_id: 1,
                                team_post_id: 702,
                                expedition_signup_id: 302,
                                team_name: 'Team Declined',
                                dofe_level: 'silver',
                                transport_mode: 'hillwalking',
                                offer_status: 'declined',
                                deadline: { allowed: true, communicated_date: '2027-01-06' },
                                stages: [],
                            },
                            {
                                cohort_id: 1,
                                team_post_id: 703,
                                expedition_signup_id: 303,
                                team_name: 'Team Locked',
                                dofe_level: 'gold',
                                transport_mode: 'hillwalking',
                                offer_status: 'accepted',
                                offer_acceptance_declaration: 'Custom waiver: I agree to all expedition rules.',
                                deadline: { allowed: false, communicated_date: '2027-01-06', effective_hard_cutoff: '2027-01-10' },
                                stages: [],
                            },
                        ],
                    }),
                });
            }
            return Promise.resolve({ ok: true, json: async () => ({}) });
        });

        const { container } = render(<PortalApp />);

        expect(await screen.findByText('Query Sent to Expedition Team')).toBeDefined();
        expect(screen.getByText('Offer Declined')).toBeDefined();
        expect(screen.getByText('Offer Accepted')).toBeDefined();
        expect(container.querySelectorAll('.ems-offer-status-callout--open')).toHaveLength(0);

        const declToggle = screen.getByRole('button', { name: /Agreed Acceptance Declaration/i });
        expect(declToggle).toHaveAttribute('aria-expanded', 'false');
        expect(screen.queryByText('Custom waiver: I agree to all expedition rules.')).toBeNull();
        fireEvent.click(declToggle);
        expect(declToggle).toHaveAttribute('aria-expanded', 'true');
        expect(screen.getByText('Custom waiver: I agree to all expedition rules.')).toBeDefined();

        expect(screen.getByText(/The response deadline \(6th January 2027\) has passed and changes are now locked/i)).toBeDefined();
        expect(screen.getByRole('link', { name: 'expeditions@sesscouts.org.uk' })).toHaveAttribute(
            'href',
            'mailto:expeditions@sesscouts.org.uk'
        );
    });

    it('disables offer response controls when an Admin previews an Explorer in Admin Portal Preview', async () => {
        sessionStorage.setItem(
            'ems_portal_preview_target',
            JSON.stringify({ type: 'explorer', scout_id: 60001, label: 'Test Explorer' })
        );
        (window as unknown as { emsPortal: unknown }).emsPortal = {
            root_url: 'https://example.com/wp-json/ems/v1',
            nonce: 'test-nonce',
            login_url: 'https://example.com/wp-login.php',
            user_data: {
                logged_in: true,
                first_name: 'Admin',
                last_name: 'User',
                email: 'admin@example.com',
                access_type: 'local',
                is_admin: true,
            },
        };

        (global.fetch as ReturnType<typeof vi.fn>).mockImplementation((url: string) => {
            if (url.includes('/portal/me')) {
                return Promise.resolve({
                    ok: true,
                    json: async () => ({
                        logged_in: true,
                        is_admin: true,
                        is_preview: true,
                        access_type: 'member',
                        display_name: 'Test Explorer',
                        profiles: [{ scout_id: 60001, first_name: 'Test', last_name: 'Explorer', patrol: 'Falcons', relationship: 'self', label: 'Myself' }],
                        preview_target: { type: 'explorer', scout_id: 60001, label: 'Test Explorer' },
                    }),
                });
            }
            if (url.includes('/portal/admin/preview-targets')) {
                return Promise.resolve({
                    ok: true,
                    json: async () => ({ parents: [], members: [], explorers: [] }),
                });
            }
            if (url.includes('/portal/explorer/60001')) {
                return Promise.resolve({
                    ok: true,
                    json: async () => ({
                        explorer: { scout_id: 60001, first_name: 'Test', last_name: 'Explorer', first_aid_level: 'none' },
                        signups: [],
                        events: { training: [], practice: [], qualifying: [] },
                        training_checklist: [],
                        team: null,
                        is_under_18: true,
                        actor_role: 'explorer',
                        can_respond_to_offer: false,
                        offers: [makeOfferPayload()],
                    }),
                });
            }
            return Promise.resolve({ ok: true, json: async () => ({}) });
        });

        render(<PortalApp />);

        expect(await screen.findByText(/Awaiting parent\/carer approval/i)).toBeDefined();
        expect(global.fetch).toHaveBeenCalledWith(
            expect.stringContaining('/portal/explorer/60001?preview_access_type=member'),
            expect.any(Object)
        );
        expect((screen.getByRole('button', { name: 'Accept' }) as HTMLButtonElement).disabled).toBe(true);
        expect((screen.getByRole('button', { name: 'Query' }) as HTMLButtonElement).disabled).toBe(true);
        expect((screen.getByRole('button', { name: 'Decline' }) as HTMLButtonElement).disabled).toBe(true);
        sessionStorage.clear();
    });
});
