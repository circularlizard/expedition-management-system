import React from 'react';
import { describe, it, expect, vi, beforeEach } from 'vitest';
import { render, screen, fireEvent, waitFor, within } from '@testing-library/react';
import CohortsContinuityView from './CohortsContinuityView';
import { MatrixEvent, MatrixExplorer } from './cohortTypes';

const practiceEvents: MatrixEvent[] = [
  {
    id: 101,
    event_code: 'H-SP1',
    title: 'Silver Practice 1',
    level: 'silver',
    type: 'practice',
    transport: 'hillwalking',
    start_date: '2027-06-05',
    end_date: '2027-06-07',
    teams: [],
  },
  {
    id: 102,
    event_code: 'H-SP2',
    title: 'Silver Practice 2',
    level: 'silver',
    type: 'practice',
    transport: 'hillwalking',
    start_date: '2027-06-19',
    end_date: '2027-06-21',
    teams: [],
  },
];

const qualifierEvents: MatrixEvent[] = [
  {
    id: 201,
    event_code: 'H-SQ1',
    title: 'Silver Qualifier 1',
    level: 'silver',
    type: 'qualifying',
    transport: 'hillwalking',
    start_date: '2027-07-10',
    end_date: '2027-07-12',
    teams: [],
  },
  {
    id: 202,
    event_code: 'H-SQ2',
    title: 'Silver Qualifier 2',
    level: 'silver',
    type: 'qualifying',
    transport: 'hillwalking',
    start_date: '2027-07-24',
    end_date: '2027-07-26',
    teams: [],
  },
];

function makeMember(
  signupId: number,
  firstName: string,
  lastName: string,
  notificationStatus: 'draft' | 'notified' = 'draft'
) {
  return {
    id: signupId,
    expedition_signup_id: signupId,
    scout_id: 1000 + signupId,
    first_name: firstName,
    last_name: lastName,
    unit_name: 'Unit A',
    notification_status: notificationStatus,
    offer_status: 'pending',
    first_aid_status: 'none',
    first_aid_level: 'none',
    expedition_preferences: null,
  };
}

function makeTeam(
  id: number,
  name: string,
  stage: 'practice' | 'qualifier',
  expeditionId: number,
  expeditionCode: string,
  startDate: string,
  members: any[]
) {
  return {
    id,
    team_post_id: id,
    name,
    team_code: name,
    stage,
    expedition_id: expeditionId,
    expedition_code: expeditionCode,
    start_date: startDate,
    members,
  };
}

const poolExplorers: MatrixExplorer[] = [
  {
    expedition_signup_id: 1,
    scout_id: 1001,
    first_name: 'Alice',
    last_name: 'Smith',
    unit_id: 1,
    unit_name: 'Unit A',
    first_aid_status: 'none',
    first_aid_expiry: null,
    additional_support_needs: '',
    asn_validated: null,
    team_preferences: '',
    available_events: ['H-SP1', 'H-SQ1'],
    allocated_team_id: 11,
    allocated_team_code: 'H-SP1-1',
    allocated_event_code: 'H-SP1',
    has_asn: false,
  },
  {
    expedition_signup_id: 2,
    scout_id: 1002,
    first_name: 'Ben',
    last_name: 'Jones',
    unit_id: 1,
    unit_name: 'Unit A',
    first_aid_status: 'none',
    first_aid_expiry: null,
    additional_support_needs: '',
    asn_validated: null,
    team_preferences: '',
    available_events: ['H-SP1', 'H-SP2', 'H-SQ1', 'H-SQ2'],
    allocated_team_id: 12,
    allocated_team_code: 'H-SP1-2',
    allocated_event_code: 'H-SP1',
    has_asn: false,
  },
];

