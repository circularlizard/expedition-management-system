import React from 'react';
import { describe, it, expect, vi, beforeEach } from 'vitest';
import { render, screen, fireEvent, waitFor, within } from '@testing-library/react';
import SignupsBoard from '../../resources/js/admin/signups-board/SignupsBoard';

const mockConfig = {
    root_url: 'https://example.com/wp-json/ems/v1',
    nonce: 'test-nonce',
};

(global as any).window.emsSignupsBoard = mockConfig;

const mockExplorers = [
    {
        scout_id: 30001,
        first_name: 'Alice',
        last_name: 'Smith',
        email: 'alice@example.com',
        parent_email: 'parent@example.com',
        section_id: 101,
        patrol: 'Eagles'
    },
    {
        scout_id: 30002,
        first_name: 'Bob',
        last_name: 'Smith',
        email: 'bob@example.com',
        parent_email: 'parent@example.com',
        section_id: 101,
        patrol: 'Eagles'
    },
    {
        scout_id: 30003,
        first_name: 'Mary',
        last_name: 'Jones',
        email: 'mary@example.com',
        parent_email: 'parent2@example.com',
        section_id: 102,
        patrol: 'Otters'
    }
];

const mockCombinedSignups = [
    {
        id: 10,
        type: 'participant',
        scout_id: 30003,
        parent_user_id: 4,
        unit_name: 'Kelso',
        explorer_first_name: 'Mary',
        explorer_last_name: 'Jones',
        explorer_email: 'mary@example.com',
        parent_email: 'parent2@example.com',
        leader_email: 'leader@example.com',
        dofe_level: 'bronze',
        dob: '2010-05-15',
        dofe_registered: 'n',
        dofe_number: null,
        bronze_completion: null,
        silver_completion: null,
        signup_status: 'submitted',
        payment_status: 'paid',
        form_submission_id: 1234,
        is_synced_osm: 1,
        created_at: '2026-06-13 20:00:00',
    },
    {
        id: 11,
        type: 'participant',
        scout_id: 0, // Unmatched guest
        parent_user_id: 4,
        unit_name: 'Selkirk',
        explorer_first_name: 'Alice',
        explorer_last_name: 'Smith',
        explorer_email: '',
        parent_email: 'parent@example.com',
        leader_email: 'leader@example.com',
        dofe_level: 'bronze',
        dob: '2010-05-15',
        dofe_registered: 'y-other',
        dofe_number: null,
        dofe_org: 'Borders Scout Region',
        bronze_completion: null,
        silver_completion: null,
        signup_status: 'submitted',
        payment_status: 'paid',
        form_submission_id: 1235,
        is_synced_osm: 0,
        created_at: '2026-06-13 20:01:00',
    },
    {
        id: 12,
        type: 'participant',
        scout_id: 0, // Unmatched guest with sibling collision risk (same parent email, different first name)
        parent_user_id: 4,
        unit_name: 'Selkirk',
        explorer_first_name: 'Charlie',
        explorer_last_name: 'Smith',
        explorer_email: '',
        parent_email: 'parent@example.com',
        leader_email: 'leader@example.com',
        dofe_level: 'silver',
        dob: '2010-05-15',
        dofe_registered: 'n',
        dofe_number: null,
        bronze_completion: null,
        silver_completion: null,
        signup_status: 'submitted',
        payment_status: 'paid',
        form_submission_id: 1236,
        is_synced_osm: 0,
        created_at: '2026-06-13 20:02:00',
    },
    {
        id: 20,
        type: 'expedition',
        scout_id: 30003,
        parent_user_id: 5,
        unit_name: 'Kelso',
        explorer_first_name: 'Mary',
        explorer_last_name: 'Jones',
        explorer_email: 'mary@example.com',
        parent_email: 'parent2@example.com',
        leader_email: 'leader@example.com',
        dofe_level: 'bronze',
        dofe_number: 'D-991234',
        expedition_preferences: { exped_type: 'Hillwalking' },
        additional_support_needs: '',
        first_aid_status: 'first_response',
        first_aid_expiry: '2028-06-13',
        signup_status: 'submitted',
        form_submission_id: 5678,
        is_synced_osm: 1,
        created_at: '2026-06-13 20:03:00',
    }
];

