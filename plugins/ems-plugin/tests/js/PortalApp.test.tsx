import React from 'react';
import { describe, it, expect, vi, beforeEach } from 'vitest';
import { render, screen, fireEvent, waitFor } from '@testing-library/react';
import { PortalApp } from '../../resources/js/portal/index';

const mockConfig = {
    root_url: 'https://example.com/wp-json/ems/v1',
    nonce: 'test-nonce',
    user_data: {
        logged_in: true,
        first_name: 'Sarah',
        last_name: 'Strachan',
        email: 'sarah@example.com',
        access_type: 'parent'
    },
    login_url: 'https://example.com/wp-login.php'
};

declare global {
    interface Window {
        emsPortal?: any;
    }
}

global.window.emsPortal = mockConfig;

describe('PortalApp', () => {
    beforeEach(() => {
        vi.resetAllMocks();
        global.fetch = vi.fn();
        global.window.emsPortal = {
            root_url: 'https://example.com/wp-json/ems/v1',
            nonce: 'test-nonce',
            user_data: {
                logged_in: true,
                first_name: 'Sarah',
                last_name: 'Strachan',
                email: 'sarah@example.com',
                access_type: 'parent',
                is_admin: false
            },
            login_url: 'https://example.com/wp-login.php'
        };
    });

    it('renders login prompt when not logged in', async () => {
        const loggedOutConfig = {
            ...mockConfig,
            user_data: { logged_in: false, first_name: '', last_name: '', email: '', access_type: '' }
        };
        global.window.emsPortal = loggedOutConfig;

        render(<PortalApp />);

        expect(screen.getByText('Log In via Online Scout Manager')).toBeDefined();
    });

    it('fetches portal data and renders child profiles for parents', async () => {
        global.window.emsPortal = mockConfig;

        (global.fetch as any).mockResolvedValueOnce({
            ok: true,
            json: async () => ({
                logged_in: true,
                access_type: 'parent',
                display_name: 'Sarah Strachan',
                profiles: [
                    { scout_id: 30001, first_name: 'David', last_name: 'Strachan', patrol: 'Falcons' },
                    { scout_id: 30002, first_name: 'James', 'last_name': 'Strachan', patrol: 'Kestrels' }
                ]
            })
        });

        // Mock detail fetch for first child (David)
        (global.fetch as any).mockResolvedValueOnce({
            ok: true,
            json: async () => ({
                explorer: { scout_id: 30001, first_name: 'David', last_name: 'Strachan' },
                signups: [
                    { id: 1, dofe_level: 'silver', signup_status: 'allocated', payment_status: 'reconciled', created_at: '2026-06-13T20:00:00Z', type: 'participant' }
                ],
                events: { training: [], practice: [], qualifying: [] },
                training_checklist: [],
                team: null
            })
        });

        render(<PortalApp />);

        await waitFor(() => {
            expect(screen.getByText('David Strachan')).toBeDefined();
            expect(screen.getByText('James Strachan')).toBeDefined();
        });
    });

    it('does NOT render admin preview bar for regular parent users', async () => {
        sessionStorage.clear();
        global.window.emsPortal = {
            ...mockConfig,
            user_data: {
                logged_in: true,
                first_name: 'Sarah',
                last_name: 'Strachan',
                email: 'sarah@example.com',
                access_type: 'parent',
                is_admin: false
            }
        };

        (global.fetch as any).mockImplementation((url: string) => {
            if (url.includes('/portal/me')) {
                return Promise.resolve({
                    ok: true,
                    json: async () => ({
                        logged_in: true,
                        is_admin: false,
                        access_type: 'parent',
                        display_name: 'Sarah Strachan',
                        profiles: [
                            { scout_id: 30001, first_name: 'David', last_name: 'Strachan', patrol: 'Falcons' },
                            { scout_id: 30002, first_name: 'James', last_name: 'Strachan', patrol: 'Kestrels' }
                        ]
                    })
                });
            }
            if (url.includes('/portal/explorer/')) {
                return Promise.resolve({
                    ok: true,
                    json: async () => ({
                        explorer: { scout_id: 30001, first_name: 'David', last_name: 'Strachan' },
                        signups: [],
                        events: { training: [], practice: [], qualifying: [] },
                        training_checklist: [],
                        team: null
                    })
                });
            }
            return Promise.reject(new Error(`Unexpected fetch: ${url}`));
        });

        render(<PortalApp />);

        await waitFor(() => {
            expect(screen.getByText('David Strachan')).toBeDefined();
        });

        // Ensure NO admin preview bar exists in DOM
        expect(screen.queryByText(/ADMIN PREVIEW/i)).toBeNull();
        expect(screen.queryByRole('region', { name: /Admin Portal Preview/i })).toBeNull();
    });

    it('does NOT render admin preview bar for regular explorer users', async () => {
        sessionStorage.clear();
        global.window.emsPortal = {
            ...mockConfig,
            user_data: {
                logged_in: true,
                first_name: 'David',
                last_name: 'Strachan',
                email: 'david@example.com',
                access_type: 'member',
                is_admin: false
            }
        };

        (global.fetch as any).mockImplementation((url: string) => {
            if (url.includes('/portal/me')) {
                return Promise.resolve({
                    ok: true,
                    json: async () => ({
                        logged_in: true,
                        is_admin: false,
                        access_type: 'member',
                        display_name: 'David Strachan',
                        profiles: [
                            { scout_id: 30001, first_name: 'David', last_name: 'Strachan', patrol: 'Falcons' }
                        ]
                    })
                });
            }
            if (url.includes('/portal/explorer/')) {
                return Promise.resolve({
                    ok: true,
                    json: async () => ({
                        explorer: { scout_id: 30001, first_name: 'David', last_name: 'Strachan' },
                        signups: [],
                        events: { training: [], practice: [], qualifying: [] },
                        training_checklist: [],
                        team: null
                    })
                });
            }
            return Promise.reject(new Error(`Unexpected fetch: ${url}`));
        });

        render(<PortalApp />);

        await waitFor(() => {
            expect(screen.getByText(/David\s+Strachan/i)).toBeDefined();
        });

        // Ensure NO admin preview bar exists in DOM
        expect(screen.queryByText(/ADMIN PREVIEW/i)).toBeNull();
        expect(screen.queryByRole('region', { name: /Admin Portal Preview/i })).toBeNull();
    });

    it('renders admin preview bar and prompt for administrator without target', async () => {
        sessionStorage.clear();
        global.window.emsPortal = {
            ...mockConfig,
            user_data: {
                logged_in: true,
                first_name: 'Admin',
                last_name: 'User',
                email: 'admin@example.com',
                access_type: 'local',
                is_admin: true
            }
        };

        (global.fetch as any).mockImplementation((url: string) => {
            if (url.includes('/portal/me')) {
                return Promise.resolve({
                    ok: true,
                    json: async () => ({
                        logged_in: true,
                        is_admin: true,
                        access_type: 'local',
                        display_name: 'Admin User',
                        profiles: []
                    })
                });
            }
            if (url.includes('/portal/admin/preview-targets')) {
                return Promise.resolve({
                    ok: true,
                    json: async () => ({
                        parents: [
                            { id: 50, name: 'Sarah Strachan', email: 'sarah@example.com', description: 'Children: David', scout_ids: [30001] }
                        ],
                        members: [],
                        explorers: [
                            { scout_id: 30001, first_name: 'David', last_name: 'Strachan', patrol: 'Falcons' }
                        ]
                    })
                });
            }
            return Promise.reject(new Error(`Unexpected fetch: ${url}`));
        });

        render(<PortalApp />);

        await waitFor(() => {
            expect(screen.getByText(/ADMIN PREVIEW/i)).toBeDefined();
            expect(screen.getByText('Administrator Portal Preview')).toBeDefined();
            expect(screen.getByRole('combobox', { name: /Select preview persona/i })).toBeDefined();
        });
    });

    it('allows administrator to select a parent and preview their portal experience', async () => {
        sessionStorage.clear();
        global.window.emsPortal = {
            ...mockConfig,
            user_data: {
                logged_in: true,
                first_name: 'Admin',
                last_name: 'User',
                email: 'admin@example.com',
                access_type: 'local',
                is_admin: true
            }
        };

        (global.fetch as any).mockImplementation((url: string) => {
            if (url.includes('/portal/admin/preview-targets')) {
                return Promise.resolve({
                    ok: true,
                    json: async () => ({
                        parents: [
                            { id: 50, name: 'Sarah Strachan', email: 'sarah@example.com', description: 'Children: David', scout_ids: [30001] }
                        ],
                        members: [],
                        explorers: []
                    })
                });
            }
            if (url.includes('preview_user_id=50')) {
                return Promise.resolve({
                    ok: true,
                    json: async () => ({
                        logged_in: true,
                        is_admin: true,
                        is_preview: true,
                        access_type: 'parent',
                        display_name: 'Sarah Strachan',
                        profiles: [
                            { scout_id: 30001, first_name: 'David', last_name: 'Strachan', patrol: 'Falcons' }
                        ]
                    })
                });
            }
            if (url.includes('/portal/me')) {
                return Promise.resolve({
                    ok: true,
                    json: async () => ({
                        logged_in: true,
                        is_admin: true,
                        access_type: 'local',
                        display_name: 'Admin User',
                        profiles: []
                    })
                });
            }
            if (url.includes('/portal/explorer/30001')) {
                return Promise.resolve({
                    ok: true,
                    json: async () => ({
                        explorer: { scout_id: 30001, first_name: 'David', last_name: 'Strachan' },
                        signups: [
                            { id: 1, dofe_level: 'silver', signup_status: 'allocated', payment_status: 'reconciled', created_at: '2026-06-13T20:00:00Z', type: 'participant' }
                        ],
                        events: { training: [], practice: [], qualifying: [] },
                        training_checklist: [],
                        team: null
                    })
                });
            }
            return Promise.reject(new Error(`Unexpected fetch: ${url}`));
        });

        render(<PortalApp />);

        await waitFor(() => {
            expect(screen.getByRole('combobox', { name: /Select preview persona/i })).toBeDefined();
        });

        const select = screen.getByRole('combobox', { name: /Select preview persona/i });
        fireEvent.change(select, { target: { value: 'user:50:parent' } });

        await waitFor(
            () => {
                expect(screen.getByText(/David\s+Strachan/i)).toBeDefined();
                expect(screen.getByText('Exit Preview')).toBeDefined();
            },
            { timeout: 5000 }
        );
    }, 15000);

    it('allows administrator to select an explorer and exit preview', async () => {
        sessionStorage.clear();
        global.window.emsPortal = {
            ...mockConfig,
            user_data: {
                logged_in: true,
                first_name: 'Admin',
                last_name: 'User',
                email: 'admin@example.com',
                access_type: 'local',
                is_admin: true
            }
        };

        (global.fetch as any).mockImplementation((url: string) => {
            if (url.includes('/portal/admin/preview-targets')) {
                return Promise.resolve({
                    ok: true,
                    json: async () => ({
                        parents: [],
                        members: [],
                        explorers: [
                            { scout_id: 30002, first_name: 'James', last_name: 'Strachan', patrol: 'Kestrels' }
                        ]
                    })
                });
            }
            if (url.includes('preview_scout_id=30002')) {
                return Promise.resolve({
                    ok: true,
                    json: async () => ({
                        logged_in: true,
                        is_admin: true,
                        is_preview: true,
                        access_type: 'member',
                        display_name: 'James Strachan',
                        profiles: [
                            { scout_id: 30002, first_name: 'James', last_name: 'Strachan', patrol: 'Kestrels' }
                        ]
                    })
                });
            }
            if (url.includes('/portal/me')) {
                return Promise.resolve({
                    ok: true,
                    json: async () => ({
                        logged_in: true,
                        is_admin: true,
                        access_type: 'local',
                        display_name: 'Admin User',
                        profiles: []
                    })
                });
            }
            if (url.includes('/portal/explorer/30002')) {
                return Promise.resolve({
                    ok: true,
                    json: async () => ({
                        explorer: { scout_id: 30002, first_name: 'James', last_name: 'Strachan' },
                        signups: [],
                        events: { training: [], practice: [], qualifying: [] },
                        training_checklist: [],
                        team: null
                    })
                });
            }
            return Promise.reject(new Error(`Unexpected fetch: ${url}`));
        });

        render(<PortalApp />);

        await waitFor(() => {
            expect(screen.getByRole('combobox', { name: /Select preview persona/i })).toBeDefined();
        });

        const select = screen.getByRole('combobox', { name: /Select preview persona/i });
        fireEvent.change(select, { target: { value: 'explorer:30002:member' } });

        await waitFor(() => {
            expect(screen.getByText(/James\s+Strachan/i)).toBeDefined();
            expect(screen.getByText('Exit Preview')).toBeDefined();
        });

        // Click Exit Preview
        fireEvent.click(screen.getByText('Exit Preview'));

        await waitFor(() => {
            expect(screen.getByText('Administrator Portal Preview')).toBeDefined();
            expect(screen.queryByText('Exit Preview')).toBeNull();
        });
    });

    it('renders Scouts Scotland 4-tab navigation, unified offer card with collapsed query box, and deduplicated event details', async () => {
        sessionStorage.clear();
        global.window.emsPortal = {
            ...mockConfig,
            user_data: {
                logged_in: true,
                first_name: 'Jane',
                last_name: 'Strachan',
                email: 'jane@example.com',
                access_type: 'parent',
                is_admin: false,
            },
        };

        (global.fetch as any).mockImplementation((url: string) => {
            if (url.includes('/portal/me')) {
                return Promise.resolve({
                    ok: true,
                    json: async () => ({
                        logged_in: true,
                        is_admin: false,
                        access_type: 'parent',
                        display_name: 'Jane Strachan',
                        profiles: [{ scout_id: 30001, first_name: 'David', last_name: 'Strachan', patrol: 'Falcons', relationship: 'child', label: 'David Strachan' }],
                    }),
                });
            }
            if (url.includes('/portal/explorer/30001')) {
                return Promise.resolve({
                    ok: true,
                    json: async () => ({
                        explorer: { scout_id: 30001, first_name: 'David', last_name: 'Strachan', first_aid_level: 'none' },
                        signups: [],
                        events: {
                            training: [],
                            practice: [
                                {
                                    id: 101,
                                    name: 'H-SP2',
                                    event_code: 'H-SP2',
                                    start_date: '2027-06-04',
                                    end_date: '2027-06-06',
                                    location: '',
                                    required_first_aid_level: 'first_response',
                                    whatsapp_explorers: null,
                                    whatsapp_parents: null,
                                    level: 'silver',
                                    type: 'practice',
                                    osm_event_url: null,
                                    leader_in_charge: { name: 'Jane Doe', email: 'jane@example.com', phone: '' },
                                },
                            ],
                            qualifying: [],
                        },
                        training_checklist: [],
                        team: {
                            team_code: 'H-SP2-1',
                            route_status: 'draft',
                            whatsapp_link: null,
                            teammates: [{ first_name: 'Alice', last_initial: 'M', patrol: 'Eagles' }],
                        },
                        offers: [
                            {
                                cohort_id: 11,
                                expedition_signup_id: 501,
                                team_name: 'Team 1',
                                dofe_level: 'silver',
                                transport_mode: 'foot',
                                offer_status: 'pending',
                                deadline: {
                                    allowed: true,
                                    communicated_date: '2026-12-15',
                                    effective_hard_cutoff: '2026-12-31',
                                },
                                stages: [
                                    {
                                        expedition_id: 101,
                                        expedition_name: 'H-SP2',
                                        type: 'practice',
                                        start_date: '2027-06-04',
                                        end_date: '2027-06-06',
                                    },
                                ],
                            },
                        ],
                    }),
                });
            }
            return Promise.reject(new Error(`Unexpected fetch: ${url}`));
        });

        render(<PortalApp />);

        // 4-tab navigation & default My Expeditions view
        const tablist = await screen.findByRole('tablist', { name: 'Participant Portal Navigation' });
        expect(tablist.className).toContain('ems-portal-tabs');
        expect(screen.getByRole('tab', { name: 'My Expeditions' })).toHaveAttribute('aria-selected', 'true');
        expect(screen.getByRole('tab', { name: 'Online training' })).toBeDefined();
        expect(screen.getByRole('tab', { name: 'Route Planner' })).toBeDefined();
        expect(screen.getByRole('tab', { name: 'My Sign-ups' })).toBeDefined();

        // Unified Team & Place Offer Card with clean <Level> <Mode> heading and no duplicate Offer Sent / Respond by pills or repeated Team codes
        expect(screen.getByRole('heading', { name: 'Silver Hillwalking' })).toBeDefined();
        expect(screen.queryByText('Team 1 · Silver · Hillwalking')).toBeNull();
        expect(screen.queryByText(/Team:/i)).toBeNull();
        expect(screen.queryByText('Offer Sent')).toBeNull();
        expect(screen.queryByText(/Respond by/i)).toBeNull();
        expect(screen.getByText('You can update your response any time up to 15th December 2026.')).toBeDefined();
        expect(screen.getByText('Eagles')).toBeDefined();
        expect(screen.getByText('Alice M')).toBeDefined();
        expect(screen.getByText('H-SP2')).toBeDefined();
        expect(screen.getByText('4th–6th June 2027')).toBeDefined();
        expect(screen.getByText(/Mode: Hillwalking · Leader in Charge:/)).toBeDefined();
        expect(screen.getByText('Jane Doe')).toBeDefined();
        expect(screen.queryByText(/WhatsApp Groups & QR Codes/i)).toBeNull();

        // Query textarea collapsed by default, expands on click
        expect(screen.queryByPlaceholderText(/Please describe your question/i)).toBeNull();
        fireEvent.click(screen.getByRole('button', { name: 'Query' }));
        expect(screen.getByText(/If you cannot make the proposed dates/i)).toBeDefined();
        expect(screen.getByText('expeditions@sesscouts.org.uk')).toBeDefined();
        const textarea = screen.getByPlaceholderText(/Please describe your question/i) as HTMLTextAreaElement;
        expect(textarea).toBeDefined();
        expect(textarea.maxLength).toBe(1000);
        expect(screen.getByText('0 / 1000 characters')).toBeDefined();
        fireEvent.change(textarea, { target: { value: 'Hello' } });
        expect(screen.getByText('5 / 1000 characters')).toBeDefined();
        expect(screen.getByRole('button', { name: 'Submit Query' })).toBeDefined();
    });

    it('hides offer accept/decline buttons for explorers and shows read-only pending notice', async () => {
        global.window.emsPortal = {
            ...mockConfig,
            user_data: {
                logged_in: true,
                first_name: 'David',
                last_name: 'Strachan',
                email: 'david@example.com',
                access_type: 'member',
                is_admin: false,
            },
        };

        (global.fetch as any).mockImplementation((url: string) => {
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
                        offers: [
                            {
                                cohort_id: 0,
                                team_post_id: 501,
                                expedition_signup_id: 99,
                                cohort_name: 'Team 1',
                                dofe_level: 'Silver',
                                transport_mode: 'Hillwalking',
                                notification_status: 'notified',
                                offer_status: 'pending',
                                deadline: { allowed: true, communicated_date: '2026-12-15' },
                                stages: [],
                            },
                        ],
                    }),
                });
            }
            return Promise.resolve({ ok: true, json: async () => ({}) });
        }) as unknown as typeof fetch;

        render(<PortalApp />);

        await waitFor(() => {
            expect(screen.getByText(/Awaiting parent\/carer approval/i)).toBeDefined();
        });
        expect((screen.getByRole('button', { name: 'Accept' }) as HTMLButtonElement).disabled).toBe(true);
        expect((screen.getByRole('button', { name: 'Query' }) as HTMLButtonElement).disabled).toBe(true);
        expect((screen.getByRole('button', { name: 'Decline' }) as HTMLButtonElement).disabled).toBe(true);
    });

    it('renders child selector as buttons with obvious active highlight and switches child on click', async () => {
        global.window.emsPortal = {
            ...mockConfig,
            user_data: {
                logged_in: true,
                first_name: 'Jane',
                last_name: 'Strachan',
                email: 'jane@example.com',
                access_type: 'parent',
                is_admin: false,
            },
        };

        (global.fetch as any).mockImplementation((url: string) => {
            if (url.includes('/portal/me')) {
                return Promise.resolve({
                    ok: true,
                    json: async () => ({
                        logged_in: true,
                        is_admin: false,
                        access_type: 'parent',
                        display_name: 'Jane Strachan',
                        profiles: [
                            { scout_id: 1001, first_name: 'Alice', last_name: 'Strachan', patrol: 'Falcons', relationship: 'child', label: 'Alice Strachan' },
                            { scout_id: 1002, first_name: 'Ben', last_name: 'Strachan', patrol: 'Eagles', relationship: 'child', label: 'Ben Strachan' },
                        ],
                    }),
                });
            }
            if (url.includes('/portal/explorer/1001')) {
                return Promise.resolve({
                    ok: true,
                    json: async () => ({
                        explorer: { scout_id: 1001, first_name: 'Alice', last_name: 'Strachan', first_aid_level: 'none' },
                        signups: [],
                        events: { training: [], practice: [], qualifying: [] },
                        offers: [],
                    }),
                });
            }
            if (url.includes('/portal/explorer/1002')) {
                return Promise.resolve({
                    ok: true,
                    json: async () => ({
                        explorer: { scout_id: 1002, first_name: 'Ben', last_name: 'Strachan', first_aid_level: 'none' },
                        signups: [],
                        events: { training: [], practice: [], qualifying: [] },
                        offers: [],
                    }),
                });
            }
            return Promise.resolve({ ok: true, json: async () => ({}) });
        }) as unknown as typeof fetch;

        render(<PortalApp />);

        const aliceBtn = await screen.findByRole('button', { name: 'Alice Strachan' });
        const benBtn = screen.getByRole('button', { name: 'Ben Strachan' });

        expect(aliceBtn.getAttribute('aria-pressed')).toBe('true');
        expect(aliceBtn.className).toContain('is-active');
        expect(benBtn.getAttribute('aria-pressed')).toBe('false');
        expect(benBtn.className).not.toContain('is-active');

        fireEvent.click(benBtn);

        await waitFor(() => {
            expect(benBtn.getAttribute('aria-pressed')).toBe('true');
            expect(benBtn.className).toContain('is-active');
            expect(aliceBtn.getAttribute('aria-pressed')).toBe('false');
        });
    });

    it('makes offer status notice dismissable after declining an offer', async () => {
        global.window.emsPortal = {
            ...mockConfig,
            user_data: {
                logged_in: true,
                first_name: 'Jane',
                last_name: 'Strachan',
                email: 'jane@example.com',
                access_type: 'parent',
                is_admin: false,
            },
        };

        (global.fetch as any).mockImplementation((url: string) => {
            if (url.includes('/portal/me')) {
                return Promise.resolve({
                    ok: true,
                    json: async () => ({
                        logged_in: true,
                        is_admin: false,
                        access_type: 'parent',
                        display_name: 'Jane Strachan',
                        profiles: [{ scout_id: 30001, first_name: 'David', last_name: 'Strachan', patrol: 'Falcons', relationship: 'child', label: 'David Strachan' }],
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
                        offers: [
                            {
                                cohort_id: 0,
                                team_post_id: 501,
                                expedition_signup_id: 99,
                                cohort_name: 'Team 1',
                                dofe_level: 'Silver',
                                transport_mode: 'Hillwalking',
                                notification_status: 'notified',
                                offer_status: 'pending',
                                deadline: { allowed: true },
                                stages: [],
                            },
                        ],
                    }),
                });
            }
            if (url.includes('/portal/offers/respond')) {
                return Promise.resolve({
                    ok: true,
                    json: async () => ({
                        updated: true,
                        offer_status: 'declined',
                        offer_query_message: null,
                        offer_responded_at: '2026-11-23 19:45:00',
                    }),
                });
            }
            return Promise.resolve({ ok: true, json: async () => ({}) });
        }) as unknown as typeof fetch;

        render(<PortalApp />);

        const declineBtn = await screen.findByRole('button', { name: 'Decline' });
        fireEvent.click(declineBtn);
        fireEvent.click(await screen.findByRole('button', { name: 'Confirm Decline' }));

        const notice = await screen.findByText('Offer marked as declined.');
        expect(notice).toBeDefined();

        fireEvent.click(screen.getByRole('button', { name: 'Dismiss message' }));
        expect(screen.queryByText('Offer marked as declined.')).toBeNull();
    });

    it('displays effective_hard_cutoff fallback on pending offers and keeps showing deadline on accepted offers while blocking after cutoff', async () => {
        global.window.emsPortal = {
            ...mockConfig,
            user_data: {
                logged_in: true,
                first_name: 'Jane',
                last_name: 'Strachan',
                email: 'jane@example.com',
                access_type: 'parent',
                is_admin: false,
            },
        };

        (global.fetch as any).mockImplementation((url: string) => {
            if (url.includes('/portal/me')) {
                return Promise.resolve({
                    ok: true,
                    json: async () => ({
                        logged_in: true,
                        is_admin: false,
                        access_type: 'parent',
                        display_name: 'Jane Strachan',
                        profiles: [{ scout_id: 30001, first_name: 'Lukas', last_name: 'Ranson', patrol: 'Falcons', relationship: 'child', label: 'Lukas Ranson' }],
                    }),
                });
            }
            if (url.includes('/portal/explorer/30001')) {
                return Promise.resolve({
                    ok: true,
                    json: async () => ({
                        explorer: { scout_id: 30001, first_name: 'Lukas', last_name: 'Ranson', first_aid_level: 'none' },
                        signups: [],
                        events: { training: [], practice: [], qualifying: [] },
                        offers: [
                            {
                                cohort_id: 0,
                                team_post_id: 501,
                                expedition_signup_id: 99,
                                cohort_name: 'Team 1',
                                dofe_level: 'Silver',
                                transport_mode: 'Hillwalking',
                                notification_status: 'notified',
                                offer_status: 'pending',
                                deadline: { allowed: true, communicated_date: null, effective_hard_cutoff: '2026-12-20' },
                                stages: [],
                            },
                            {
                                cohort_id: 0,
                                team_post_id: 502,
                                expedition_signup_id: 100,
                                cohort_name: 'Team 2',
                                dofe_level: 'Gold',
                                transport_mode: 'Hillwalking',
                                notification_status: 'notified',
                                offer_status: 'accepted',
                                deadline: { allowed: false, communicated_date: '2026-11-01', effective_hard_cutoff: '2026-11-10' },
                                stages: [],
                            },
                        ],
                    }),
                });
            }
            return Promise.resolve({ ok: true, json: async () => ({}) });
        }) as unknown as typeof fetch;

        render(<PortalApp />);

        expect(await screen.findByText('You can update your response any time up to 20th December 2026.')).toBeDefined();
        expect(screen.queryByText(/Respond by/i)).toBeNull();
        expect(screen.queryByText('Offer Sent')).toBeNull();
        expect(screen.getByText('Closed 10th November 2026')).toBeDefined();
        expect(screen.queryByRole('button', { name: 'Update Response' })).toBeNull();
    });

    it('sorts training, practice, and qualifier stages chronologically, deduplicates Training prefix, and renders rich acceptance waiver', async () => {
        (window as any).emsPortal = {
            root_url: 'http://localhost/wp-json/ems/v1',
            nonce: 'test-nonce',
            login_url: 'http://localhost/wp-login.php',
            user_data: {
                logged_in: true,
                first_name: 'Parent',
                last_name: 'User',
                email: 'parent@example.com',
                access_type: 'parent',
                profiles: [{ scout_id: 123, first_name: 'Alex', last_name: 'Smith', patrol: 'Eagles' }],
            },
        };

        global.fetch = vi.fn((url: string) => {
            if (url.includes('/portal/me')) {
                return Promise.resolve({
                    ok: true,
                    json: async () => ({
                        logged_in: true,
                        first_name: 'Parent',
                        last_name: 'User',
                        email: 'parent@example.com',
                        access_type: 'parent',
                        profiles: [{ scout_id: 123, first_name: 'Alex', last_name: 'Smith', patrol: 'Eagles' }],
                    }),
                });
            }
            if (url.includes('/portal/explorer/123')) {
                return Promise.resolve({
                    ok: true,
                    json: async () => ({
                        explorer: { scout_id: 123, first_name: 'Alex', last_name: 'Smith', first_aid_level: 'none' },
                        signups: [],
                        events: {
                            training: [
                                {
                                    id: 701,
                                    name: 'Training · H-ST1-1',
                                    start_date: '2027-03-14',
                                    end_date: '2027-03-14',
                                    location: 'HQ',
                                    required_first_aid_level: 'none',
                                    level: 'silver',
                                    type: 'training',
                                    event_code: 'H-ST1-1',
                                    osm_event_url: null,
                                    leader_in_charge: { name: '', email: '', phone: '' },
                                },
                            ],
                            practice: [],
                            qualifying: [],
                        },
                        training_checklist: [],
                        team: null,
                        actor_role: 'parent',
                        can_respond_to_offer: true,
                        offers: [
                            {
                                cohort_id: 1,
                                expedition_signup_id: 100,
                                team_post_id: 501,
                                team_name: 'H-ST1-1 / H-SP2-4 / H-SQ1-4',
                                dofe_level: 'Silver',
                                transport_mode: 'Hillwalking',
                                notification_status: 'notified',
                                offer_status: 'accepted',
                                offer_acceptance_declaration: '<p><strong>Agreed Terms:</strong></p><ul><li>Attend all dates</li><li>Pay on OSM</li></ul>',
                                offer_change_response_notice: 'You can update your response any time before {{deadline}}.',
                                deadline: { allowed: true, communicated_date: '2027-01-15', effective_hard_cutoff: '2027-01-20' },
                                stages: [
                                    {
                                        expedition_id: 703,
                                        expedition_name: 'Qualifier',
                                        event_code: 'H-SQ1-4',
                                        team_code: 'H-SQ1-4',
                                        type: 'qualifying',
                                        start_date: '2027-08-21',
                                        end_date: '2027-08-23',
                                    },
                                    {
                                        expedition_id: 702,
                                        expedition_name: 'Practice',
                                        event_code: 'H-SP2-4',
                                        team_code: 'H-SP2-4',
                                        type: 'practice',
                                        start_date: '2027-06-12',
                                        end_date: '2027-06-14',
                                    },
                                    {
                                        expedition_id: 701,
                                        expedition_name: 'Training · H-ST1-1',
                                        event_code: 'Training · H-ST1-1',
                                        team_code: 'H-ST1-1',
                                        type: 'training',
                                        start_date: '2027-03-14',
                                        end_date: '2027-03-14',
                                    },
                                ],
                            },
                        ],
                    }),
                });
            }
            return Promise.resolve({ ok: true, json: async () => ({}) });
        }) as unknown as typeof fetch;

        const { container } = render(<PortalApp />);

        expect(await screen.findByText('Offer Accepted')).toBeDefined();
        expect(screen.getByRole('button', { name: 'Update Response' })).toBeDefined();
        expect(screen.getByText('Changes close 15th January 2027')).toBeDefined();

        // No duplicate blue Current status / change-of-mind box above Offer Accepted
        expect(container.querySelector('.ems-offer-status-callout--open')).toBeNull();
        expect(screen.queryByText(/Current status:/i)).toBeNull();
        expect(screen.queryByText('You can update your response any time before 15th January 2027.')).toBeNull();

        // Agreed Acceptance Declaration starts collapsed by default and expands/collapses on click
        const declToggle = screen.getByRole('button', { name: /Agreed Acceptance Declaration/i });
        expect(declToggle).toHaveAttribute('aria-expanded', 'false');
        expect(screen.queryByText('Attend all dates')).toBeNull();
        expect(screen.queryByText('Pay on OSM')).toBeNull();

        fireEvent.click(declToggle);
        expect(declToggle).toHaveAttribute('aria-expanded', 'true');
        expect(screen.getByText('Attend all dates')).toBeDefined();
        expect(screen.getByText('Pay on OSM')).toBeDefined();
        expect(container.querySelector('.ems-offer-declaration-box__text ul li')).not.toBeNull();

        fireEvent.click(declToggle);
        expect(declToggle).toHaveAttribute('aria-expanded', 'false');
        expect(screen.queryByText('Attend all dates')).toBeNull();

        // Chronological order: March training -> June practice -> August qualifier
        const dateEls = Array.from(container.querySelectorAll('.ems-portal-nested-exp-card__dates')).map(
            (el) => el.textContent
        );
        expect(dateEls).toEqual(['14th March 2027', '12th–14th June 2027', '21st–23rd August 2027']);

        // Deduplicated Training prefix (code should not say "Training · H-ST1-1")
        const codeEls = Array.from(container.querySelectorAll('.ems-portal-nested-exp-card__code')).map(
            (el) => el.textContent
        );
        expect(codeEls).toEqual(['H-ST1-1', 'H-SP2-4', 'H-SQ1-4']);
        expect(codeEls[0]).not.toContain('Training ·');

        // Clean Leader in Charge: To be confirmed
        expect(screen.getAllByText('To be confirmed').length).toBeGreaterThanOrEqual(1);
    });
});
