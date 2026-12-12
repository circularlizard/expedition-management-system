import React from 'react';
import { describe, it, expect, vi, beforeEach } from 'vitest';
import { render, screen, fireEvent, waitFor } from '@testing-library/react';
import { OfferConfirmApp } from '../../resources/js/offer-confirm/OfferConfirmApp';
import { PublicOfferTokenDTO } from '../../resources/js/offer-confirm/types';

function makeOfferDTO(overrides: Partial<PublicOfferTokenDTO> = {}): PublicOfferTokenDTO {
    return {
        explorer_display_name: 'David S.',
        dofe_level: 'silver',
        transport_mode: 'hillwalking',
        team_code: 'H-SP1-1',
        practice_dates: '12–14 June 2026',
        qualifier_dates: '10–12 July 2026',
        date_conflict_pending: false,
        offer_status: 'pending',
        actor_role: 'parent',
        communicated_deadline: '1 June 2026',
        offer_acceptance_declaration: 'I confirm attendance for Practice & Qualifier and agree to complete OSM payment & medicals.',
        is_expired: false,
        is_superseded: false,
        can_respond: true,
        block_reason: null,
        ...overrides,
    };
}

describe('OfferConfirmApp', () => {
    beforeEach(() => {
        vi.resetAllMocks();
        global.fetch = vi.fn();
        (window as unknown as { emsOfferConfirmConfig?: unknown }).emsOfferConfirmConfig = {
            restUrl: 'https://example.com/wp-json/ems/v1',
            portalUrl: 'https://example.com/expedition-portal/',
        };
    });

    it('performs a strictly read-only GET on mount and renders offer details + date conflict notice', async () => {
        window.history.pushState({}, '', '/expedition-offer/?t=tok_123&action=accept');

        (global.fetch as ReturnType<typeof vi.fn>).mockResolvedValueOnce({
            ok: true,
            json: async () => makeOfferDTO({ date_conflict_pending: true }),
        });

        render(<OfferConfirmApp />);

        await waitFor(() => {
            expect(screen.getByText('David S.')).toBeDefined();
        });

        expect(global.fetch).toHaveBeenCalledTimes(1);
        expect(global.fetch).toHaveBeenCalledWith(
            'https://example.com/wp-json/ems/v1/public/offer-token?t=tok_123',
            expect.objectContaining({ method: 'GET' })
        );

        expect(screen.getByText('H-SP1-1')).toBeDefined();
        expect(screen.getByText('12–14 June 2026')).toBeDefined();
        expect(screen.getByText('10–12 July 2026')).toBeDefined();
        expect(screen.getByText('Respond by 1st June 2026')).toBeDefined();
        expect(screen.getByText(/Date Conflict Flagged/i)).toBeDefined();
    });

    it('gates Confirm Acceptance on the declaration checkbox and submits POST when checked', async () => {
        window.history.pushState({}, '', '/expedition-offer/?t=tok_accept&action=accept');

        (global.fetch as ReturnType<typeof vi.fn>)
            .mockResolvedValueOnce({
                ok: true,
                json: async () => makeOfferDTO(),
            })
            .mockResolvedValueOnce({
                ok: true,
                json: async () => ({ offer_status: 'accepted', offer_responded_at: '2026-05-20 10:00:00' }),
            });

        render(<OfferConfirmApp />);

        await waitFor(() => {
            expect(screen.getByText(/I confirm attendance for Practice & Qualifier/i)).toBeDefined();
        });

        const confirmBtn = screen.getByRole('button', { name: 'Confirm Acceptance' }) as HTMLButtonElement;
        expect(confirmBtn.disabled).toBe(true);

        const checkbox = screen.getByRole('checkbox');
        fireEvent.click(checkbox);
        expect(confirmBtn.disabled).toBe(false);

        fireEvent.click(confirmBtn);

        await waitFor(() => {
            expect(screen.getByText(/Response Recorded: Accepted/i)).toBeDefined();
        });

        expect(global.fetch).toHaveBeenLastCalledWith(
            'https://example.com/wp-json/ems/v1/public/offer-token/respond',
            expect.objectContaining({
                method: 'POST',
                body: JSON.stringify({
                    t: 'tok_accept',
                    action: 'accept',
                    declaration_accepted: true,
                    note: '',
                }),
            })
        );
    });

    it('requires a query note when Query is selected and allows switching to Decline', async () => {
        window.history.pushState({}, '', '/expedition-offer/?t=tok_q&action=query');

        (global.fetch as ReturnType<typeof vi.fn>)
            .mockResolvedValueOnce({
                ok: true,
                json: async () => makeOfferDTO(),
            })
            .mockResolvedValueOnce({
                ok: true,
                json: async () => ({ offer_status: 'queried' }),
            });

        render(<OfferConfirmApp />);

        await waitFor(() => {
            expect(screen.getByRole('button', { name: 'Submit Query' })).toBeDefined();
        });

        const submitQueryBtn = screen.getByRole('button', { name: 'Submit Query' }) as HTMLButtonElement;
        expect(submitQueryBtn.disabled).toBe(true);

        const textarea = screen.getByPlaceholderText(/describe your question/i);
        fireEvent.change(textarea, { target: { value: 'Unavailable on 12 June due to exams.' } });
        expect(submitQueryBtn.disabled).toBe(false);

        fireEvent.click(submitQueryBtn);

        await waitFor(() => {
            expect(screen.getByText(/Response Recorded: Query Sent/i)).toBeDefined();
        });

        expect(global.fetch).toHaveBeenLastCalledWith(
            'https://example.com/wp-json/ems/v1/public/offer-token/respond',
            expect.objectContaining({
                method: 'POST',
                body: JSON.stringify({
                    t: 'tok_q',
                    action: 'query',
                    declaration_accepted: false,
                    note: 'Unavailable on 12 June due to exams.',
                }),
            })
        );
    });

    it('allows switching from Accept to Decline and submitting', async () => {
        window.history.pushState({}, '', '/expedition-offer/?t=tok_d&action=accept');

        (global.fetch as ReturnType<typeof vi.fn>)
            .mockResolvedValueOnce({
                ok: true,
                json: async () => makeOfferDTO(),
            })
            .mockResolvedValueOnce({
                ok: true,
                json: async () => ({ offer_status: 'declined' }),
            });

        render(<OfferConfirmApp />);

        await waitFor(() => {
            expect(screen.getByRole('button', { name: 'Decline' })).toBeDefined();
        });

        fireEvent.click(screen.getByRole('button', { name: 'Decline' }));
        const confirmDeclineBtn = screen.getByRole('button', { name: 'Confirm Decline' }) as HTMLButtonElement;
        expect(confirmDeclineBtn.disabled).toBe(false);

        fireEvent.click(confirmDeclineBtn);

        await waitFor(() => {
            expect(screen.getByText(/Response Recorded: Declined/i)).toBeDefined();
        });

        expect(global.fetch).toHaveBeenLastCalledWith(
            'https://example.com/wp-json/ems/v1/public/offer-token/respond',
            expect.objectContaining({
                method: 'POST',
                body: JSON.stringify({
                    t: 'tok_d',
                    action: 'decline',
                    declaration_accepted: false,
                    note: '',
                }),
            })
        );
    });

    it('renders locked status callout with disabled response buttons when expired and error state when superseded', async () => {
        window.history.pushState({}, '', '/expedition-offer/?t=tok_exp');

        (global.fetch as ReturnType<typeof vi.fn>).mockResolvedValueOnce({
            ok: true,
            json: async () =>
                makeOfferDTO({
                    offer_status: 'accepted',
                    communicated_deadline: '2027-01-06',
                    is_expired: true,
                    can_respond: false,
                    block_reason: 'The place offer hard cutoff has passed.',
                }),
        });

        const { container, unmount } = render(<OfferConfirmApp />);

        await waitFor(() => {
            expect(screen.getByText(/has passed and changes are now locked/i)).toBeDefined();
        });
        expect(container.querySelector('.ems-offer-status-badge')).toBeNull();
        expect(screen.getByText(/Current status:/i)).toBeDefined();
        expect(screen.getByText('Accepted')).toBeDefined();
        expect(screen.getByText(/The response deadline \(6th January 2027\) has passed/i)).toBeDefined();
        expect(screen.getByRole('link', { name: 'expeditions@sesscouts.org.uk' })).toHaveAttribute(
            'href',
            'mailto:expeditions@sesscouts.org.uk'
        );
        expect((screen.getByRole('button', { name: 'Accept' }) as HTMLButtonElement).disabled).toBe(true);
        expect((screen.getByRole('button', { name: 'Query' }) as HTMLButtonElement).disabled).toBe(true);
        expect((screen.getByRole('button', { name: 'Decline' }) as HTMLButtonElement).disabled).toBe(true);
        expect(screen.getByRole('link', { name: /Go to Expedition Portal/i }).getAttribute('href')).toBe(
            'https://example.com/expedition-portal/'
        );
        expect(screen.queryByRole('button', { name: 'Confirm Acceptance' })).toBeNull();
        unmount();

        window.history.pushState({}, '', '/expedition-offer/?t=tok_sup');
        (global.fetch as ReturnType<typeof vi.fn>).mockResolvedValueOnce({
            ok: true,
            json: async () =>
                makeOfferDTO({
                    is_superseded: true,
                    can_respond: false,
                    block_reason: 'This team allocation was updated and a newer offer email was sent.',
                }),
        });

        render(<OfferConfirmApp />);

        await waitFor(() => {
            expect(screen.getByText(/Offer Link Superseded/i)).toBeDefined();
        });
        expect(screen.getByText(/This team allocation was updated/i)).toBeDefined();
        expect(screen.getByRole('link', { name: /Go to Expedition Portal/i })).toBeDefined();
    });

    it('never renders self-approval controls when actor_role is explorer', async () => {
        window.history.pushState({}, '', '/expedition-offer/?t=tok_exp_role&action=accept');

        (global.fetch as ReturnType<typeof vi.fn>).mockResolvedValueOnce({
            ok: true,
            json: async () =>
                makeOfferDTO({
                    actor_role: 'explorer',
                    can_respond: true,
                }),
        });

        render(<OfferConfirmApp />);

        await waitFor(() => {
            expect(screen.getByText(/Response Already Recorded/i)).toBeDefined();
        });

        expect(screen.queryByRole('button', { name: 'Accept' })).toBeNull();
        expect(screen.queryByRole('button', { name: 'Confirm Acceptance' })).toBeNull();
        expect(global.fetch).toHaveBeenCalledTimes(1);
    });

    it('renders training dates, non-wrapping code tokens, UK due date, Go to Expedition Portal link, rich-text bullets, and decline notice', async () => {
        window.history.pushState({}, '', '/expedition-offer/?t=tok_rich&action=accept');

        (global.fetch as ReturnType<typeof vi.fn>).mockResolvedValueOnce({
            ok: true,
            json: async () =>
                makeOfferDTO({
                    team_code: 'H-SP2-4 / H-SQ1-4 / H-ST1-1',
                    training_dates: '14 March 2027 (09:00 – 16:00)',
                    communicated_deadline: '2027-01-15',
                    offer_acceptance_declaration:
                        '<p>Please confirm:</p><ul><li><strong>Practice</strong> attendance</li><li><a href="https://example.com/terms">Terms</a></li></ul>',
                    offer_change_response_notice: 'You can update your response any time before {{deadline}}.',
                    offer_decline_disclaimer: 'Legacy decline disclaimer should not override change-of-mind notice.',
                }),
        });

        const { container } = render(<OfferConfirmApp />);

        expect(await screen.findByText('Respond by 15th January 2027')).toBeDefined();
        expect(container.querySelector('.ems-offer-status-badge')).toBeNull();
        expect(screen.getByText('14 March 2027 (09:00 – 16:00)')).toBeDefined();
        expect(screen.getByRole('link', { name: 'Go to Expedition Portal' })).toBeDefined();
        expect(screen.getByText(/Current status:/i)).toBeDefined();
        expect(screen.getByText('Pending Response')).toBeDefined();

        // Non-wrapping team code tokens
        const codeTokens = Array.from(container.querySelectorAll('.ems-code-token')).map((el) => el.textContent);
        expect(codeTokens).toEqual(['H-SP2-4', 'H-SQ1-4', 'H-ST1-1']);

        // Rich-text bullet list & link
        expect(container.querySelector('.ems-offer-declaration-box__text ul li')).not.toBeNull();
        expect(screen.getByRole('link', { name: 'Terms' })).toHaveAttribute('href', 'https://example.com/terms');
        expect(
            screen.getByText('You can change your mind and update your response any time up to 15th January 2027.')
        ).toBeDefined();
        expect(screen.queryByText('You can update your response any time before 15th January 2027.')).toBeNull();

        // Switch to Decline: decline notice shown inside panel without checkbox, prominent Confirm Decline button
        fireEvent.click(screen.getByRole('button', { name: 'Decline' }));
        expect(container.querySelector('.ems-offer-decline-notice')).not.toBeNull();
        expect(screen.getByText('You can update your response any time before 15th January 2027.')).toBeDefined();
        expect(screen.queryByRole('checkbox')).toBeNull();
        const declineBtn = screen.getByRole('button', { name: 'Confirm Decline' });
        expect(declineBtn.className).toContain('ems-btn-scout-decline');
    });

    it('replaces legacy communicated response deadline phrase with clean up-to date', async () => {
        window.history.pushState({}, '', '/expedition-offer/?t=tok_legacy');

        (global.fetch as ReturnType<typeof vi.fn>).mockResolvedValueOnce({
            ok: true,
            json: async () =>
                makeOfferDTO({
                    communicated_deadline: '2027-01-06',
                    offer_decline_disclaimer:
                        'If your plans change, you can update your response any time before the communicated response deadline.',
                }),
        });

        render(<OfferConfirmApp />);

        expect(
            await screen.findByText('You can change your mind and update your response any time up to 6th January 2027.')
        ).toBeDefined();
        expect(
            screen.queryByText('If your plans change, you can update your response any time up to 6th January 2027.')
        ).toBeNull();

        fireEvent.click(screen.getByRole('button', { name: 'Decline' }));
        expect(
            screen.getByText('If your plans change, you can update your response any time up to 6th January 2027.')
        ).toBeDefined();
    });

    it('keeps response controls editable after submitting before the deadline without requiring a page refresh', async () => {
        window.history.pushState({}, '', '/expedition-offer/?t=tok_resubmit&action=accept');

        (global.fetch as ReturnType<typeof vi.fn>)
            .mockResolvedValueOnce({
                ok: true,
                json: async () => makeOfferDTO(),
            })
            .mockResolvedValueOnce({
                ok: true,
                json: async () => ({ offer_status: 'accepted', offer_responded_at: '2026-05-20 10:00:00' }),
            });

        render(<OfferConfirmApp />);

        const checkbox = await screen.findByRole('checkbox');
        fireEvent.click(checkbox);
        fireEvent.click(screen.getByRole('button', { name: 'Confirm Acceptance' }));

        await waitFor(() => {
            expect(screen.getByText(/Response Recorded: Accepted/i)).toBeDefined();
        });

        const declineToggle = screen.getByRole('button', { name: 'Decline' }) as HTMLButtonElement;
        expect(declineToggle.disabled).toBe(false);
        fireEvent.click(declineToggle);
        expect(screen.getByText('Decline Notice')).toBeDefined();
        expect(screen.getByRole('button', { name: 'Confirm Decline' })).toBeDefined();
    });
});
