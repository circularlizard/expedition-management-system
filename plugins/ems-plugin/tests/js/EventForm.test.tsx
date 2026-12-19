import React from 'react';
import { describe, it, expect, vi, beforeEach } from 'vitest';
import { render, screen, fireEvent, waitFor } from '@testing-library/react';
import EventForm from '../../resources/js/admin/expedition-board/EventForm';

const mockConfig = {
    root_url: 'https://example.com/wp-json/ems/v1',
    nonce: 'test-nonce',
};

(global as any).window.emsExpeditionBoard = mockConfig;

describe('EventForm', () => {
    beforeEach(() => {
        vi.resetAllMocks();
        global.fetch = vi.fn();
    });

    it('renders form fields and submits new event', async () => {
        const onSaved = vi.fn();
        (global.fetch as any).mockResolvedValueOnce({ ok: true, json: async () => ({ ID: 10 }) });

        render(<EventForm seasonId={1} onSaved={onSaved} />);

        fireEvent.change(screen.getByLabelText(/Event Code/), { target: { value: 'H-SP1' } });
        fireEvent.change(screen.getByLabelText(/Start Date/), { target: { value: '2027-06-01' } });
        fireEvent.change(screen.getByLabelText(/End Date/), { target: { value: '2027-06-03' } });
        fireEvent.change(screen.getByLabelText(/First Aid Required/i), { target: { value: 'first_response' } });
        fireEvent.change(screen.getByLabelText(/Max Teams/i), { target: { value: '4' } });

        fireEvent.click(screen.getByRole('button', { name: 'Create Event' }));

        await waitFor(() => expect(onSaved).toHaveBeenCalled());
        expect(global.fetch).toHaveBeenCalledWith(
            'https://example.com/wp-json/ems/v1/events',
            expect.objectContaining({ method: 'POST' })
        );
        const body = JSON.parse((global.fetch as any).mock.calls[0][1].body);
        expect(body.ems_first_aid_level).toBe('first_response');
        expect(body.ems_max_teams).toBe('4');
    });

    it('shows validation errors for missing required fields', () => {
        render(<EventForm seasonId={1} />);
        fireEvent.click(screen.getByRole('button', { name: 'Create Event' }));
        expect(screen.getByText('Event code is required')).toBeInTheDocument();
    });

    it('shows error on duplicate event code', async () => {
        (global.fetch as any).mockResolvedValueOnce({
            ok: false,
            status: 409,
            json: async () => ({ code: 'ems_event_code_exists' }),
        });

        render(<EventForm seasonId={1} />);
        fireEvent.change(screen.getByLabelText(/Event Code/), { target: { value: 'H-SP1' } });
        fireEvent.change(screen.getByLabelText(/Start Date/), { target: { value: '2027-06-01' } });
        fireEvent.change(screen.getByLabelText(/End Date/), { target: { value: '2027-06-03' } });
        fireEvent.click(screen.getByRole('button', { name: 'Create Event' }));

        await waitFor(() => {
            expect(screen.getByText('Event code already exists')).toBeInTheDocument();
        });
    });

    it('shows email validation error for invalid leader email', () => {
        render(<EventForm seasonId={1} />);
        fireEvent.change(screen.getByLabelText(/Event Code/), { target: { value: 'H-SP1' } });
        fireEvent.change(screen.getByLabelText(/Start Date/), { target: { value: '2027-06-01' } });
        fireEvent.change(screen.getByLabelText(/End Date/), { target: { value: '2027-06-03' } });
        fireEvent.change(screen.getByLabelText(/Leader Public Email/), { target: { value: 'not-an-email' } });
        fireEvent.click(screen.getByRole('button', { name: 'Create Event' }));
        expect(screen.getByText('Enter a valid email address')).toBeInTheDocument();
    });



    it('renders without forbidden inline structural styles', () => {
        const { container } = render(<EventForm seasonId={1} />);
        const elementsWithStyle = container.querySelectorAll('[style]');
        elementsWithStyle.forEach((el) => {
            const styleAttr = el.getAttribute('style') || '';
            const forbiddenStyles = ['display', 'margin', 'padding', 'flex', 'grid', 'position', 'left', 'top', 'right', 'bottom', 'gap', 'border-radius', 'border:'];
            forbiddenStyles.forEach((prop) => {
                expect(styleAttr).not.toContain(prop);
            });
        });
    });

    it('shows top Save Changes + Cancel in edit mode and sticky dirty bar on change', () => {
        const initialEvent = {
            ID: 10,
            post_title: 'Hill Practice 1',
            ems_event_code: 'H-SP1',
            ems_type: 'practice' as const,
            ems_transport: 'hillwalking' as const,
            ems_level: 'silver' as const,
            ems_start_date: '2027-06-01',
            ems_end_date: '2027-06-03',
            teams: [],
        };
        const onCancel = vi.fn();
        render(<EventForm seasonId={0} initialEvent={initialEvent} onCancel={onCancel} />);

        expect(screen.getByRole('button', { name: 'Save Changes' })).toBeInTheDocument();
        expect(screen.getByRole('button', { name: 'Cancel' })).toBeInTheDocument();
        expect(screen.queryByRole('region', { name: 'Unsaved changes' })).not.toBeInTheDocument();

        fireEvent.change(screen.getByLabelText(/Max Teams/i), { target: { value: '5' } });
        expect(screen.getByRole('region', { name: 'Unsaved changes' })).toBeInTheDocument();
    });

    it('defaults No route required for training events, hides deadline inputs, and allows manual override', async () => {
        global.fetch = vi.fn().mockResolvedValue({
            ok: true,
            json: async () => ({ ID: 55, ems_event_code: 'H-TR1', ems_type: 'training' }),
        });
        const onSaved = vi.fn();

        render(<EventForm seasonId={1} onSaved={onSaved} />);

        const typeSelect = screen.getByLabelText('Type') as HTMLSelectElement;
        fireEvent.change(typeSelect, { target: { value: 'training' } });

        const noRouteCheckbox = screen.getByLabelText(/No route required/i) as HTMLInputElement;
        expect(noRouteCheckbox.checked).toBe(true);
        expect(screen.queryByLabelText('Route Deadline Date')).not.toBeInTheDocument();
        expect(screen.getByText(/No route or route submission deadline is required for this event/i)).toBeInTheDocument();

        // Manual override re-enables the deadline inputs
        fireEvent.click(noRouteCheckbox);
        expect(noRouteCheckbox.checked).toBe(false);
        expect(screen.getByLabelText('Route Deadline Date')).toBeInTheDocument();

        // Toggle back on and submit
        fireEvent.click(noRouteCheckbox);
        fireEvent.change(screen.getByLabelText('Event Code *'), { target: { value: 'H-TR1' } });
        fireEvent.change(screen.getByLabelText('Start Date *'), { target: { value: '2027-04-10' } });
        fireEvent.change(screen.getByLabelText('End Date *'), { target: { value: '2027-04-12' } });
        fireEvent.click(screen.getByRole('button', { name: 'Create Event' }));

        await waitFor(() => {
            expect(global.fetch).toHaveBeenCalled();
            const call = (global.fetch as any).mock.calls[0];
            const body = JSON.parse(call[1].body);
            expect(body.ems_route_not_required).toBe('1');
            expect(body.ems_route_deadline).toBe('');
        });
    });

    it('persists Exclude from Volunteer Portal flag and Volunteer Portal Scope Tags', async () => {
        global.fetch = vi.fn().mockResolvedValue({
            ok: true,
            json: async () => ({
                ID: 88,
                ems_event_code: 'INT-99',
                _ems_exclude_from_volunteer_portal: '1',
                ems_volunteer_scopes: 'pentland, lothian',
            }),
        });
        const onSaved = vi.fn();

        render(<EventForm seasonId={1} onSaved={onSaved} />);

        fireEvent.change(screen.getByLabelText('Event Code *'), { target: { value: 'INT-99' } });
        fireEvent.change(screen.getByLabelText('Start Date *'), { target: { value: '2027-05-01' } });
        fireEvent.change(screen.getByLabelText('End Date *'), { target: { value: '2027-05-02' } });
        fireEvent.change(screen.getByLabelText(/Volunteer Portal Scope Tags/i), {
            target: { value: 'pentland, lothian' },
        });
        fireEvent.click(screen.getByLabelText(/Exclude from Volunteer Portal/i));
        fireEvent.click(screen.getByRole('button', { name: 'Create Event' }));

        await waitFor(() => {
            expect(global.fetch).toHaveBeenCalled();
            const call = (global.fetch as any).mock.calls[0];
            const body = JSON.parse(call[1].body);
            expect(body._ems_exclude_from_volunteer_portal).toBe('1');
            expect(body.ems_volunteer_scopes).toBe('pentland, lothian');
        });
    });

    it('shows Expedition Cost field only for Qualifying events and persists _ems_cost_display', async () => {
        global.fetch = vi.fn().mockResolvedValue({
            ok: true,
            json: async () => ({
                ID: 99,
                ems_event_code: 'H-SQ1',
                ems_type: 'qualifying',
                _ems_cost_display: '£120–150',
            }),
        });
        const onSaved = vi.fn();

        render(<EventForm seasonId={0} onSaved={onSaved} />);

        // Default type is practice -> cost field is not rendered
        expect(screen.queryByLabelText(/Expedition Cost/i)).not.toBeInTheDocument();

        // Switch to qualifying -> cost field appears
        fireEvent.change(screen.getByLabelText('Type'), { target: { value: 'qualifying' } });
        const costInput = screen.getByLabelText(/Expedition Cost/i) as HTMLInputElement;
        expect(costInput).toBeInTheDocument();

        fireEvent.change(costInput, { target: { value: '£120–150' } });
        fireEvent.change(screen.getByLabelText('Event Code *'), { target: { value: 'H-SQ1' } });
        fireEvent.change(screen.getByLabelText('Start Date *'), { target: { value: '2027-07-10' } });
        fireEvent.change(screen.getByLabelText('End Date *'), { target: { value: '2027-07-12' } });
        fireEvent.click(screen.getByRole('button', { name: 'Create Event' }));

        await waitFor(() => {
            expect(onSaved).toHaveBeenCalled();
        });
        const payload = JSON.parse((global.fetch as any).mock.calls[0][1].body);
        expect(payload._ems_cost_display).toBe('£120–150');
        expect(payload.suppress_notifications).toBeUndefined();
    });

    it('Save & Next persists full event with suppress_notifications=true, advances on success, and holds on validation/API failure', async () => {
        const qualifierEvent = {
            ID: 20,
            post_title: 'Silver Qualifier 1',
            ems_event_code: 'H-SQ1',
            ems_type: 'qualifying' as const,
            ems_transport: 'hillwalking' as const,
            ems_level: 'silver' as const,
            ems_start_date: '2027-07-10',
            ems_end_date: '2027-07-12',
            ems_route_deadline: '2027-06-26',
            _ems_cost_display: '£120',
            teams: [],
        };

        const onSaveAndNext = vi.fn();
        const onPrevious = vi.fn();
        const onSaved = vi.fn();

        // 1. Validation failure holds on current event and does not fetch
        render(
            <EventForm
                seasonId={0}
                initialEvent={qualifierEvent}
                onSaved={onSaved}
                navigation={{
                    currentIndex: 0,
                    totalCount: 3,
                    hasPrevious: false,
                    hasNext: true,
                    onPrevious,
                    onSaveAndNext,
                }}
            />
        );

        expect(screen.getByLabelText('Event position')).toHaveTextContent('1 of 3');
        expect(screen.getByRole('button', { name: /← Previous/i })).toBeDisabled();
        expect(screen.getByRole('button', { name: /Save & Next →/i })).toBeEnabled();

        fireEvent.change(screen.getByLabelText(/Event Code/i), { target: { value: '' } });
        fireEvent.click(screen.getAllByRole('button', { name: /Save & Next →/i })[0]);

        expect(screen.getByText('Event code is required')).toBeInTheDocument();
        expect(global.fetch).not.toHaveBeenCalled();
        expect(onSaveAndNext).not.toHaveBeenCalled();

        // Restore valid code, update cost and route deadline, simulate API error first
        fireEvent.change(screen.getByLabelText(/Event Code/i), { target: { value: 'H-SQ1' } });
        fireEvent.change(screen.getByLabelText(/Expedition Cost/i), { target: { value: '£120–150' } });
        fireEvent.change(screen.getByLabelText('Route Deadline Date'), { target: { value: '2027-06-20' } });

        (global.fetch as any).mockResolvedValueOnce({
            ok: false,
            status: 500,
            json: async () => ({ code: 'ems_save_failed', message: 'Database write failed' }),
        });

        fireEvent.click(screen.getAllByRole('button', { name: /Save & Next →/i })[0]);

        await waitFor(() => {
            expect(screen.getByText('Database write failed')).toBeInTheDocument();
        });
        expect(onSaveAndNext).not.toHaveBeenCalled();

        // Now succeed -> persists full payload with suppress_notifications: true and advances
        const savedResponse = {
            ...qualifierEvent,
            _ems_cost_display: '£120–150',
            ems_route_deadline: '2027-06-20',
        };
        (global.fetch as any).mockResolvedValueOnce({
            ok: true,
            json: async () => savedResponse,
        });

        fireEvent.click(screen.getAllByRole('button', { name: /Save & Next →/i })[0]);

        await waitFor(() => {
            expect(onSaveAndNext).toHaveBeenCalledWith(savedResponse);
        });
        const patchCall = (global.fetch as any).mock.calls[1];
        expect(patchCall[0]).toContain('/events/20');
        expect(patchCall[1].method).toBe('PATCH');
        const sentBody = JSON.parse(patchCall[1].body);
        expect(sentBody._ems_cost_display).toBe('£120–150');
        expect(sentBody.ems_route_deadline).toBe('2027-06-20');
        expect(sentBody.suppress_notifications).toBe(true);
        expect(onSaved).not.toHaveBeenCalled();
    });

    it('disables and cleanly labels Save & Next on the last item in the list', () => {
        const lastEvent = {
            ID: 30,
            post_title: 'Last Event',
            ems_event_code: 'H-SQ3',
            ems_type: 'qualifying' as const,
            ems_transport: 'hillwalking' as const,
            ems_level: 'gold' as const,
            ems_start_date: '2027-08-10',
            ems_end_date: '2027-08-14',
            teams: [],
        };

        render(
            <EventForm
                seasonId={0}
                initialEvent={lastEvent}
                navigation={{
                    currentIndex: 2,
                    totalCount: 3,
                    hasPrevious: true,
                    hasNext: false,
                    onPrevious: vi.fn(),
                    onSaveAndNext: vi.fn(),
                }}
            />
        );

        expect(screen.getByLabelText('Event position')).toHaveTextContent('3 of 3');
        expect(screen.getByRole('button', { name: /← Previous/i })).toBeEnabled();
        const saveNextBtn = screen.getByRole('button', { name: /Save & Next \(Last\)/i });
        expect(saveNextBtn).toBeDisabled();
    });
});
