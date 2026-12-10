import React from 'react';
import { describe, it, expect, vi, beforeEach } from 'vitest';
import { render, screen, fireEvent, waitFor } from '@testing-library/react';
import VolunteersDashboard from '../../resources/js/admin/volunteers/index';

const mockConfig = {
    root_url: 'https://example.com/wp-json/ems/v1',
    nonce: 'test-nonce',
};
(global as any).window.emsVolunteers = mockConfig;

describe('VolunteersDashboard Split-Pane Staffing View', () => {
    beforeEach(() => {
        vi.resetAllMocks();
        global.fetch = vi.fn();
    });

    it('renders event staffing list with coverage indicators and checks constraints', async () => {
        const mockVolunteers = [
            {
                id: 1,
                first_name: 'John',
                last_name: 'Doe',
                email: 'john@example.com',
                phone: '123',
                preferred_roles: ['supervisor'],
                qualifications: { first_aid: 'none' },
                constraints: { max_practices: 1, max_total: 1 },
                availability: [
                    { id: 100, volunteer_id: 1, expedition_post_id: 10, date: '2026-08-14', overnight: 0, confirmed: 0, signup_type: 'part' }
                ]
            }
        ];

        const mockSeasonsPayload = {
            seasons: [
                {
                    ID: 1,
                    post_title: 'Season 2026',
                    events: [
                        {
                            ID: 10,
                            post_title: 'Bronze Practice 1',
                            ems_event_code: 'B-P1',
                            ems_type: 'practice',
                            ems_start_date: '2026-08-14',
                            ems_end_date: '2026-08-16',
                        }
                    ]
                }
            ]
        };

        // Mock fetches
        (global.fetch as any).mockImplementation((url: string) => {
            if (url.includes('/volunteers')) {
                return Promise.resolve({
                    ok: true,
                    json: async () => mockVolunteers
                });
            }
            if (url.includes('/expedition-board')) {
                return Promise.resolve({
                    ok: true,
                    json: async () => mockSeasonsPayload
                });
            }
            return Promise.reject(new Error('Unknown url: ' + url));
        });

        const { container } = render(<VolunteersDashboard />);

        // Wait for page to load
        await waitFor(() => {
            expect(screen.getAllByText(/Bronze Practice 1/).length).toBeGreaterThan(0);
        });

        // Verify Coverage Health Badge: Since John is confirmed = 0 (Pending), it should say "Pending Availability"
        expect(screen.getAllByText('Pending Availability').length).toBeGreaterThan(0);

        // Switch to Volunteer Registry
        const registryTabBtn = screen.getByRole('button', { name: /Volunteer Registry/ });
        fireEvent.click(registryTabBtn);

        // Check if registry panel loaded and John Doe is selected
        await waitFor(() => {
            expect(screen.getAllByText(/John Doe/).length).toBeGreaterThan(0);
            expect(screen.getByText(/Max Practice/)).toBeInTheDocument();
        });
    });

    it('loads and saves non-event role descriptions, links, and coordinator email in Portal Setup tab', async () => {
        let savedBody: any = null;

        (global.fetch as any).mockImplementation((url: string, init?: RequestInit) => {
            if (url.endsWith('/volunteers/settings') && (!init || init.method !== 'POST')) {
                return Promise.resolve({
                    ok: true,
                    json: async () => ({
                        nonEventRoles: [
                            {
                                slug: 'equipment_kit_support',
                                label: 'Equipment & Kit Support',
                                description: 'Maintain shared kit.',
                                infoUrl: 'https://example.org/kit',
                                enabled: true,
                            },
                        ],
                        defaultRoles: [],
                        adminEmail: 'expeditions@sesscouts.org.uk',
                        portalUrl: 'https://example.org/volunteer-portal/',
                    }),
                });
            }
            if (url.endsWith('/volunteers/settings') && init?.method === 'POST') {
                savedBody = JSON.parse(init.body as string);
                return Promise.resolve({
                    ok: true,
                    json: async () => ({
                        success: true,
                        nonEventRoles: savedBody.nonEventRoles,
                        defaultRoles: [],
                        adminEmail: savedBody.adminEmail,
                        portalUrl: 'https://example.org/volunteer-portal/',
                    }),
                });
            }
            if (url.includes('/volunteers')) {
                return Promise.resolve({ ok: true, json: async () => [] });
            }
            if (url.includes('/expedition-board')) {
                return Promise.resolve({ ok: true, json: async () => ({ seasons: [] }) });
            }
            return Promise.reject(new Error('Unknown url: ' + url));
        });

        render(<VolunteersDashboard />);

        await waitFor(() => {
            expect(screen.getByRole('button', { name: /Portal Setup/i })).toBeInTheDocument();
        });

        fireEvent.click(screen.getByRole('button', { name: /Portal Setup/i }));

        await waitFor(() => {
            expect(screen.getByDisplayValue('Equipment & Kit Support')).toBeInTheDocument();
        });

        fireEvent.change(screen.getByLabelText(/Coordinator Email Address/i), {
            target: { value: 'leads@example.org' },
        });
        fireEvent.click(screen.getByRole('button', { name: /\+ Add Support Role/i }));
        fireEvent.change(screen.getByLabelText('Role Label', { selector: '#ems-role-label-1' }), {
            target: { value: 'Quartermaster Support' },
        });
        fireEvent.change(screen.getByLabelText('Description', { selector: '#ems-role-desc-1' }), {
            target: { value: 'Manage stores and stoves.' },
        });
        fireEvent.change(screen.getByLabelText('Role Description URL', { selector: '#ems-role-url-1' }), {
            target: { value: 'https://example.org/roles/qm' },
        });

        fireEvent.click(screen.getByRole('button', { name: /Save Portal Setup/i }));

        await waitFor(() => {
            expect(screen.getByText(/Volunteer portal setup saved\./i)).toBeInTheDocument();
        });

        expect(savedBody).toEqual({
            adminEmail: 'leads@example.org',
            nonEventRoles: [
                {
                    slug: 'equipment_kit_support',
                    label: 'Equipment & Kit Support',
                    description: 'Maintain shared kit.',
                    infoUrl: 'https://example.org/kit',
                    enabled: true,
                },
                {
                    slug: 'quartermaster_support',
                    label: 'Quartermaster Support',
                    description: 'Manage stores and stoves.',
                    infoUrl: 'https://example.org/roles/qm',
                    enabled: true,
                },
            ],
        });
    });
});