describe('SignupsBoard', () => {
    beforeEach(() => {
        vi.resetAllMocks();
        global.fetch = vi.fn();
    });

    it('shows loading state initially', () => {
        (global.fetch as any).mockReturnValueOnce(new Promise(() => {}));
        render(<SignupsBoard />);
        expect(screen.getByText(/Loading/i)).toBeInTheDocument();
    });

    it('renders the consolidated list, allows filtering and grouping', async () => {
        (global.fetch as any)
            .mockResolvedValueOnce({ ok: true, json: async () => mockCombinedSignups })
            .mockResolvedValueOnce({ ok: true, json: async () => mockExplorers });

        render(<SignupsBoard />);

        await waitFor(() => {
            expect(screen.getByRole('button', { name: /Signups Table/i })).toBeInTheDocument();
        });
        fireEvent.click(screen.getByRole('button', { name: /Signups Table/i }));

        await waitFor(() => {
            expect(screen.getAllByText('Mary Jones').length).toBeGreaterThan(0);
            expect(screen.getByText('Alice Smith')).toBeInTheDocument();
            expect(screen.getByText('Charlie Smith')).toBeInTheDocument();
            // Participant Place and Expedition Signup columns show checkmarks
            expect(screen.getByRole('columnheader', { name: /Participant Place/i })).toBeInTheDocument();
            expect(screen.getByRole('columnheader', { name: /Expedition Signup/i })).toBeInTheDocument();
            expect(screen.getAllByText('✓').length).toBeGreaterThan(0);
        });

        // Group by Unit ESU
        const groupingSelect = screen.getByLabelText(/Group By/i);
        fireEvent.change(groupingSelect, { target: { value: 'unit' } });

        await waitFor(() => {
            expect(screen.getByText('Kelso', { selector: '.ems-table-group-header__title' })).toBeInTheDocument();
            expect(screen.getByText('Selkirk', { selector: '.ems-table-group-header__title' })).toBeInTheDocument();
            // Group header badges show explorer counts
            const kelsoHeader = screen.getByText('Kelso', { selector: '.ems-table-group-header__title' }).closest('tr')!;
            expect(within(kelsoHeader).getByText(/1 explorer/i)).toBeInTheDocument();
        });

        // Group by Level (ordered logically Bronze -> Silver -> Gold)
        fireEvent.change(groupingSelect, { target: { value: 'level' } });
        await waitFor(() => {
            expect(screen.getByText('Bronze Level', { selector: '.ems-table-group-header__title' })).toBeInTheDocument();
            expect(screen.getByText('Silver Level', { selector: '.ems-table-group-header__title' })).toBeInTheDocument();
        });

        // Group by Expedition Type
        fireEvent.change(groupingSelect, { target: { value: 'expedition' } });
        await waitFor(() => {
            expect(screen.getByText(/No Preference \/ Participant Place/i, { selector: '.ems-table-group-header__title' })).toBeInTheDocument();
        });

        // Group by Explorer
        fireEvent.change(groupingSelect, { target: { value: 'explorer' } });
        await waitFor(() => {
            expect(screen.getByText(/Mary Jones \(Scout ID: 30003\)/)).toBeInTheDocument();
            expect(screen.getByText(/Alice Smith \(Guest\)/)).toBeInTheDocument();
        });

        // Group by Parent
        fireEvent.change(groupingSelect, { target: { value: 'parent' } });
        await waitFor(() => {
            expect(screen.getByText(/Parent ID: 4/)).toBeInTheDocument();
        });

        // Reset grouping back to none for filtering test
        fireEvent.change(groupingSelect, { target: { value: 'none' } });

        // Test Level Filter
        const levelSelect = screen.getByLabelText(/Filter Level/i);
        fireEvent.change(levelSelect, { target: { value: 'silver' } });

        await waitFor(() => {
            expect(screen.queryAllByText('Mary Jones').length).toBe(0);
            expect(screen.getByText('Charlie Smith')).toBeInTheDocument();
        });
    });

    it('renders suggestions for unmatched guest matching emails/names and checks first name similarity', async () => {
        (global.fetch as any)
            .mockResolvedValueOnce({ ok: true, json: async () => mockCombinedSignups })
            .mockResolvedValueOnce({ ok: true, json: async () => mockExplorers });

        render(<SignupsBoard />);

        await waitFor(() => {
            expect(screen.getByRole('button', { name: /Signups Table/i })).toBeInTheDocument();
        });
        fireEvent.click(screen.getByRole('button', { name: /Signups Table/i }));

        await waitFor(() => {
            expect(screen.getByText('Alice Smith')).toBeInTheDocument();
        });

        // Open Inspector for Alice Smith (unmatched, parent_email 'parent@example.com', first name 'Alice')
        fireEvent.click(screen.getByText('Alice Smith'));
        fireEvent.click(screen.getByRole('button', { name: /Overview \(/i }));

        await waitFor(() => {
            expect(screen.getByRole('dialog', { name: /Explorer 360 Drawer/i })).toBeInTheDocument();
            // Should suggest Alice Smith (scout_id 30001) as match due to same parent email and name similarity
            expect(screen.getAllByText(/Alice Smith/i).length).toBeGreaterThan(0);
            expect(screen.getByRole('button', { name: /Confirm Match/i })).toBeInTheDocument();
        });

        // Open Inspector for Charlie Smith (parent_email 'parent@example.com', different name)
        fireEvent.click(screen.getByText('Charlie Smith'));
        fireEvent.click(screen.getByRole('button', { name: /Overview \(/i }));

        await waitFor(() => {
            // Sibling Collision Guard: Should NOT suggest Alice Smith or Bob Smith because Charlie does not share first name similarity.
            expect(screen.queryByText(/Suggested matches:/i)).not.toBeInTheDocument();
        });
    });

    it('reconciles guest signup on confirm match', async () => {
        (global.fetch as any)
            .mockResolvedValueOnce({ ok: true, json: async () => mockCombinedSignups })
            .mockResolvedValueOnce({ ok: true, json: async () => mockExplorers })
            .mockResolvedValueOnce({ ok: false, json: async () => ({}) })
            .mockResolvedValueOnce({ ok: true, json: async () => ({ reconciled: true }) });

        render(<SignupsBoard />);

        await waitFor(() => {
            expect(screen.getByRole('button', { name: /Signups Table/i })).toBeInTheDocument();
        });
        fireEvent.click(screen.getByRole('button', { name: /Signups Table/i }));

        await waitFor(() => {
            expect(screen.getByText('Alice Smith')).toBeInTheDocument();
        });

        fireEvent.click(screen.getByText('Alice Smith'));
        fireEvent.click(screen.getByRole('button', { name: /Overview \(/i }));

        await waitFor(() => {
            expect(screen.getByRole('button', { name: /Confirm Match/i })).toBeInTheDocument();
        });

        fireEvent.click(screen.getByRole('button', { name: /Confirm Match/i }));

        await waitFor(() => {
            expect(global.fetch).toHaveBeenCalledWith(
                expect.stringContaining('/signups/reconcile'),
                expect.objectContaining({
                    method: 'POST',
                    body: expect.stringContaining('"scout_id":30001')
                })
            );
        });
    });

    it('unlinks matched explorer and displays conflict error if assigned to team', async () => {
        (global.fetch as any)
            .mockResolvedValueOnce({ ok: true, json: async () => mockCombinedSignups })
            .mockResolvedValueOnce({ ok: true, json: async () => mockExplorers })
            .mockResolvedValueOnce({ ok: false, json: async () => ({}) })
            .mockResolvedValueOnce({
                ok: false,
                status: 409,
                json: async () => ({ message: 'Cannot unlink explorer who is currently assigned to a team.' })
            });

        render(<SignupsBoard />);

        await waitFor(() => {
            expect(screen.getByRole('button', { name: /Signups Table/i })).toBeInTheDocument();
        });
        fireEvent.click(screen.getByRole('button', { name: /Signups Table/i }));

        await waitFor(() => {
            expect(screen.getAllByText('Mary Jones').length).toBeGreaterThan(0);
        });

        // Open matched signup Mary Jones
        fireEvent.click(screen.getAllByText('Mary Jones')[0]);
        fireEvent.click(screen.getByRole('button', { name: /Overview \(/i }));

        await waitFor(() => {
            expect(screen.getByRole('button', { name: /Unlink OSM Profile/i })).toBeInTheDocument();
        });

        fireEvent.click(screen.getByRole('button', { name: /Unlink OSM Profile/i }));

        await waitFor(() => {
            expect(screen.getByText(/Cannot unlink explorer who is currently assigned to a team/i)).toBeInTheDocument();
        });
    });

    it('closes inspector when close button is clicked', async () => {
        (global.fetch as any)
            .mockResolvedValueOnce({ ok: true, json: async () => mockCombinedSignups })
            .mockResolvedValueOnce({ ok: true, json: async () => mockExplorers });

        render(<SignupsBoard />);

        await waitFor(() => {
            expect(screen.getByRole('button', { name: /Signups Table/i })).toBeInTheDocument();
        });
        fireEvent.click(screen.getByRole('button', { name: /Signups Table/i }));

        await waitFor(() => {
            expect(screen.getAllByText('Mary Jones').length).toBeGreaterThan(0);
        });

        fireEvent.click(screen.getAllByText('Mary Jones')[0]);

        await waitFor(() => {
            expect(screen.getByRole('dialog', { name: /Explorer 360 Drawer/i })).toBeInTheDocument();
        });

        // Find the close button
        const closeBtn = screen.getByRole('button', { name: /Close Explorer 360/i });
        fireEvent.click(closeBtn);

        await waitFor(() => {
            expect(screen.queryByRole('dialog', { name: /Explorer 360 Drawer/i })).not.toBeInTheDocument();
        });
    });

    it('renders without forbidden inline structural styles across both Dashboard and Table tabs', async () => {
        (global.fetch as any)
            .mockResolvedValueOnce({ ok: true, json: async () => mockCombinedSignups })
            .mockResolvedValueOnce({ ok: true, json: async () => mockExplorers });

        const { container } = render(<SignupsBoard />);
        await waitFor(() => expect(screen.getByText(/Cumulative Signups by Week/i)).toBeInTheDocument());

        const checkNoForbiddenInlineStyles = () => {
            const elementsWithStyle = container.querySelectorAll('[style]');
            elementsWithStyle.forEach((el) => {
                const styleAttr = el.getAttribute('style') || '';
                const forbiddenStyles = ['display', 'margin', 'padding', 'flex', 'grid', 'position', 'left', 'top', 'right', 'bottom', 'gap', 'border-radius', 'border:'];
                forbiddenStyles.forEach((prop) => {
                    expect(styleAttr).not.toContain(prop);
                });
            });
        };

        // Check Dashboard tab
        checkNoForbiddenInlineStyles();

        // Switch to Signups Table tab and check again
        fireEvent.click(screen.getByRole('button', { name: /Signups Table/i }));
        await waitFor(() => expect(screen.getAllByText('Mary Jones').length).toBeGreaterThan(0));
        checkNoForbiddenInlineStyles();
    });

    it('does not render First Aid column in table but displays it in the inspector panel', async () => {
        (global.fetch as any)
            .mockResolvedValueOnce({ ok: true, json: async () => mockCombinedSignups })
            .mockResolvedValueOnce({ ok: true, json: async () => mockExplorers });

        render(<SignupsBoard />);

        await waitFor(() => {
            expect(screen.getByRole('button', { name: /Signups Table/i })).toBeInTheDocument();
        });
        fireEvent.click(screen.getByRole('button', { name: /Signups Table/i }));

        await waitFor(() => {
            expect(screen.getAllByText('Mary Jones').length).toBeGreaterThan(0);
        });

        // Ensure "First Aid" table header is not in the document
        expect(screen.queryByRole('columnheader', { name: /First Aid/i })).not.toBeInTheDocument();

        // Open Inspector for Mary Jones and switch to Teams & Training tab
        fireEvent.click(screen.getAllByText('Mary Jones')[0]);
        expect(await screen.findByTestId('inspector-entry-expedition_20')).toBeInTheDocument();
        fireEvent.click(screen.getByRole('button', { name: /Teams & Training/i }));

        await waitFor(() => {
            // First Aid Level should be in the drawer
            expect(screen.getByText(/First Aid Level:/i)).toBeInTheDocument();
            expect(screen.getByText('first_response')).toBeInTheDocument();
        });
    });

    it('renders the Signups Dashboard with breakdowns, anomaly summaries, and weekly cumulative chart', async () => {
        const dashboardSignups = [
            ...mockCombinedSignups,
            // Duplicate bronze participant signup for Mary Jones (scout_id 30003)
            {
                ...mockCombinedSignups[0],
                id: 15,
                created_at: '2026-06-20 10:00:00',
            },
            // Biking expedition signup for Bob Smith
            {
                ...mockCombinedSignups[3],
                id: 21,
                scout_id: 30002,
                explorer_first_name: 'Bob',
                explorer_last_name: 'Smith',
                dofe_level: 'gold',
                expedition_preferences: { exped_type: 'Biking' },
                created_at: '2026-06-21 12:00:00',
            }
        ];

        (global.fetch as any)
            .mockResolvedValueOnce({ ok: true, json: async () => dashboardSignups })
            .mockResolvedValueOnce({ ok: true, json: async () => mockExplorers });

        render(<SignupsBoard />);

        await waitFor(() => {
            expect(screen.getByTestId('card-signups-by-level')).toBeInTheDocument();
            expect(screen.getByTestId('dashboard-kpi-strip')).toBeInTheDocument();
            expect(screen.getByTestId('kpi-unique-explorers')).toBeInTheDocument();
            expect(screen.getByTestId('kpi-participant-places')).toBeInTheDocument();
            expect(screen.getByTestId('kpi-expedition-signups')).toBeInTheDocument();
            expect(screen.getByTestId('kpi-anomalies-triage')).toBeInTheDocument();
            expect(screen.getByText(/Signups by DofE Level/i)).toBeInTheDocument();
            expect(screen.getByTestId('card-level-bronze')).toBeInTheDocument();
            expect(screen.getByTestId('card-level-silver')).toBeInTheDocument();
            expect(screen.getByTestId('card-level-gold')).toBeInTheDocument();
            expect(screen.getByText(/Cumulative Signups by Week/i)).toBeInTheDocument();
        });
        expect(document.querySelectorAll('.ems-dashboard-progress').length).toBe(0);
        // Row 2 widgets removed entirely
        expect(screen.queryByText(/Signups by Expedition Type/i)).not.toBeInTheDocument();
        expect(screen.queryByTestId('card-duplicates')).not.toBeInTheDocument();
        expect(screen.queryByTestId('card-unmatched-osm')).not.toBeInTheDocument();

        // Verify Bronze / Silver / Gold award logos and card headings
        expect((screen.getByAltText('Bronze Award Logo') as HTMLImageElement).src).toContain('dofe_logo_bronze.png');
        expect((screen.getByAltText('Silver Award Logo') as HTMLImageElement).src).toContain('dofe_logo_silver.png');
        expect((screen.getByAltText('Gold Award Logo') as HTMLImageElement).src).toContain('dofe_logo_gold.png');
        expect(screen.getByTestId('card-level-bronze')).toHaveTextContent(/Bronze/i);
        expect(screen.getByTestId('card-level-bronze')).toHaveTextContent(/Both:\s*1/i);
        expect(screen.getByTestId('card-level-bronze')).toHaveTextContent(/Anomalies/i);
        expect(screen.getByTestId('card-level-silver')).toHaveTextContent(/Silver/i);
        expect(screen.getByTestId('card-level-gold')).toHaveTextContent(/Gold/i);

        // Verify KPI strip & breakdowns (unique explorers, not raw form count)
        expect(screen.getByTestId('metric-type-total')).toHaveTextContent('4');
        expect(screen.getByTestId('metric-type-participant')).toHaveTextContent('3');
        expect(screen.getByTestId('metric-type-expedition')).toHaveTextContent('2');
        expect(screen.getByTestId('metric-anomalies-total')).toHaveTextContent('4');
        expect(screen.getByTestId('metric-level-bronze')).toHaveTextContent('2');
        expect(screen.getByTestId('metric-level-silver')).toHaveTextContent('1');
        expect(screen.getByTestId('metric-level-gold')).toHaveTextContent('1');
        expect(screen.getByTestId('metric-level-bronze-hillwalking')).toHaveTextContent('1');
        expect(screen.getByTestId('metric-level-gold-biking')).toHaveTextContent('1');
        expect(screen.getByTestId('metric-level-bronze-paddling')).toHaveTextContent('0');

        // Verify unified SignupAnomalyService anomaly pills (non-zero shown, zero-count hidden)
        expect(screen.getByTestId('metric-anomaly-place_without_expedition-bronze')).toHaveTextContent('1');
        expect(screen.getByTestId('metric-anomaly-place_without_expedition-silver')).toHaveTextContent('1');
        expect(screen.queryByTestId('metric-anomaly-place_without_expedition-gold')).not.toBeInTheDocument();

        expect(screen.getByTestId('metric-anomaly-expedition_without_place-gold')).toHaveTextContent('1');
        expect(screen.queryByTestId('metric-anomaly-expedition_without_place-bronze')).not.toBeInTheDocument();
        expect(screen.queryByTestId('metric-anomaly-expedition_without_place-silver')).not.toBeInTheDocument();

        expect(screen.getByTestId('metric-anomaly-duplicate_signup-bronze')).toHaveTextContent('1');
        expect(screen.queryByTestId('metric-anomaly-duplicate_signup-silver')).not.toBeInTheDocument();

        // Participant-only signups do not trigger unmatched_osm; Bob Smith (gold, scout_id 30002, is_synced_osm 1) is synced
        expect(screen.queryByTestId('metric-anomaly-unmatched_osm-bronze')).not.toBeInTheDocument();
        expect(screen.queryByTestId('metric-anomaly-unmatched_osm-silver')).not.toBeInTheDocument();

        // Verify cumulative chart renders 2 lines and a legend (Participant Place and Expedition Preference) without a Signup Type filter
        expect(screen.queryByLabelText(/Chart Signup Type/i)).not.toBeInTheDocument();
        expect(screen.getByTestId('chart-legend')).toBeInTheDocument();
        expect(screen.getByTestId('chart-legend-participant')).toHaveTextContent(/Participant Place/i);
        expect(screen.getByTestId('chart-legend-expedition')).toHaveTextContent(/Expedition Preference/i);
        expect(screen.getByTestId('chart-line-participant')).toBeInTheDocument();
        expect(screen.getByTestId('chart-line-expedition')).toBeInTheDocument();
        expect(screen.getByTestId('chart-cumulative-participant')).toHaveTextContent('4');
        expect(screen.getByTestId('chart-cumulative-expedition')).toHaveTextContent('2');

        // Filter cumulative chart by Level
        const chartLevelSelect = screen.getByLabelText(/Chart Level/i);
        fireEvent.change(chartLevelSelect, { target: { value: 'silver' } });
        expect(screen.getByTestId('chart-cumulative-participant')).toHaveTextContent('1');
        expect(screen.getByTestId('chart-cumulative-expedition')).toHaveTextContent('0');

        // Click a non-zero anomaly pill on Bronze card -> switches to Anomalies & Chasers pre-filtered to Bronze + that anomaly
        fireEvent.click(screen.getByTestId('metric-anomaly-place_without_expedition-bronze'));
        await waitFor(() => {
            expect(screen.getByText(/Anomalies & Chasers \(1 Explorers\)/i)).toBeInTheDocument();
            expect(screen.getByText('Alice Smith')).toBeInTheDocument();
            expect(screen.queryByText('Charlie Smith')).not.toBeInTheDocument();
        });

        // Switch back to Dashboard and click Participant Places KPI card to drill down to Signups Table
        fireEvent.click(screen.getByRole('button', { name: /Dashboard/i }));
        await waitFor(() => {
            expect(screen.getByTestId('kpi-participant-places')).toBeInTheDocument();
        });
        fireEvent.click(screen.getByTestId('kpi-participant-places'));

        await waitFor(() => {
            expect(screen.getByText('Alice Smith')).toBeInTheDocument();
            expect(screen.getByText('Charlie Smith')).toBeInTheDocument();
            expect(screen.getByText('Mary Jones')).toBeInTheDocument();
            expect(screen.queryByText('Bob Smith')).not.toBeInTheDocument();
        });

        // Switch back to Dashboard and click Expedition Sign-ups KPI card
        fireEvent.click(screen.getByRole('button', { name: /Dashboard/i }));
        await waitFor(() => {
            expect(screen.getByTestId('kpi-expedition-signups')).toBeInTheDocument();
        });
        fireEvent.click(screen.getByTestId('kpi-expedition-signups'));

        await waitFor(() => {
            expect(screen.getByText('Bob Smith')).toBeInTheDocument();
            expect(screen.getByText('Mary Jones')).toBeInTheDocument();
            expect(screen.queryByText('Alice Smith')).not.toBeInTheDocument();
        });
    });

    it('shows cross-level dual submission footnote when level explorer sum exceeds Unique Explorers', async () => {
        const dualLevelSignups = [
            ...mockCombinedSignups,
            {
                ...mockCombinedSignups[0],
                id: 99,
                dofe_level: 'silver', // Mary Jones now has both Bronze and Silver
                created_at: '2026-06-25 10:00:00',
            },
        ];

        (global.fetch as any)
            .mockResolvedValueOnce({ ok: true, json: async () => dualLevelSignups })
            .mockResolvedValueOnce({ ok: true, json: async () => mockExplorers });

        render(<SignupsBoard />);

        await waitFor(() => {
            expect(screen.getByTestId('cross-level-footnote')).toHaveTextContent(
                /Level totals \(4\) exceed Unique Explorers \(3\) because 1 explorer has submissions across multiple award levels/i
            );
        });
    });

    it('displays Expedition Type column in Signups Table and filters by expedition type', async () => {
        const signupsWithExpedTypes = [
            ...mockCombinedSignups,
            {
                ...mockCombinedSignups[3],
                id: 22,
                scout_id: 30002,
                explorer_first_name: 'Bob',
                explorer_last_name: 'Smith',
                dofe_level: 'gold',
                expedition_preferences: { exped_type: 'Biking' },
                created_at: '2026-06-14 10:00:00',
            }
        ];

        (global.fetch as any)
            .mockResolvedValueOnce({ ok: true, json: async () => signupsWithExpedTypes })
            .mockResolvedValueOnce({ ok: true, json: async () => mockExplorers });

        render(<SignupsBoard />);

        await waitFor(() => {
            expect(screen.getByRole('button', { name: /Signups Table/i })).toBeInTheDocument();
        });
        fireEvent.click(screen.getByRole('button', { name: /Signups Table/i }));

        await waitFor(() => {
            expect(screen.getByRole('columnheader', { name: /Expedition Type/i })).toBeInTheDocument();
            expect(screen.getAllByText(/Hillwalking/i).length).toBeGreaterThan(0);
            expect(screen.getAllByText(/Biking/i).length).toBeGreaterThan(0);
        });

        // Filter by Expedition Type = Hillwalking
        const expedTypeSelect = screen.getByLabelText(/Expedition Type:/i);
        fireEvent.change(expedTypeSelect, { target: { value: 'hillwalking' } });

        await waitFor(() => {
            expect(screen.getByText('Mary Jones')).toBeInTheDocument();
            expect(screen.queryByText('Bob Smith')).not.toBeInTheDocument();
            expect(screen.queryByText('Alice Smith')).not.toBeInTheDocument();
        });
    });

    it('updates the selected unit on a signup entry and syncs paired signups for the same explorer', async () => {
        (global as any).window.emsSignupsBoard = {
            ...mockConfig,
            units: [
                { unit_id: 10, short_code: 'Kelso', name: 'Kelso ESU', leader_email: 'leader@kelso.scouts.org.uk' },
                { unit_id: 20, short_code: 'TW-Peebles', name: 'Peebles ESU', leader_email: 'leader@peebles.scouts.org' },
            ],
        };

        const updatedSignups = mockCombinedSignups.map((s) =>
            s.scout_id === 30003
                ? { ...s, unit_id: 20, unit_name: 'TW-Peebles', leader_email: 'leader@peebles.scouts.org' }
                : s
        );

        (global.fetch as any)
            .mockResolvedValueOnce({ ok: true, json: async () => mockCombinedSignups })
            .mockResolvedValueOnce({ ok: true, json: async () => mockExplorers })
            .mockResolvedValueOnce({ ok: false, json: async () => ({}) })
            .mockResolvedValueOnce({
                ok: true,
                json: async () => ({
                    updated: true,
                    unit_id: 20,
                    unit_name: 'TW-Peebles',
                    leader_email: 'leader@peebles.scouts.org',
                }),
            })
            .mockResolvedValueOnce({ ok: true, json: async () => updatedSignups })
            .mockResolvedValueOnce({ ok: true, json: async () => mockExplorers });

        render(<SignupsBoard />);

        await waitFor(() => {
            expect(screen.getByRole('button', { name: /Signups Table/i })).toBeInTheDocument();
        });
        fireEvent.click(screen.getByRole('button', { name: /Signups Table/i }));

        await waitFor(() => {
            expect(screen.getAllByText('Mary Jones').length).toBeGreaterThan(0);
        });

        // Click Mary Jones's expedition signup row
        fireEvent.click(screen.getAllByText('Mary Jones')[0]);

        await waitFor(() => {
            expect(screen.getAllByLabelText(/Change Unit/i).length).toBeGreaterThan(0);
        });

        fireEvent.change(screen.getAllByLabelText(/Change Unit/i)[0], { target: { value: '20' } });
        fireEvent.click(screen.getByRole('button', { name: 'Save Changes' }));

        await waitFor(() => {
            expect(global.fetch).toHaveBeenCalledWith(
                expect.stringContaining('/signups/unit'),
                expect.objectContaining({
                    method: 'POST',
                    body: expect.stringContaining('"unit_id":20'),
                })
            );
        });

        await waitFor(() => {
            expect(screen.getAllByText('TW-Peebles').length).toBeGreaterThanOrEqual(2);
        });
    });

    it('renders rows indexed by person and level with Participant Place and Expedition Signup columns and allows switching entries in the inspector', async () => {
        const signupsWithMultiLevelMary = [
            ...mockCombinedSignups,
            {
                id: 30,
                type: 'participant',
                scout_id: 30003,
                parent_user_id: 4,
                unit_name: 'Kelso',
                explorer_first_name: 'Mary',
                explorer_last_name: 'Jones',
                explorer_email: 'mary@example.com',
                parent_email: 'parent2@example.com',
                leader_email: 'leader@example.com',
                dofe_level: 'silver',
                dob: '2010-05-15',
                dofe_registered: 'n',
                dofe_number: null,
                bronze_completion: null,
                silver_completion: null,
                signup_status: 'submitted',
                payment_status: 'paid',
                form_submission_id: 1239,
                is_synced_osm: 1,
                created_at: '2026-06-13 20:04:00',
            },
        ];

        (global.fetch as any)
            .mockResolvedValueOnce({ ok: true, json: async () => signupsWithMultiLevelMary })
            .mockResolvedValueOnce({ ok: true, json: async () => mockExplorers });

        render(<SignupsBoard />);

        await waitFor(() => {
            expect(screen.getByRole('button', { name: /Signups Table/i })).toBeInTheDocument();
        });
        fireEvent.click(screen.getByRole('button', { name: /Signups Table/i }));

        await waitFor(() => {
            expect(screen.getByRole('columnheader', { name: /Participant Place/i })).toBeInTheDocument();
            expect(screen.getByRole('columnheader', { name: /Expedition Signup/i })).toBeInTheDocument();
        });

        // Mary Jones has Bronze (id 10 & 20) and Silver (id 30), so she should appear on 2 table rows
        const maryCells = screen.getAllByText('Mary Jones');
        expect(maryCells).toHaveLength(2);

        // Check rows for Mary Jones
        const maryRows = maryCells.map((c) => c.closest('tr')!);
        const bronzeRow = maryRows.find((r) => r.textContent?.includes('bronze'))!;
        const silverRow = maryRows.find((r) => r.textContent?.includes('silver'))!;
        expect(bronzeRow).toBeDefined();
        expect(silverRow).toBeDefined();

        // Bronze row has participant place and expedition signup
        expect(bronzeRow.textContent).toContain('✓');
        // Silver row has participant place and no expedition signup
        expect(silverRow.textContent).toContain('—');

        // Click Mary Jones's Bronze row to open the drawer showing her entries
        fireEvent.click(bronzeRow);

        await waitFor(() => {
            expect(screen.getByTestId('inspector-entry-participant_10')).toBeInTheDocument();
            expect(screen.getByTestId('inspector-entry-expedition_20')).toBeInTheDocument();
        });

        fireEvent.click(screen.getByRole('button', { name: /Teams & Training/i }));

        await waitFor(() => {
            expect(screen.getByText(/First Aid Level:/i)).toBeInTheDocument();
            expect(screen.getByText('first_response')).toBeInTheDocument();
        });

        fireEvent.click(screen.getByRole('button', { name: /Sign-ups \(/i }));

        await waitFor(() => {
            expect(screen.getByTestId('inspector-entry-participant_10')).toBeInTheDocument();
        });

        // Also test switching Form Type filter from expedition to participant
        const typeSelect = screen.getByLabelText(/Form Type:/i);
        fireEvent.change(typeSelect, { target: { value: 'expedition' } });
        await waitFor(() => {
            expect(screen.getAllByText('Mary Jones').length).toBeGreaterThan(0);
        });
        fireEvent.change(typeSelect, { target: { value: 'participant' } });
        await waitFor(() => {
            expect(screen.getAllByText('Mary Jones').length).toBeGreaterThan(0);
            expect(screen.getByText('Alice Smith')).toBeInTheDocument();
        });
    });

    it('allows searching explorers by first name, last name, or full name in the signups table', async () => {
        (global.fetch as any)
            .mockResolvedValueOnce({ ok: true, json: async () => mockCombinedSignups })
            .mockResolvedValueOnce({ ok: true, json: async () => mockExplorers });

        render(<SignupsBoard />);

        const tableTab = await screen.findByRole('button', { name: /Signups Table/i });
        fireEvent.click(tableTab);

        await waitFor(() => {
            expect(screen.getByText('Mary Jones')).toBeInTheDocument();
            expect(screen.getByText('Alice Smith')).toBeInTheDocument();
            expect(screen.getByText('Charlie Smith')).toBeInTheDocument();
        });

        const searchInput = screen.getByLabelText(/Search Explorer:/i);
        fireEvent.change(searchInput, { target: { value: 'Alice' } });

        await waitFor(() => {
            expect(screen.getByText('Alice Smith')).toBeInTheDocument();
            expect(screen.queryByText('Mary Jones')).not.toBeInTheDocument();
            expect(screen.queryByText('Charlie Smith')).not.toBeInTheDocument();
        });

        // Search full name
        fireEvent.change(searchInput, { target: { value: 'Charlie Smith' } });
        await waitFor(() => {
            expect(screen.getByText('Charlie Smith')).toBeInTheDocument();
            expect(screen.queryByText('Alice Smith')).not.toBeInTheDocument();
        });

        // Clear search
        fireEvent.change(searchInput, { target: { value: '' } });
        await waitFor(() => {
            expect(screen.getByText('Mary Jones')).toBeInTheDocument();
            expect(screen.getByText('Alice Smith')).toBeInTheDocument();
            expect(screen.getByText('Charlie Smith')).toBeInTheDocument();
        });
    });

    it('allows filtering signups by district', async () => {
        (global.fetch as any)
            .mockResolvedValueOnce({ ok: true, json: async () => mockCombinedSignups })
            .mockResolvedValueOnce({ ok: true, json: async () => mockExplorers });

        (global as any).window.emsSignupsBoard.units = [
            { name: 'Kelso', district: 'Borders' },
            { name: 'Selkirk', district: 'Tweeddale' },
        ];

        render(<SignupsBoard />);
        const tableTab = await screen.findByRole('button', { name: /Signups Table/i });
        fireEvent.click(tableTab);

        await waitFor(() => {
            expect(screen.getByText('Mary Jones')).toBeInTheDocument();
        });

        const districtSelect = screen.getByLabelText(/Filter District:/i);
        fireEvent.change(districtSelect, { target: { value: 'Borders' } });

        await waitFor(() => {
            expect(screen.getByText('Mary Jones')).toBeInTheDocument();
            expect(screen.queryByText('Alice Smith')).not.toBeInTheDocument();
            expect(screen.queryByText('Charlie Smith')).not.toBeInTheDocument();
        });
    });

    it('offers 1-click sync when a companion registration is already matched to OSM', async () => {
        const signupsWithPartialMatch = [
            {
                id: 50,
                type: 'participant',
                scout_id: 30003,
                explorer_first_name: 'Emma',
                explorer_last_name: 'Watson',
                explorer_email: 'emma@example.com',
                parent_email: 'parent@example.com',
                unit_name: 'Kelso',
                dofe_level: 'bronze',
                signup_status: 'submitted',
                created_at: '2026-06-13 20:00:00',
            },
            {
                id: 51,
                type: 'expedition',
                scout_id: 0,
                explorer_first_name: 'Emma',
                explorer_last_name: 'Watson',
                explorer_email: 'emma@example.com',
                parent_email: 'parent@example.com',
                unit_name: 'Kelso',
                dofe_level: 'bronze',
                expedition_preferences: { exped_type: 'Hillwalking' },
                signup_status: 'submitted',
                created_at: '2026-06-13 20:05:00',
            },
        ];

        (global.fetch as any)
            .mockResolvedValueOnce({ ok: true, json: async () => signupsWithPartialMatch })
            .mockResolvedValueOnce({ ok: true, json: async () => mockExplorers })
            .mockResolvedValueOnce({ ok: false, json: async () => ({}) })
            .mockResolvedValueOnce({ ok: true, json: async () => ({ reconciled: true }) });

        render(<SignupsBoard />);
        const tableTab = await screen.findByRole('button', { name: /Signups Table/i });
        fireEvent.click(tableTab);

        await waitFor(() => {
            expect(screen.getByText('Emma Watson')).toBeInTheDocument();
        });

        // Click row to open Inspector
        fireEvent.click(screen.getByText('Emma Watson'));

        const expedCard = await screen.findByTestId('inspector-entry-expedition_51');

        await waitFor(() => {
            expect(within(expedCard).getByText(/Paired registration is already linked to OSM/i)).toBeInTheDocument();
            expect(within(expedCard).getByRole('button', { name: /Sync with Paired OSM Record/i })).toBeInTheDocument();
        });

        // Click 1-click sync
        fireEvent.click(within(expedCard).getByRole('button', { name: /Sync with Paired OSM Record/i }));

        await waitFor(() => {
            expect(global.fetch).toHaveBeenCalledWith(
                expect.stringContaining('/signups/reconcile'),
                expect.objectContaining({
                    method: 'POST',
                    body: JSON.stringify({
                        signup_id: 51,
                        signup_type: 'expedition',
                        scout_id: 30003,
                    }),
                })
            );
        });
    });

    it('updates signup level directly from inspector dropdown and shows transient green tick', async () => {
        (global as any).window.emsSignupsBoard = {
            ...mockConfig,
            units: [
                { unit_id: 10, short_code: 'Kelso', name: 'Kelso ESU', leader_email: 'leader@kelso.scouts.org.uk' },
                { unit_id: 20, short_code: 'TW-Peebles', name: 'Peebles ESU', leader_email: 'leader@peebles.scouts.org' },
            ],
        };

        (global.fetch as any)
            .mockResolvedValueOnce({ ok: true, json: async () => mockCombinedSignups })
            .mockResolvedValueOnce({ ok: true, json: async () => mockExplorers })
            .mockResolvedValueOnce({ ok: false, json: async () => ({}) });

        render(<SignupsBoard />);

        // Wait for board to load and switch to Signups Table tab
        const tableTabBtn = await screen.findByRole('button', { name: /Signups Table/i });
        fireEvent.click(tableTabBtn);
        await waitFor(() => expect(screen.getAllByText('Mary Jones').length).toBeGreaterThan(0));

        // Open Inspector for Mary Jones by clicking row
        const row = screen.getAllByText('Mary Jones')[0].closest('tr')!;
        fireEvent.click(row);

        // Level dropdown should exist in inspector
        const levelSelects = await screen.findAllByRole('combobox', { name: /Change Level/i });
        const levelSelect = levelSelects[0];
        expect(levelSelect).toBeInTheDocument();

        // Mock level update response
        (global.fetch as any).mockResolvedValueOnce({
            ok: true,
            json: async () => ({ updated: true, dofe_level: 'silver' })
        }).mockResolvedValueOnce({ ok: true, json: async () => mockCombinedSignups })
          .mockResolvedValueOnce({ ok: true, json: async () => mockExplorers });

        // Change level to silver and save
        fireEvent.change(levelSelect, { target: { value: 'silver' } });
        fireEvent.click(screen.getByRole('button', { name: 'Save Changes' }));

        await waitFor(() => {
            expect(global.fetch).toHaveBeenCalledWith(
                expect.stringContaining('/signups/level'),
                expect.objectContaining({
                    method: 'POST',
                    body: expect.stringContaining('"dofe_level":"silver"'),
                })
            );
            // Inline success checkmark
            expect(screen.getAllByTestId('level-save-success').length).toBeGreaterThan(0);
        });
    });

    it('updates signup unit directly on dropdown change without an Update Unit button and shows transient green tick', async () => {
        (global as any).window.emsSignupsBoard = {
            ...mockConfig,
            units: [
                { unit_id: 10, short_code: 'Kelso', name: 'Kelso ESU', leader_email: 'leader@kelso.scouts.org.uk' },
                { unit_id: 20, short_code: 'TW-Peebles', name: 'Peebles ESU', leader_email: 'leader@peebles.scouts.org' },
            ],
        };

        (global.fetch as any)
            .mockResolvedValueOnce({ ok: true, json: async () => mockCombinedSignups })
            .mockResolvedValueOnce({ ok: true, json: async () => mockExplorers })
            .mockResolvedValueOnce({ ok: false, json: async () => ({}) });

        render(<SignupsBoard />);

        // Wait for board to load and switch to Signups Table tab
        const tableTabBtn = await screen.findByRole('button', { name: /Signups Table/i });
        fireEvent.click(tableTabBtn);
        await waitFor(() => expect(screen.getAllByText('Mary Jones').length).toBeGreaterThan(0));

        // Open Inspector for Mary Jones by clicking row
        const row = screen.getAllByText('Mary Jones')[0].closest('tr')!;
        fireEvent.click(row);

        // Unit dropdown should exist in inspector
        const unitSelects = await screen.findAllByRole('combobox', { name: /Change Unit/i });
        const unitSelect = unitSelects[0];
        expect(unitSelect).toBeInTheDocument();

        // Update Unit button should NOT exist
        expect(screen.queryByRole('button', { name: /Update Unit/i })).not.toBeInTheDocument();

        // Mock unit update response
        (global.fetch as any).mockResolvedValueOnce({
            ok: true,
            json: async () => ({ updated: true, unit_id: 20, unit_name: 'TW-Peebles', leader_email: 'leader@peebles.scouts.org' })
        }).mockResolvedValueOnce({ ok: true, json: async () => mockCombinedSignups })
          .mockResolvedValueOnce({ ok: true, json: async () => mockExplorers });

        // Change unit to Peebles (20) and save
        fireEvent.change(unitSelect, { target: { value: '20' } });
        fireEvent.click(screen.getByRole('button', { name: 'Save Changes' }));

        await waitFor(() => {
            expect(global.fetch).toHaveBeenCalledWith(
                expect.stringContaining('/signups/unit'),
                expect.objectContaining({
                    method: 'POST',
                    body: expect.stringContaining('"unit_id":20'),
                })
            );
            // Inline success checkmark
            expect(screen.getAllByTestId('unit-save-success').length).toBeGreaterThan(0);
        });
    });

    it('renders the DofE number field in the inspector panel as read-only', async () => {
        (global as any).window.emsSignupsBoard = mockConfig;
        (global.fetch as any)
            .mockResolvedValueOnce({ ok: true, json: async () => mockCombinedSignups })
            .mockResolvedValueOnce({ ok: true, json: async () => mockExplorers });

        render(<SignupsBoard />);

        // Wait for board to load and switch to Signups Table tab
        const tableTabBtn = await screen.findByRole('button', { name: /Signups Table/i });
        fireEvent.click(tableTabBtn);
        await waitFor(() => expect(screen.getAllByText('Mary Jones').length).toBeGreaterThan(0));

        // Open Inspector for Mary Jones by clicking row
        const row = screen.getAllByText('Mary Jones')[0].closest('tr')!;
        fireEvent.click(row);

        // eDofE Number should be rendered as a clean read-only key-value display (not an editable input)
        const dofeDisplays = await screen.findAllByTestId(/drawer-dofe-num-/);
        expect(dofeDisplays[0]).toBeInTheDocument();
        expect(dofeDisplays[0].querySelector('input')).toBeNull();
    });

    it('displays dedicated ASN column with status pills for unreviewed, validated, rejected, and none', async () => {
        (global as any).window.emsSignupsBoard = mockConfig;
        const asnSignups = [
            {
                id: 101,
                type: 'expedition',
                scout_id: 4001,
                parent_user_id: 1,
                unit_name: 'Kelso',
                explorer_first_name: 'Alice',
                explorer_last_name: 'Smith',
                dofe_level: 'silver',
                additional_support_needs: 'Requires inhaler',
                asn_validated: null,
                signup_status: 'submitted',
                created_at: '2026-06-13 20:00:00',
            },
            {
                id: 102,
                type: 'expedition',
                scout_id: 4002,
                parent_user_id: 2,
                unit_name: 'Selkirk',
                explorer_first_name: 'Bob',
                explorer_last_name: 'Jones',
                dofe_level: 'silver',
                additional_support_needs: 'No',
                asn_validated: 0,
                signup_status: 'submitted',
                created_at: '2026-06-13 20:01:00',
            },
            {
                id: 103,
                type: 'expedition',
                scout_id: 4003,
                parent_user_id: 3,
                unit_name: 'Peebles',
                explorer_first_name: 'Charlie',
                explorer_last_name: 'Brown',
                dofe_level: 'silver',
                additional_support_needs: 'Mild asthma',
                asn_validated: 1,
                signup_status: 'submitted',
                created_at: '2026-06-13 20:02:00',
            },
            {
                id: 104,
                type: 'expedition',
                scout_id: 4004,
                parent_user_id: 4,
                unit_name: 'Hawick',
                explorer_first_name: 'David',
                explorer_last_name: 'Clark',
                dofe_level: 'silver',
                additional_support_needs: '',
                asn_validated: null,
                signup_status: 'submitted',
                created_at: '2026-06-13 20:03:00',
            },
        ];

        (global.fetch as any)
            .mockResolvedValueOnce({ ok: true, json: async () => asnSignups })
            .mockResolvedValueOnce({ ok: true, json: async () => [] });

        render(<SignupsBoard />);

        const tableTabBtn = await screen.findByRole('button', { name: /Signups Table/i });
        fireEvent.click(tableTabBtn);

        await waitFor(() => {
            expect(screen.getByRole('columnheader', { name: /ASN/i })).toBeInTheDocument();
            expect(screen.getByText('Alice Smith')).toBeInTheDocument();
        });

        // Alice Smith row -> amber pill with ?
        const aliceRow = screen.getByText('Alice Smith').closest('tr')!;
        const alicePill = within(aliceRow).getByTestId('asn-pill-pending');
        expect(alicePill).toHaveClass('ems-pill--asn-pending');
        expect(alicePill).toHaveTextContent('?');

        // Bob Jones row (asn_validated = 0) -> green pill with ✓ (No Action Needed)
        const bobRow = screen.getByText('Bob Jones').closest('tr')!;
        const bobPill = within(bobRow).getByTestId('asn-pill-no-action');
        expect(bobPill).toHaveClass('ems-pill--asn-no-action');
        expect(bobPill).toHaveTextContent('✓');

        // Charlie Brown row (asn_validated = 1) -> red pill with ! (Action Needed)
        const charlieRow = screen.getByText('Charlie Brown').closest('tr')!;
        const charliePill = within(charlieRow).getByTestId('asn-pill-action');
        expect(charliePill).toHaveClass('ems-pill--asn-action');
        expect(charliePill).toHaveTextContent('!');

        // David Clark row -> shows — in ASN column
        const davidRow = screen.getByText('David Clark').closest('tr')!;
        const cells = within(davidRow).getAllByRole('cell');
        // ASN column is 7th cell (0: sync, 1: name, 2: level, 3: place, 4: exped, 5: type, 6: ASN, 7: unit, ...)
        expect(cells[6]).toHaveTextContent('—');
    });

    it('opens ASN Leader Validation modal when clicking ASN pill in table and submits validation', async () => {
        (global as any).window.emsSignupsBoard = mockConfig;
        const asnSignups = [
            {
                id: 101,
                type: 'expedition',
                scout_id: 4001,
                parent_user_id: 1,
                unit_name: 'Kelso',
                explorer_first_name: 'Alice',
                explorer_last_name: 'Smith',
                dofe_level: 'silver',
                additional_support_needs: 'Requires inhaler',
                asn_validated: null,
                signup_status: 'submitted',
                created_at: '2026-06-13 20:00:00',
            },
        ];

        (global.fetch as any)
            .mockResolvedValueOnce({ ok: true, json: async () => asnSignups })
            .mockResolvedValueOnce({ ok: true, json: async () => [] });

        render(<SignupsBoard />);

        const tableTabBtn = await screen.findByRole('button', { name: /Signups Table/i });
        fireEvent.click(tableTabBtn);

        await waitFor(() => {
            expect(screen.getByText('Alice Smith')).toBeInTheDocument();
        });

        // Click the ? ASN pill in the table cell
        const aliceRow = screen.getByText('Alice Smith').closest('tr')!;
        const asnPendingPill = within(aliceRow).getByTestId('asn-pill-pending');
        fireEvent.click(asnPendingPill);

        // Modal should open
        const dialog = await screen.findByRole('dialog', { name: /ASN Leader Validation/i });
        expect(dialog).toBeInTheDocument();
        expect(within(dialog).getByText(/Alice Smith/i)).toBeInTheDocument();
        expect(within(dialog).getByText('Requires inhaler')).toBeInTheDocument();
        expect(within(dialog).getByText('Unreviewed', { selector: '.ems-pill' })).toBeInTheDocument();

        // Mock ASN validation response
        (global.fetch as any)
            .mockResolvedValueOnce({
                ok: true,
                json: async () => ({ id: 101, asn_validated: 1, updated: true }),
            })
            .mockResolvedValueOnce({
                ok: true,
                json: async () => [
                    {
                        ...asnSignups[0],
                        asn_validated: 1,
                    },
                ],
            })
            .mockResolvedValueOnce({ ok: true, json: async () => [] });

        // Click "Action Needed" in modal
        const validateBtn = within(dialog).getByRole('button', { name: /^action needed$/i });
        fireEvent.click(validateBtn);

        await waitFor(() => {
            expect(global.fetch).toHaveBeenCalledWith(
                expect.stringContaining('/signups/expeditions/101/asn-validation'),
                expect.objectContaining({
                    method: 'POST',
                    body: expect.stringContaining('"asn_validated":1'),
                })
            );
            // Modal closes
            expect(screen.queryByRole('dialog', { name: /ASN Leader Validation/i })).not.toBeInTheDocument();
        });
    });

    it('updates ASN validation status from the Expedition Signup Inspector Panel with success indicator', async () => {
        (global as any).window.emsSignupsBoard = mockConfig;
        const asnSignup = [
            {
                id: 42,
                type: 'expedition',
                scout_id: 4042,
                parent_user_id: 1,
                unit_name: 'Kelso',
                explorer_first_name: 'Alice',
                explorer_last_name: 'Smith',
                dofe_level: 'silver',
                additional_support_needs: 'Requires dietary support',
                asn_validated: null,
                signup_status: 'submitted',
                created_at: '2026-06-13 20:00:00',
            }
        ];

        (global.fetch as any)
            .mockResolvedValueOnce({ ok: true, json: async () => asnSignup })
            .mockResolvedValueOnce({ ok: true, json: async () => [] })
            .mockResolvedValueOnce({ ok: false, json: async () => ({}) });

        render(<SignupsBoard />);

        const tableTabBtn = await screen.findByRole('button', { name: /Signups Table/i });
        fireEvent.click(tableTabBtn);

        await waitFor(() => expect(screen.getByText('Alice Smith')).toBeInTheDocument());

        // Open Inspector for Alice Smith
        const row = screen.getByText('Alice Smith').closest('tr')!;
        fireEvent.click(row);

        // Leader validation select in inspector
        const asnSelect = await screen.findByRole('combobox', { name: /Accommodation Status/i });
        expect(asnSelect).toBeInTheDocument();
        expect(screen.getByText('Requires dietary support')).toBeInTheDocument();

        // Mock update API call
        (global.fetch as any).mockResolvedValueOnce({
            ok: true,
            json: async () => ({ updated: true, id: 42, asn_validated: 1 })
        }).mockResolvedValueOnce({ ok: true, json: async () => [{ ...asnSignup[0], asn_validated: 1 }] })
          .mockResolvedValueOnce({ ok: true, json: async () => [] });

        // Change validation to Validated (1)
        fireEvent.change(asnSelect, { target: { value: '1' } });

        await waitFor(() => {
            expect(global.fetch).toHaveBeenCalledWith(
                expect.stringContaining('/signups/expeditions/42/asn-validation'),
                expect.objectContaining({
                    method: 'POST',
                    body: JSON.stringify({ asn_validated: 1 }),
                })
            );
            expect(screen.getByTestId('asn-save-success')).toBeInTheDocument();
        });
    });

    it('sorts unit dropdown alphabetically, supports OSM sync sorting, and preserves sorting inside groups', async () => {
        (global.fetch as any)
            .mockResolvedValueOnce({ ok: true, json: async () => mockCombinedSignups })
            .mockResolvedValueOnce({ ok: true, json: async () => mockExplorers });

        render(<SignupsBoard />);

        const tableTabBtn = await screen.findByRole('button', { name: /Signups Table/i });
        fireEvent.click(tableTabBtn);

        await waitFor(() => expect(screen.getByText('Mary Jones')).toBeInTheDocument());

        // 1. Verify Unit filter dropdown options are alphabetically sorted
        const unitSelect = screen.getByLabelText(/Unit:/i) as HTMLSelectElement;
        const unitOptions = Array.from(unitSelect.options).map(opt => opt.value).filter(val => val !== 'all');
        const sortedUnitOptions = [...unitOptions].sort((a, b) => a.localeCompare(b));
        expect(unitOptions).toEqual(sortedUnitOptions);
        expect(unitOptions).toEqual(['Kelso', 'Selkirk']);

        // 2. Click OSM Sync column header to sort
        const osmSyncHeader = screen.getByRole('columnheader', { name: /OSM Sync/i });
        expect(osmSyncHeader).toBeInTheDocument();

        // Sort descending (matched first: scout_id 30003 Mary Jones)
        fireEvent.click(osmSyncHeader); // asc -> unmatched first
        fireEvent.click(osmSyncHeader); // desc -> matched first (Mary Jones)

        await waitFor(() => {
            const rows = screen.getAllByRole('row');
            const dataRows = rows.filter(r => r.textContent?.includes('Smith') || r.textContent?.includes('Jones'));
            expect(dataRows[0].textContent).toContain('Mary Jones');
        });

        // 3. Group by Unit and verify in-group items preserve the active table sort
        const groupingSelect = screen.getByLabelText(/Group By/i);
        fireEvent.change(groupingSelect, { target: { value: 'unit' } });

        await waitFor(() => {
            expect(screen.getByText('Kelso', { selector: '.ems-table-group-header__title' })).toBeInTheDocument();
            expect(screen.getByText('Selkirk', { selector: '.ems-table-group-header__title' })).toBeInTheDocument();
        });
    });

    it('renders expedition signups matrix table by district and unit split by level and exped type', async () => {
        (global as any).window.emsSignupsBoard = {
            ...mockConfig,
            units: [
                { unit_id: 1, name: 'Kelso ESU', district: 'Borders' },
                { unit_id: 2, name: 'Jedburgh ESU', district: 'Borders' },
                { unit_id: 3, name: 'Peebles ESU', district: 'Tweeddale' },
            ]
        };

        const expedSignups = [
            {
                id: 20,
                type: 'expedition',
                scout_id: 30001,
                unit_name: 'Kelso ESU',
                explorer_first_name: 'Explorer',
                explorer_last_name: 'One',
                dofe_level: 'bronze',
                expedition_preferences: { exped_type: 'Hillwalking' },
                signup_status: 'submitted',
                created_at: '2026-08-01 10:00:00',
            },
            {
                id: 21,
                type: 'expedition',
                scout_id: 30002,
                unit_name: 'Kelso ESU',
                explorer_first_name: 'Explorer',
                explorer_last_name: 'Two',
                dofe_level: 'bronze',
                expedition_preferences: { exped_type: 'Hillwalking' },
                signup_status: 'submitted',
                created_at: '2026-08-02 10:00:00',
            },
            {
                id: 22,
                type: 'expedition',
                scout_id: 30003,
                unit_name: 'Kelso ESU',
                explorer_first_name: 'Explorer',
                explorer_last_name: 'Three',
                dofe_level: 'bronze',
                expedition_preferences: { exped_type: 'Paddling' },
                signup_status: 'submitted',
                created_at: '2026-08-03 10:00:00',
            },
            {
                id: 23,
                type: 'expedition',
                scout_id: 30004,
                unit_name: 'Kelso ESU',
                explorer_first_name: 'Explorer',
                explorer_last_name: 'Four',
                dofe_level: 'silver',
                expedition_preferences: { exped_type: 'Biking' },
                signup_status: 'submitted',
                created_at: '2026-08-04 10:00:00',
            },
            {
                id: 24,
                type: 'expedition',
                scout_id: 30005,
                unit_name: 'Jedburgh ESU',
                explorer_first_name: 'Explorer',
                explorer_last_name: 'Five',
                dofe_level: 'silver',
                expedition_preferences: { exped_type: 'Hillwalking' },
                signup_status: 'submitted',
                created_at: '2026-08-05 10:00:00',
            },
            {
                id: 25,
                type: 'expedition',
                scout_id: 30006,
                unit_name: 'Jedburgh ESU',
                explorer_first_name: 'Explorer',
                explorer_last_name: 'Six',
                dofe_level: 'silver',
                expedition_preferences: { exped_type: 'Hillwalking' },
                signup_status: 'submitted',
                created_at: '2026-08-06 10:00:00',
            },
            {
                id: 26,
                type: 'expedition',
                scout_id: 30007,
                unit_name: 'Peebles ESU',
                explorer_first_name: 'Explorer',
                explorer_last_name: 'Seven',
                dofe_level: 'gold',
                expedition_preferences: { exped_type: 'Hillwalking' },
                signup_status: 'submitted',
                created_at: '2026-08-07 10:00:00',
            },
            {
                id: 27,
                type: 'expedition',
                scout_id: 30008,
                unit_name: 'Peebles ESU',
                explorer_first_name: 'Explorer',
                explorer_last_name: 'Eight',
                dofe_level: 'gold',
                expedition_preferences: { exped_type: 'Biking' },
                signup_status: 'submitted',
                created_at: '2026-08-08 10:00:00',
            },
        ];

        const combinedSignups = [
            ...expedSignups,
            {
                id: 101,
                type: 'participant',
                scout_id: 30003,
                unit_name: 'Kelso ESU',
                explorer_first_name: 'Explorer',
                explorer_last_name: 'Three',
                dofe_level: 'bronze',
                signup_status: 'submitted',
                created_at: '2026-08-01 10:00:00',
            },
        ];

        (global.fetch as any)
            .mockResolvedValueOnce({ ok: true, json: async () => combinedSignups })
            .mockResolvedValueOnce({ ok: true, json: async () => [] });

        render(<SignupsBoard />);

        const dashboardTab = await screen.findByRole('button', { name: /Dashboard/i });
        const signupsTableTab = screen.getByRole('button', { name: /Signups Table/i });
        expect(dashboardTab).toHaveClass('nav-tab');
        expect(dashboardTab).toHaveClass('nav-tab-active');
        expect(signupsTableTab).toHaveClass('nav-tab');
        expect(signupsTableTab).not.toHaveClass('nav-tab-active');

        expect(await screen.findByText('Unit Summary')).toBeInTheDocument();

        const matrixTable = screen.getByTestId('expedition-district-unit-matrix');
        expect(matrixTable).toBeInTheDocument();

        let kelsoRow = screen.getByTestId('matrix-row-Kelso ESU');
        expect(kelsoRow).toBeInTheDocument();

        const bordersSubtotal = screen.getByTestId('matrix-subtotal-Borders');
        expect(bordersSubtotal.classList.contains('ems-table-group-header')).toBe(true);
        expect(within(bordersSubtotal).getByText('Borders')).toHaveClass('ems-table-group-header__title');
        expect(within(bordersSubtotal).getByText('2 units')).toHaveClass('ems-table-group-header__badge');

        // Subtotal row is positioned ABOVE unit rows
        expect(bordersSubtotal.compareDocumentPosition(kelsoRow) & Node.DOCUMENT_POSITION_FOLLOWING).toBeTruthy();

        // Collapsing Borders hides its unit rows, expanding restores them
        const bordersToggle = within(bordersSubtotal).getByRole('button', { name: /Borders/i });
        fireEvent.click(bordersToggle);
        expect(screen.queryByTestId('matrix-row-Kelso ESU')).not.toBeInTheDocument();
        fireEvent.click(bordersToggle);
        kelsoRow = screen.getByTestId('matrix-row-Kelso ESU');
        expect(kelsoRow).toBeInTheDocument();

        // 1. Default mode: All Signups
        expect(within(kelsoRow).getByTestId('cell-bronze-participant')).toHaveTextContent('1');
        expect(within(kelsoRow).getByTestId('cell-bronze-expedition')).toHaveTextContent('3');
        expect(within(kelsoRow).getByTestId('cell-silver-expedition')).toHaveTextContent('1');
        expect(within(kelsoRow).getByTestId('cell-total')).toHaveTextContent('5');

        // 2. Switcher: Participant Places
        const participantPill = screen.getByLabelText(/Participant Places/i);
        fireEvent.click(participantPill);
        kelsoRow = screen.getByTestId('matrix-row-Kelso ESU');
        expect(within(kelsoRow).getByTestId('cell-bronze')).toHaveTextContent('1');
        expect(within(kelsoRow).getByTestId('cell-total')).toHaveTextContent('1');

        // 3. Switcher: Expedition Preferences
        const expedPill = screen.getByLabelText(/Expedition Preferences/i);
        fireEvent.click(expedPill);
        kelsoRow = screen.getByTestId('matrix-row-Kelso ESU');

        expect(within(kelsoRow).getByTestId('cell-bronze-hillwalking')).toHaveTextContent('2');
        expect(within(kelsoRow).getByTestId('cell-bronze-paddling')).toHaveTextContent('1');
        expect(within(kelsoRow).getByTestId('cell-silver-biking')).toHaveTextContent('1');
        expect(within(kelsoRow).getByTestId('cell-total')).toHaveTextContent('4');

        const jedburghRow = screen.getByTestId('matrix-row-Jedburgh ESU');
        expect(within(jedburghRow).getByTestId('cell-silver-hillwalking')).toHaveTextContent('2');
        expect(within(jedburghRow).getByTestId('cell-total')).toHaveTextContent('2');

        const peeblesRow = screen.getByTestId('matrix-row-Peebles ESU');
        expect(within(peeblesRow).getByTestId('cell-gold-hillwalking')).toHaveTextContent('1');
        expect(within(peeblesRow).getByTestId('cell-gold-biking')).toHaveTextContent('1');
        expect(within(peeblesRow).getByTestId('cell-total')).toHaveTextContent('2');

        expect(within(bordersSubtotal).getByTestId('subtotal-total')).toHaveTextContent('6');

        const grandTotalRow = screen.getByTestId('matrix-grand-total');
        expect(within(grandTotalRow).getByTestId('grand-total-total')).toHaveTextContent('8');

        // Click count cell for Kelso ESU Bronze Hillwalking to drill down to table
        const kelsoHwCell = within(kelsoRow).getByTestId('cell-bronze-hillwalking');
        const clickTarget = kelsoHwCell.querySelector('button') || kelsoHwCell;
        fireEvent.click(clickTarget);

        await waitFor(() => {
            const levelSelect = screen.getByLabelText(/Filter Level:/i) as HTMLSelectElement;
            expect(levelSelect.value).toBe('bronze');
            const expedTypeSelect = screen.getByLabelText(/Expedition Type:/i) as HTMLSelectElement;
            expect(expedTypeSelect.value).toBe('hillwalking');
            const unitSelect = screen.getByLabelText(/Unit:/i) as HTMLSelectElement;
            expect(unitSelect.value).toBe('Kelso ESU');
        });

        // Click Clear Filters
        const clearBtn = screen.getByRole('button', { name: /Clear Filters/i });
        fireEvent.click(clearBtn);

        await waitFor(() => {
            const levelSelect = screen.getByLabelText(/Filter Level:/i) as HTMLSelectElement;
            expect(levelSelect.value).toBe('all');
            const expedTypeSelect = screen.getByLabelText(/Expedition Type:/i) as HTMLSelectElement;
            expect(expedTypeSelect.value).toBe('all');
            const unitSelect = screen.getByLabelText(/Unit:/i) as HTMLSelectElement;
            expect(unitSelect.value).toBe('all');
            const districtSelect = screen.getByLabelText(/Filter District:/i) as HTMLSelectElement;
            expect(districtSelect.value).toBe('all');
        });
    });

    it('highlights Unit Summary cells in amber when Place > Exped', async () => {
        const signupsWithMissingExped = [
            {
                id: 201,
                type: 'participant',
                scout_id: 30010,
                unit_name: 'Kelso ESU',
                explorer_first_name: 'Maya',
                explorer_last_name: 'Patel',
                dofe_level: 'bronze',
                signup_status: 'submitted',
                created_at: '2026-08-01 10:00:00',
            },
            {
                id: 202,
                type: 'participant',
                scout_id: 30011,
                unit_name: 'Kelso ESU',
                explorer_first_name: 'Noah',
                explorer_last_name: 'Reed',
                dofe_level: 'bronze',
                signup_status: 'submitted',
                created_at: '2026-08-02 10:00:00',
            },
            {
                id: 203,
                type: 'expedition',
                scout_id: 30010,
                unit_name: 'Kelso ESU',
                explorer_first_name: 'Maya',
                explorer_last_name: 'Patel',
                dofe_level: 'bronze',
                expedition_preferences: { exped_type: 'Hillwalking' },
                signup_status: 'submitted',
                created_at: '2026-08-03 10:00:00',
            },
        ];

        (global.fetch as any)
            .mockResolvedValueOnce({ ok: true, json: async () => signupsWithMissingExped })
            .mockResolvedValueOnce({ ok: true, json: async () => [] });

        render(<SignupsBoard />);

        const kelsoRow = await screen.findByTestId('matrix-row-Kelso ESU');
        const bronzePlaceCell = within(kelsoRow).getByTestId('cell-bronze-participant');
        const bronzeExpedCell = within(kelsoRow).getByTestId('cell-bronze-expedition');
        const silverPlaceCell = within(kelsoRow).getByTestId('cell-silver-participant');

        expect(bronzePlaceCell).toHaveClass('ems-matrix-cell--missing-exped');
        expect(bronzeExpedCell).toHaveClass('ems-matrix-cell--missing-exped');
        expect(bronzeExpedCell).toHaveAttribute('data-missing-exped', 'true');
        expect(silverPlaceCell).not.toHaveClass('ems-matrix-cell--missing-exped');
    });

    it('treats non-zero scout_id with is_synced_osm=0 as unmatched in badge and OSM Sync sort', async () => {
        const signups = [
            {
                id: 1,
                type: 'participant',
                scout_id: 99999,
                unit_name: 'Kelso ESU',
                explorer_first_name: 'Eve',
                explorer_last_name: 'Green',
                explorer_email: 'eve@example.com',
                parent_email: 'peve@example.com',
                dofe_level: 'bronze',
                signup_status: 'submitted',
                is_synced_osm: 0,
                created_at: '2026-08-10 10:00:00',
            },
            {
                id: 2,
                type: 'participant',
                scout_id: 30001,
                unit_name: 'Kelso ESU',
                explorer_first_name: 'Frank',
                explorer_last_name: 'Black',
                explorer_email: 'frank@example.com',
                parent_email: 'pfrank@example.com',
                dofe_level: 'bronze',
                signup_status: 'submitted',
                is_synced_osm: 1,
                created_at: '2026-08-11 10:00:00',
            },
            {
                id: 3,
                type: 'participant',
                scout_id: 0,
                unit_name: 'Kelso ESU',
                explorer_first_name: 'Grace',
                explorer_last_name: 'White',
                explorer_email: 'grace@example.com',
                parent_email: 'pgrace@example.com',
                dofe_level: 'bronze',
                signup_status: 'submitted',
                is_synced_osm: 0,
                created_at: '2026-08-12 10:00:00',
            },
        ];

        (global.fetch as any).mockImplementation((url: string) => {
            if (url.includes('/signups')) {
                return Promise.resolve({ ok: true, json: async () => signups });
            }
            if (url.includes('/explorers')) {
                return Promise.resolve({ ok: true, json: async () => mockExplorers });
            }
            if (url.includes('/units')) {
                return Promise.resolve({ ok: true, json: async () => [] });
            }
            return Promise.resolve({ ok: true, json: async () => [] });
        });

        render(<SignupsBoard />);

        await waitFor(() => {
            expect(screen.getByTestId('metric-anomaly-place_without_expedition-bronze')).toHaveTextContent('3');
            expect(screen.queryByTestId('metric-anomaly-unmatched_osm-bronze')).not.toBeInTheDocument();
        });

        fireEvent.click(screen.getByRole('button', { name: /Signups Table/i }));

        await waitFor(() => expect(screen.getByText('Eve Green')).toBeInTheDocument());

        const eveRow = screen.getByText('Eve Green').closest('tr')!;
        expect(within(eveRow).queryByTitle('Synced with OSM')).not.toBeInTheDocument();
        const eveIcon = within(eveRow).getByTitle('Scout ID present, not synced from OSM') as HTMLImageElement;
        expect(eveIcon.tagName).toBe('IMG');
        expect(eveIcon.src).toContain('osm_icon_inverse.png');

        const frankRow = screen.getByText('Frank Black').closest('tr')!;
        const frankIcon = within(frankRow).getByTitle('Synced with OSM') as HTMLImageElement;
        expect(frankIcon.tagName).toBe('IMG');
        expect(frankIcon.src).toContain('osm_icon.png');

        const graceRow = screen.getByText('Grace White').closest('tr')!;
        expect(within(graceRow).getByTitle('Guest Roster / Unmatched')).toHaveClass('ems-osm-sync-error');

        const osmSyncHeader = screen.getByRole('columnheader', { name: /OSM Sync/i });
        fireEvent.click(osmSyncHeader);

        const rows = screen.getAllByRole('row');
        const graceIdx = rows.findIndex((r) => r.textContent?.includes('Grace White'));
        const eveIdx = rows.findIndex((r) => r.textContent?.includes('Eve Green'));
        const frankIdx = rows.findIndex((r) => r.textContent?.includes('Frank Black'));
        expect(graceIdx).toBeLessThan(eveIdx);
        expect(eveIdx).toBeLessThan(frankIdx);

        fireEvent.click(osmSyncHeader);
        const descRows = screen.getAllByRole('row');
        const frankDescIdx = descRows.findIndex((r) => r.textContent?.includes('Frank Black'));
        const eveDescIdx = descRows.findIndex((r) => r.textContent?.includes('Eve Green'));
        const graceDescIdx = descRows.findIndex((r) => r.textContent?.includes('Grace White'));
        expect(frankDescIdx).toBeLessThan(eveDescIdx);
        expect(eveDescIdx).toBeLessThan(graceDescIdx);

        // Clicking Eve Green should explain in the Inspector why the warning icon is shown
        fireEvent.click(screen.getByText('Eve Green'));
        await waitFor(() => {
            expect(screen.getByText(/not yet in the synced OSM Explorers list/i)).toBeInTheDocument();
        });
    });

    it('renders consolidated Anomalies & Chasers tab with Unit Leader and Individual chaser modals and FluentSMTP link', async () => {
        const signups = [
            {
                id: 1,
                type: 'expedition',
                scout_id: 0,
                unit_name: 'Kelso ESU',
                explorer_first_name: 'Zoe',
                explorer_last_name: 'Adams',
                explorer_email: 'zoe@example.com',
                parent_email: 'pzoe@example.com',
                dofe_level: 'bronze',
                signup_status: 'submitted',
                kanban_stage: 'new',
                is_synced_osm: 0,
                anomalies: ['unmatched_osm', 'expedition_without_place'],
                created_at: '2026-08-10 10:00:00',
            },
        ];
        const units = [
            { id: 1, unit_id: 10, name: 'Kelso ESU', district: 'Borders', leader_email: 'leader@kelso.scouts.org.uk' },
        ];

        (global.fetch as any).mockImplementation((url: string, opts?: any) => {
            if (url.includes('/signups/chaser-history')) {
                return Promise.resolve({
                    ok: true,
                    json: async () => ({
                        history: {},
                        fluent_smtp_url: 'https://example.com/wp-admin/admin.php?page=fluent-mail#/logs',
                    }),
                });
            }
            if (url.includes('/signups/send-chaser')) {
                const body = JSON.parse(opts.body);
                if (body.preview && body.target_audience === 'individual') {
                    return Promise.resolve({
                        ok: true,
                        json: async () => ({
                            unit_name: 'Kelso ESU',
                            subject: '[SES] Custom Individual Chase for Zoe Adams',
                            message: '<p>Templated individual message for Zoe Adams</p>',
                            shortcodes: [{ token: '{{explorer_name}}', label: 'Explorer Name' }],
                        }),
                    });
                }
                if (body.preview) {
                    return Promise.resolve({
                        ok: true,
                        json: async () => ({
                            unit_name: 'Kelso ESU',
                            to: 'leader@kelso.scouts.org.uk',
                            subject: '[SES] OSM Share Request',
                            message: '<p>Hi Kelso ESU,</p>',
                            shortcodes: [],
                        }),
                    });
                }
                return Promise.resolve({
                    ok: true,
                    json: async () => ({
                        sent: true,
                        unit_name: 'Kelso ESU',
                        to: body.to_override,
                        sent_at: '2026-08-12 12:00:00',
                        history: { 'Kelso ESU': '2026-08-12 12:00:00' },
                    }),
                });
            }
            if (url.includes('/signups')) {
                return Promise.resolve({ ok: true, json: async () => signups });
            }
            if (url.includes('/explorers')) {
                return Promise.resolve({ ok: true, json: async () => mockExplorers });
            }
            if (url.includes('/units')) {
                return Promise.resolve({ ok: true, json: async () => units });
            }
            return Promise.resolve({ ok: true, json: async () => [] });
        });

        render(<SignupsBoard />);

        await waitFor(() => expect(screen.getByRole('button', { name: /Anomalies & Chasers/i })).toBeInTheDocument());
        fireEvent.click(screen.getByRole('button', { name: /Anomalies & Chasers/i }));

        await waitFor(() => expect(screen.getByText(/Anomalies & Chasers \(1 Explorers\)/i)).toBeInTheDocument());
        expect(screen.getByRole('link', { name: /FluentSMTP Logs/i })).toHaveAttribute(
            'href',
            'https://example.com/wp-admin/admin.php?page=fluent-mail#/logs'
        );

        // Unit Leader modal (uses two-step TeamEmailDispatchModal)
        fireEvent.click(screen.getByRole('button', { name: /Email Unit Leader/i }));
        await waitFor(() => expect(screen.getByText(/Email Unit Leader — Kelso ESU/i)).toBeInTheDocument());
        fireEvent.click(screen.getByRole('button', { name: /Next: Review & Send/i }));
        fireEvent.click(screen.getByRole('checkbox', { name: /I confirm I have reviewed the recipients/i }));
        fireEvent.click(screen.getByRole('button', { name: /Dispatch Emails/i }));
        await waitFor(() => expect(screen.getByText(/Chaser email sent to leader@kelso.scouts.org.uk/i)).toBeInTheDocument());

        // Individual modal
        fireEvent.click(screen.getByRole('button', { name: /Email Individual/i }));
        await waitFor(() => expect(screen.getByText(/Email Individual \/ Parent — Zoe Adams/i)).toBeInTheDocument());
        fireEvent.click(screen.getByRole('button', { name: /Next: Review & Send/i }));
        expect(screen.getByDisplayValue('[SES] Custom Individual Chase for Zoe Adams')).toBeInTheDocument();
    });

    it('includes Register Interest expedition preferences in Paddling chips and drilldown', async () => {
        const signupsWithRegisterInterest = [
            ...mockCombinedSignups,
            {
                ...mockCombinedSignups[3],
                id: 22,
                scout_id: 30004,
                explorer_first_name: 'Ella',
                explorer_last_name: 'River',
                dofe_level: 'silver',
                expedition_preferences: { exped_type: 'Register Interest' },
                created_at: '2026-06-22 12:00:00',
            },
        ];

        (global.fetch as any)
            .mockResolvedValueOnce({ ok: true, json: async () => signupsWithRegisterInterest })
            .mockResolvedValueOnce({ ok: true, json: async () => mockExplorers });

        render(<SignupsBoard />);

        await waitFor(() => {
            expect(screen.getByTestId('metric-level-silver-paddling')).toHaveTextContent('1');
        });

        fireEvent.click(screen.getByTestId('metric-level-silver-paddling').closest('button')!);
        await waitFor(() => {
            expect(screen.getByText('Ella River')).toBeInTheDocument();
            expect(screen.queryByText('Mary Jones')).not.toBeInTheDocument();
        });
    });
});


