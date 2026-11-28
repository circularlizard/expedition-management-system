import React from 'react';
import { describe, it, expect, vi, beforeEach } from 'vitest';
import { render, screen, waitFor } from '@testing-library/react';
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
        const acceptBtn = screen.getByRole('button', { name: 'Accept Offer' }) as HTMLButtonElement;
        const queryBtn = screen.getByRole('button', { name: 'Request Team or Date Change' }) as HTMLButtonElement;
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
            expect(screen.getByRole('button', { name: 'Accept Offer' })).toBeDefined();
        });

        expect((screen.getByRole('button', { name: 'Accept Offer' }) as HTMLButtonElement).disabled).toBe(false);
        expect((screen.getByRole('button', { name: 'Request Team or Date Change' }) as HTMLButtonElement).disabled).toBe(false);
        expect((screen.getByRole('button', { name: 'Decline' }) as HTMLButtonElement).disabled).toBe(false);
        expect(screen.queryByText(/Awaiting parent\/carer approval/i)).toBeNull();
    });
});