describe('Teams Tab — Collapsible Event Sections, Selection, and Bulk Actions', () => {
  beforeEach(() => {
    vi.restoreAllMocks();
    try {
      localStorage.removeItem('ems_team_builder_view_mode');
    } catch {
      // Ignore
    }
  });

  it('auto-collapses event sections when > 2 event groups are visible and keeps <= 2 expanded', () => {
    const twoEventTeams = [
      makeTeam(11, 'H-SP1-1', 'practice', 101, 'H-SP1', '2027-06-05', [makeMember(1, 'Alice', 'Smith')]),
      makeTeam(21, 'H-SQ1-1', 'qualifier', 201, 'H-SQ1', '2027-07-10', [makeMember(2, 'Ben', 'Jones')]),
    ];

    const { rerender } = render(
      <CohortsContinuityView
        level="silver"
        transport="hillwalking"
        rootUrl="/wp-json/ems/v1"
        nonce="test-nonce"
        units={[]}
        cohorts={twoEventTeams}
        practiceEvents={practiceEvents}
        qualifierEvents={qualifierEvents}
        practiceExplorers={poolExplorers}
        qualifierExplorers={poolExplorers}
        onRefreshAll={vi.fn()}
        onFeedback={vi.fn()}
      />
    );

    expect(screen.getByRole('button', { name: 'Collapse H-SP1' })).toHaveAttribute('aria-expanded', 'true');
    expect(screen.getByRole('button', { name: 'Collapse H-SQ1' })).toHaveAttribute('aria-expanded', 'true');
    expect(screen.getByText('H-SP1-1')).toBeInTheDocument();

    // Now render 3 event groups (> 2): all default to collapsed
    const threeEventTeams = [
      ...twoEventTeams,
      makeTeam(12, 'H-SP2-1', 'practice', 102, 'H-SP2', '2027-06-19', [makeMember(2, 'Ben', 'Jones')]),
    ];

    rerender(
      <CohortsContinuityView
        level="silver"
        transport="hillwalking"
        rootUrl="/wp-json/ems/v1"
        nonce="test-nonce"
        units={[]}
        cohorts={threeEventTeams}
        practiceEvents={practiceEvents}
        qualifierEvents={qualifierEvents}
        practiceExplorers={poolExplorers}
        qualifierExplorers={poolExplorers}
        onRefreshAll={vi.fn()}
        onFeedback={vi.fn()}
      />
    );

    expect(screen.getByRole('button', { name: 'Expand H-SP1' })).toHaveAttribute('aria-expanded', 'false');
    expect(screen.getByRole('button', { name: 'Expand H-SP2' })).toHaveAttribute('aria-expanded', 'false');
    expect(screen.getByRole('button', { name: 'Expand H-SQ1' })).toHaveAttribute('aria-expanded', 'false');
    expect(screen.queryByText('H-SP1-1')).not.toBeInTheDocument();
  });

  it('persists manual expand/collapse overrides across re-renders and supports Expand All / Collapse All', () => {
    const threeEventTeams = [
      makeTeam(11, 'H-SP1-1', 'practice', 101, 'H-SP1', '2027-06-05', [makeMember(1, 'Alice', 'Smith')]),
      makeTeam(12, 'H-SP2-1', 'practice', 102, 'H-SP2', '2027-06-19', [makeMember(2, 'Ben', 'Jones')]),
      makeTeam(21, 'H-SQ1-1', 'qualifier', 201, 'H-SQ1', '2027-07-10', [makeMember(2, 'Ben', 'Jones')]),
    ];

    const { rerender } = render(
      <CohortsContinuityView
        level="silver"
        transport="hillwalking"
        rootUrl="/wp-json/ems/v1"
        nonce="test-nonce"
        units={[]}
        cohorts={threeEventTeams}
        practiceEvents={practiceEvents}
        qualifierEvents={qualifierEvents}
        practiceExplorers={poolExplorers}
        qualifierExplorers={poolExplorers}
        onRefreshAll={vi.fn()}
        onFeedback={vi.fn()}
      />
    );

    // Manually expand H-SP1
    fireEvent.click(screen.getByRole('button', { name: 'Expand H-SP1' }));
    expect(screen.getByRole('button', { name: 'Collapse H-SP1' })).toHaveAttribute('aria-expanded', 'true');
    expect(screen.getByText('H-SP1-1')).toBeInTheDocument();

    // Re-render with updated teams (simulating save/refresh) -> H-SP1 remains expanded
    rerender(
      <CohortsContinuityView
        level="silver"
        transport="hillwalking"
        rootUrl="/wp-json/ems/v1"
        nonce="test-nonce"
        units={[]}
        cohorts={[...threeEventTeams]}
        practiceEvents={practiceEvents}
        qualifierEvents={qualifierEvents}
        practiceExplorers={poolExplorers}
        qualifierExplorers={poolExplorers}
        onRefreshAll={vi.fn()}
        onFeedback={vi.fn()}
      />
    );

    expect(screen.getByRole('button', { name: 'Collapse H-SP1' })).toHaveAttribute('aria-expanded', 'true');
    expect(screen.getByText('H-SP1-1')).toBeInTheDocument();

    // Expand All expands all 3
    fireEvent.click(screen.getByRole('button', { name: 'Expand All' }));
    expect(screen.getByText('H-SP2-1')).toBeInTheDocument();
    expect(screen.getByText('H-SQ1-1')).toBeInTheDocument();

    // Collapse All collapses all 3
    fireEvent.click(screen.getByRole('button', { name: 'Collapse All' }));
    expect(screen.queryByText('H-SP1-1')).not.toBeInTheDocument();
    expect(screen.queryByText('H-SP2-1')).not.toBeInTheDocument();
  });

  it('supports collapsing individual team card rosters and filtering by event/status/search', () => {
    const teams = [
      makeTeam(11, 'H-SP1-1', 'practice', 101, 'H-SP1', '2027-06-05', [makeMember(1, 'Alice', 'Smith', 'draft')]),
      makeTeam(21, 'H-SQ1-1', 'qualifier', 201, 'H-SQ1', '2027-07-10', [makeMember(2, 'Ben', 'Jones', 'notified')]),
    ];

    render(
      <CohortsContinuityView
        level="silver"
        transport="hillwalking"
        rootUrl="/wp-json/ems/v1"
        nonce="test-nonce"
        units={[]}
        cohorts={teams}
        practiceEvents={practiceEvents}
        qualifierEvents={qualifierEvents}
        practiceExplorers={poolExplorers}
        qualifierExplorers={poolExplorers}
        onRefreshAll={vi.fn()}
        onFeedback={vi.fn()}
      />
    );

    const teamGroup = screen.getByTestId('event-group-H-SP1');
    expect(within(teamGroup).getByText('Alice Smith')).toBeInTheDocument();

    // Collapse team card roster
    fireEvent.click(screen.getByRole('button', { name: 'Collapse H-SP1-1 roster' }));
    expect(within(teamGroup).queryByText('Alice Smith')).not.toBeInTheDocument();

    // Filter by status = notified
    fireEvent.change(screen.getByLabelText('Filter by status'), { target: { value: 'notified' } });
    expect(screen.queryByTestId('event-group-H-SP1')).not.toBeInTheDocument();
    expect(screen.getByTestId('event-group-H-SQ1')).toBeInTheDocument();

    // Reset status, filter by search
    fireEvent.change(screen.getByLabelText('Filter by status'), { target: { value: 'all' } });
    fireEvent.change(screen.getByLabelText('Search teams or members'), { target: { value: 'Alice' } });
    expect(screen.getByTestId('event-group-H-SP1')).toBeInTheDocument();
    expect(screen.queryByTestId('event-group-H-SQ1')).not.toBeInTheDocument();
  });

  it('supports multi-team selection, Bulk Move with notified protection, and draft-only Bulk Copy', async () => {
    const onRefreshAll = vi.fn().mockResolvedValue(undefined);
    const onFeedback = vi.fn();
    const fetchMock = vi.fn(async (url: string) => {
      if (url.includes('/teams/bulk-move')) {
        return {
          ok: true,
          json: async () => ({
            moved_count: 1,
            skipped_count: 1,
            failed_count: 0,
          }),
        };
      }
      if (url.includes('/teams/bulk-copy')) {
        return {
          ok: true,
          json: async () => ({
            created_count: 2,
            total_members_copied: 2,
            failed_count: 0,
          }),
        };
      }
      return { ok: true, json: async () => ({}) };
    });
    vi.stubGlobal('fetch', fetchMock);

    const teams = [
      makeTeam(11, 'H-SP1-1', 'practice', 101, 'H-SP1', '2027-06-05', [makeMember(1, 'Alice', 'Smith', 'draft')]),
      makeTeam(12, 'H-SP1-2', 'practice', 101, 'H-SP1', '2027-06-05', [makeMember(2, 'Ben', 'Jones', 'notified')]),
    ];

    render(
      <CohortsContinuityView
        level="silver"
        transport="hillwalking"
        rootUrl="/wp-json/ems/v1"
        nonce="test-nonce"
        units={[]}
        cohorts={teams}
        practiceEvents={practiceEvents}
        qualifierEvents={qualifierEvents}
        practiceExplorers={poolExplorers}
        qualifierExplorers={poolExplorers}
        onRefreshAll={onRefreshAll}
        onFeedback={onFeedback}
      />
    );

    // Select all teams in H-SP1 via group checkbox
    fireEvent.click(screen.getByLabelText('Select all teams in H-SP1'));
    const bulkBar = screen.getByTestId('bulk-actions-bar');
    expect(within(bulkBar).getByText('2 selected')).toBeInTheDocument();

    // Open Bulk Move modal
    fireEvent.click(within(bulkBar).getByRole('button', { name: /Bulk Move/i }));
    const moveDialog = screen.getByRole('dialog');
    expect(within(moveDialog).getByText(/1 selected team has notified members/i)).toBeInTheDocument();
    // Date conflict warning for Alice Smith on H-SP2
    expect(within(moveDialog).getByText(/Date conflict for H-SP2: Alice Smith/i)).toBeInTheDocument();

    // Confirm moving the 1 draft-only team
    fireEvent.click(within(moveDialog).getByRole('button', { name: 'Move 1 Team' }));

    await waitFor(() => {
      expect(fetchMock).toHaveBeenCalledWith(
        '/wp-json/ems/v1/teams/bulk-move',
        expect.objectContaining({
          method: 'POST',
          body: JSON.stringify({
            team_ids: [11, 12],
            target_event_id: 102,
            draft_only: true,
          }),
        })
      );
    });

    // Re-select both teams and test Bulk Copy (per-team targets, strictly draft)
    fireEvent.click(screen.getByLabelText('Select all teams in H-SP1'));
    fireEvent.click(within(screen.getByTestId('bulk-actions-bar')).getByRole('button', { name: /Bulk Copy/i }));

    const copyDialog = screen.getByRole('dialog');
    expect(within(copyDialog).getByText(/created strictly with/i)).toBeInTheDocument();

    fireEvent.click(within(copyDialog).getByRole('button', { name: 'Per-Team Target Event' }));
    fireEvent.change(within(copyDialog).getByLabelText('Target event for copying H-SP1-2'), {
      target: { value: '202' },
    });

    fireEvent.click(within(copyDialog).getByRole('button', { name: 'Copy 2 Teams as Draft' }));

    await waitFor(() => {
      expect(fetchMock).toHaveBeenCalledWith(
        '/wp-json/ems/v1/teams/bulk-copy',
        expect.objectContaining({
          method: 'POST',
          body: JSON.stringify({
            items: [
              { source_team_id: 11, target_expedition_id: 201 },
              { source_team_id: 12, target_expedition_id: 202 },
            ],
          }),
        })
      );
    });
  });
});
