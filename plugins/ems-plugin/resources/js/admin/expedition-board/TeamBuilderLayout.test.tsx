import React from 'react';
import { describe, it, expect, vi, beforeEach } from 'vitest';
import { render, screen, fireEvent, waitFor } from '@testing-library/react';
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
];

const qualifierEvents: MatrixEvent[] = [
  {
    id: 201,
    event_code: 'H-SQ3',
    title: 'Silver Qualifier 3',
    level: 'silver',
    type: 'qualifying',
    transport: 'hillwalking',
    start_date: '2027-07-18',
    end_date: '2027-07-20',
    teams: [],
  },
];

function makeTeam(id: number, name: string, stage: 'practice' | 'qualifier', members: any[]) {
  return {
    id,
    team_post_id: id,
    name,
    team_code: name,
    stage,
    expedition_id: stage === 'practice' ? 101 : 201,
    expedition_code: stage === 'practice' ? 'H-SP1' : 'H-SQ3',
    start_date: stage === 'practice' ? '2027-06-05' : '2027-07-18',
    members,
  };
}

function makeMember(signupId: number, firstName: string, lastName: string, unitName = 'Unit A') {
  return {
    id: signupId,
    expedition_signup_id: signupId,
    scout_id: 1000 + signupId,
    first_name: firstName,
    last_name: lastName,
    unit_name: unitName,
    notification_status: 'draft',
    offer_status: 'pending',
    first_aid_status: 'none',
    first_aid_level: 'none',
    expedition_preferences: null,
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
    available_events: ['H-SP1', 'H-SQ3'],
    allocated_team_id: 10,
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
    available_events: ['H-SP1', 'H-SQ3'],
    allocated_team_id: null,
    allocated_team_code: null,
    allocated_event_code: null,
    has_asn: false,
  },
];

describe('Team Builder Compact Grid, Paired Stages, and Collapsible Pool', () => {
  beforeEach(() => {
    try {
      localStorage.removeItem('ems_team_builder_view_density');
      localStorage.removeItem('ems_team_builder_pair_linked_stages');
      localStorage.removeItem('ems_team_builder_view_mode');
    } catch {
      // Ignore if localStorage unavailable
    }
  });

  it('renders By Event by default grouped by expedition event and switches to Matched Teams', () => {
    const practiceTeams = [1, 2].map((n) =>
      makeTeam(10 + n, `H-SP1-${n}`, 'practice', [makeMember(n, `Exp${n}`, 'Test')])
    );
    const qualifierTeam = makeTeam(21, 'H-SQ3-1', 'qualifier', [makeMember(1, 'Exp1', 'Test')]);

    const { container } = render(
      <CohortsContinuityView
        level="silver"
        transport="hillwalking"
        rootUrl="/wp-json/ems/v1"
        nonce="test-nonce"
        units={[]}
        cohorts={[...practiceTeams, qualifierTeam]}
        practiceEvents={practiceEvents}
        qualifierEvents={qualifierEvents}
        practiceExplorers={poolExplorers}
        qualifierExplorers={poolExplorers}
        onRefreshAll={vi.fn()}
        onFeedback={vi.fn()}
      />
    );

    const matchedBtn = screen.getByRole('button', { name: /Matched Teams/i });
    const byEventBtn = screen.getByRole('button', { name: /By Event/i });
    expect(byEventBtn).toHaveAttribute('aria-pressed', 'true');
    expect(matchedBtn).toHaveAttribute('aria-pressed', 'false');
    expect(container.querySelector('.ems-teams-by-event-list')).toBeInTheDocument();
    expect(screen.getByTestId('event-group-H-SP1')).toBeInTheDocument();
    expect(screen.getByTestId('event-group-H-SQ3')).toBeInTheDocument();
    expect(container.querySelector('.ems-teams-compact-grid')).toBeInTheDocument();
    expect(container.querySelector('.ems-compact-member-row')).toBeInTheDocument();
    expect(container.querySelector('table.ems-table')).not.toBeInTheDocument();
    expect(screen.queryByRole('group', { name: 'View Density' })).not.toBeInTheDocument();

    fireEvent.click(matchedBtn);
    expect(matchedBtn).toHaveAttribute('aria-pressed', 'true');
    expect(container.querySelector('.ems-teams-paired-list')).toBeInTheDocument();

    // Flipping back to By Event restores event-grouped view
    fireEvent.click(byEventBtn);
    expect(container.querySelector('.ems-teams-by-event-list')).toBeInTheDocument();
  });

  it('pairs Practice & Qualifier teams side-by-side when Matched Teams is selected', () => {
    const pTeam = makeTeam(10, 'H-SP1-1', 'practice', [makeMember(1, 'Alice', 'Smith'), makeMember(2, 'Ben', 'Jones')]);
    const qTeam = makeTeam(20, 'H-SQ3-1', 'qualifier', [makeMember(1, 'Alice', 'Smith')]);

    const { container } = render(
      <CohortsContinuityView
        level="silver"
        transport="hillwalking"
        rootUrl="/wp-json/ems/v1"
        nonce="test-nonce"
        units={[]}
        cohorts={[pTeam, qTeam]}
        practiceEvents={practiceEvents}
        qualifierEvents={qualifierEvents}
        practiceExplorers={poolExplorers}
        qualifierExplorers={poolExplorers}
        onRefreshAll={vi.fn()}
        onFeedback={vi.fn()}
      />
    );

    fireEvent.click(screen.getByRole('button', { name: /Matched Teams/i }));
    expect(container.querySelector('.ems-paired-card')).toBeInTheDocument();
    expect(screen.getByText(/1 split-date member/i)).toBeInTheDocument();
    expect(screen.getByText('Split date')).toBeInTheDocument();
  });

  it('collapses and expands the Explorers Pool drawer and auto-collapses when empty', () => {
    const { container } = render(
      <CohortsContinuityView
        level="silver"
        transport="hillwalking"
        rootUrl="/wp-json/ems/v1"
        nonce="test-nonce"
        units={[]}
        cohorts={[makeTeam(10, 'H-SP1-1', 'practice', [makeMember(1, 'Alice', 'Smith')])]}
        practiceEvents={practiceEvents}
        qualifierEvents={qualifierEvents}
        practiceExplorers={poolExplorers}
        qualifierExplorers={[]}
        onRefreshAll={vi.fn()}
        onFeedback={vi.fn()}
      />
    );

    fireEvent.click(screen.getByRole('button', { name: 'Collapse Pool' }));
    expect(container.querySelector('.ems-team-builder-layout--collapsed')).toBeInTheDocument();
    expect(screen.getByText(/Pool \(\d+\)/)).toBeInTheDocument();

    fireEvent.click(screen.getByRole('button', { name: 'Expand Pool' }));
    expect(container.querySelector('.ems-team-builder-layout--collapsed')).not.toBeInTheDocument();

    // Auto-collapse when unallocated count is 0 under Hide already allocated
    const bothMembers = [makeMember(1, 'Alice', 'Smith'), makeMember(2, 'Ben', 'Jones')];
    const { container: c2 } = render(
      <CohortsContinuityView
        level="silver"
        transport="hillwalking"
        rootUrl="/wp-json/ems/v1"
        nonce="test-nonce"
        units={[]}
        cohorts={[
          makeTeam(10, 'H-SP1-1', 'practice', bothMembers),
          makeTeam(20, 'H-SQ3-1', 'qualifier', bothMembers),
        ]}
        practiceEvents={practiceEvents}
        qualifierEvents={qualifierEvents}
        practiceExplorers={poolExplorers}
        qualifierExplorers={poolExplorers}
        onRefreshAll={vi.fn()}
        onFeedback={vi.fn()}
      />
    );
    expect(c2.querySelector('.ems-team-builder-layout--collapsed')).toBeInTheDocument();
    expect(screen.getByText('Pool (0)')).toBeInTheDocument();
  });

  it('displays member availability on team cards and in the pool even when allocated', () => {
    const pTeam = makeTeam(10, 'H-SP1-1', 'practice', [makeMember(1, 'Alice', 'Smith')]);
    const alicePool: MatrixExplorer[] = [
      {
        ...poolExplorers[0],
        available_events: ['H-SP1', 'H-SP2'],
      },
      poolExplorers[1],
    ];

    const { container } = render(
      <CohortsContinuityView
        level="silver"
        transport="hillwalking"
        rootUrl="/wp-json/ems/v1"
        nonce="test-nonce"
        units={[]}
        cohorts={[pTeam]}
        practiceEvents={practiceEvents}
        qualifierEvents={qualifierEvents}
        practiceExplorers={alicePool}
        qualifierExplorers={poolExplorers}
        onRefreshAll={vi.fn()}
        onFeedback={vi.fn()}
      />
    );

    // Team card member row shows Alice's practice availability codes without removing her
    const memberRow = container.querySelector('.ems-compact-member-row');
    expect(memberRow).toBeInTheDocument();
    expect(memberRow?.textContent).toContain('Alice Smith');
    expect(memberRow?.textContent).toContain('H-SP1');
    expect(memberRow?.textContent).toContain('H-SP2');

    // Uncheck "Hide already allocated" -> pool still shows Alice's availability alongside her team
    fireEvent.click(screen.getByRole('checkbox', { name: /Hide already allocated/i }));
    expect(screen.getByText(/Prac: H-SP1-1.*avail: H-SP1, H-SP2/i)).toBeInTheDocument();
  });

  it('moves a member directly to another same-stage team via inline Move picker', async () => {
    const pTeam1 = makeTeam(10, 'H-SP1-1', 'practice', [makeMember(1, 'Alice', 'Smith')]);
    const pTeam2 = {
      ...makeTeam(11, 'H-SP2-1', 'practice', [makeMember(2, 'Ben', 'Jones')]),
      expedition_id: 102,
      expedition_code: 'H-SP2',
      start_date: '2027-06-12',
    };
    const fetchMock = vi.fn().mockResolvedValue({
      ok: true,
      json: async () => ({ moved: true, from_team_id: 10, to_team_id: 11, notification_status: 'draft' }),
    });
    vi.stubGlobal('fetch', fetchMock);
    const onRefreshAll = vi.fn().mockResolvedValue(undefined);

    const { container } = render(
      <CohortsContinuityView
        level="silver"
        transport="hillwalking"
        rootUrl="/wp-json/ems/v1"
        nonce="test-nonce"
        units={[]}
        cohorts={[pTeam1, pTeam2]}
        practiceEvents={practiceEvents}
        qualifierEvents={qualifierEvents}
        practiceExplorers={[{ ...poolExplorers[0], available_events: ['H-SP1', 'H-SP2'] }, poolExplorers[1]]}
        qualifierExplorers={poolExplorers}
        onRefreshAll={onRefreshAll}
        onFeedback={vi.fn()}
      />
    );

    const moveBtn = container.querySelector('button[aria-label="Move Alice Smith"]') as HTMLButtonElement;
    expect(moveBtn).toBeInTheDocument();
    fireEvent.click(moveBtn);
    expect(screen.getByText(/Practice avail:/i)).toBeInTheDocument();
    expect(screen.getByRole('option', { name: /H-SP2-1.*Available/i })).toBeInTheDocument();

    fireEvent.click(screen.getByRole('button', { name: /^Move$/i }));
    await vi.waitFor(() => {
      expect(fetchMock).toHaveBeenCalledWith(
        '/wp-json/ems/v1/teams/10/members/move',
        expect.objectContaining({
          method: 'POST',
          body: JSON.stringify({ target_team_id: 11, expedition_signup_id: 1, scout_id: 1001 }),
        })
      );
      expect(onRefreshAll).toHaveBeenCalled();
    });
  });

  it('persists By Event / Matched Teams view mode in localStorage across remounts', () => {
    const pTeam = makeTeam(10, 'H-SP1-1', 'practice', [makeMember(1, 'Alice', 'Smith')]);
    const qTeam = makeTeam(20, 'H-SQ3-1', 'qualifier', [makeMember(1, 'Alice', 'Smith')]);

    const { unmount } = render(
      <CohortsContinuityView
        level="silver"
        transport="hillwalking"
        rootUrl="/wp-json/ems/v1"
        nonce="test-nonce"
        units={[]}
        cohorts={[pTeam, qTeam]}
        practiceEvents={practiceEvents}
        qualifierEvents={qualifierEvents}
        practiceExplorers={poolExplorers}
        qualifierExplorers={poolExplorers}
        onRefreshAll={vi.fn()}
        onFeedback={vi.fn()}
      />
    );

    expect(screen.getByRole('button', { name: /By Event/i })).toHaveAttribute('aria-pressed', 'true');
    fireEvent.click(screen.getByRole('button', { name: /Matched Teams/i }));
    expect(localStorage.getItem('ems_team_builder_view_mode')).toBe('matched');
    unmount();

    render(
      <CohortsContinuityView
        level="silver"
        transport="hillwalking"
        rootUrl="/wp-json/ems/v1"
        nonce="test-nonce"
        units={[]}
        cohorts={[pTeam, qTeam]}
        practiceEvents={practiceEvents}
        qualifierEvents={qualifierEvents}
        practiceExplorers={poolExplorers}
        qualifierExplorers={poolExplorers}
        onRefreshAll={vi.fn()}
        onFeedback={vi.fn()}
      />
    );

    expect(screen.getByRole('button', { name: /Matched Teams/i })).toHaveAttribute('aria-pressed', 'true');
    expect(screen.getByRole('button', { name: /By Event/i })).toHaveAttribute('aria-pressed', 'false');
  });

  it('groups by award level as top container in both By Event and Matched Teams and labels events with level pills', () => {
    const multiPracticeEvents: MatrixEvent[] = [
      ...practiceEvents,
      {
        id: 102,
        event_code: 'H-BP1',
        title: 'Bronze Practice 1',
        level: 'bronze',
        type: 'practice',
        transport: 'hillwalking',
        start_date: '2027-05-01',
        end_date: '2027-05-02',
        teams: [],
      },
    ];
    const multiQualifierEvents: MatrixEvent[] = [
      ...qualifierEvents,
      {
        id: 202,
        event_code: 'H-GQ1',
        title: 'Gold Qualifier 1',
        level: 'gold',
        type: 'qualifying',
        transport: 'hillwalking',
        start_date: '2027-08-10',
        end_date: '2027-08-14',
        teams: [],
      },
    ];

    const bronzeTeam = {
      ...makeTeam(31, 'H-BP1-1', 'practice', [makeMember(11, 'Bronze', 'Kid')]),
      expedition_id: 102,
      expedition_code: 'H-BP1',
    };
    const silverTeam = makeTeam(32, 'H-SP1-1', 'practice', [makeMember(1, 'Alice', 'Smith')]);
    const goldTeam = {
      ...makeTeam(33, 'H-GQ1-1', 'qualifier', [makeMember(21, 'Gold', 'Kid')]),
      expedition_id: 202,
      expedition_code: 'H-GQ1',
    };

    const { container } = render(
      <CohortsContinuityView
        level="bronze,silver,gold"
        transport="hillwalking"
        rootUrl="/wp-json/ems/v1"
        nonce="test-nonce"
        units={[]}
        cohorts={[goldTeam, silverTeam, bronzeTeam]}
        practiceEvents={multiPracticeEvents}
        qualifierEvents={multiQualifierEvents}
        practiceExplorers={poolExplorers}
        qualifierExplorers={poolExplorers}
        onRefreshAll={vi.fn()}
        onFeedback={vi.fn()}
      />
    );

    const levelGroups = Array.from(container.querySelectorAll('.ems-award-level-group')).map((el) =>
      el.getAttribute('data-testid')
    );
    expect(levelGroups).toEqual([
      'award-level-group-bronze',
      'award-level-group-silver',
      'award-level-group-gold',
    ]);

    expect(screen.getByTestId('event-level-badge-H-BP1')).toHaveTextContent('Bronze');
    expect(screen.getByTestId('event-level-badge-H-BP1')).toHaveClass('ems-pill--bronze');
    expect(screen.getByTestId('event-level-badge-H-SP1')).toHaveTextContent('Silver');
    expect(screen.getByTestId('event-level-badge-H-SP1')).toHaveClass('ems-pill--silver');
    expect(screen.getByTestId('event-level-badge-H-GQ1')).toHaveTextContent('Gold');
    expect(screen.getByTestId('event-level-badge-H-GQ1')).toHaveClass('ems-pill--gold');

    fireEvent.click(screen.getByRole('button', { name: /Matched Teams/i }));
    const matchedLevelGroups = Array.from(container.querySelectorAll('.ems-award-level-group')).map((el) =>
      el.getAttribute('data-testid')
    );
    expect(matchedLevelGroups).toEqual([
      'award-level-group-bronze',
      'award-level-group-silver',
      'award-level-group-gold',
    ]);
  });

  it('moves a whole team to another compatible same-stage event via Move to Event picker', async () => {
    const fetchMock = vi.fn().mockResolvedValue({
      ok: true,
      json: async () => ({
        moved: true,
        team_post_id: 10,
        name: 'H-SP2-1',
        ems_team_code: 'H-SP2-1',
        from_event_id: 101,
        to_event_id: 102,
        re_notify_count: 0,
      }),
    });
    vi.stubGlobal('fetch', fetchMock);

    const onRefreshAll = vi.fn().mockResolvedValue(undefined);
    const onFeedback = vi.fn();

    const twoPracticeEvents: MatrixEvent[] = [
      ...practiceEvents,
      {
        id: 102,
        event_code: 'H-SP2',
        title: 'Silver Practice 2',
        level: 'silver',
        type: 'practice',
        transport: 'hillwalking',
        start_date: '2027-06-20',
        end_date: '2027-06-21',
        teams: [],
      },
      {
        id: 103,
        event_code: 'H-BP1',
        title: 'Bronze Practice 1',
        level: 'bronze',
        type: 'practice',
        transport: 'hillwalking',
        start_date: '2027-05-01',
        end_date: '2027-05-02',
        teams: [],
      },
    ];

    const teamA = makeTeam(10, 'H-SP1-1', 'practice', [makeMember(1, 'Alice', 'Smith')]);

    render(
      <CohortsContinuityView
        level="silver"
        transport="hillwalking"
        rootUrl="/wp-json/ems/v1"
        nonce="test-nonce"
        units={[]}
        cohorts={[teamA]}
        practiceEvents={twoPracticeEvents}
        qualifierEvents={qualifierEvents}
        practiceExplorers={poolExplorers}
        qualifierExplorers={poolExplorers}
        onRefreshAll={onRefreshAll}
        onFeedback={onFeedback}
      />
    );

    fireEvent.click(screen.getByRole('button', { name: /Move to Event/i }));

    const select = screen.getByLabelText('Target event for moving H-SP1-1') as HTMLSelectElement;
    const optionTexts = Array.from(select.options).map((o) => o.textContent || '');
    expect(optionTexts.some((t) => t.includes('H-SP2'))).toBe(true);
    expect(optionTexts.some((t) => t.includes('H-SP1'))).toBe(false);
    expect(optionTexts.some((t) => t.includes('H-SQ1'))).toBe(false);
    expect(optionTexts.some((t) => t.includes('H-BP1'))).toBe(false);

    fireEvent.click(screen.getByRole('button', { name: 'Move Team' }));

    await waitFor(() => {
      expect(fetchMock).toHaveBeenCalledWith(
        '/wp-json/ems/v1/teams/10/move',
        expect.objectContaining({
          method: 'POST',
          body: JSON.stringify({ target_event_id: 102 }),
        })
      );
      expect(onRefreshAll).toHaveBeenCalled();
      expect(onFeedback).toHaveBeenCalledWith(
        expect.objectContaining({
          ok: true,
          msg: expect.stringContaining('Moved team "H-SP1-1" to H-SP2 as "H-SP2-1"'),
        })
      );
    });

    vi.unstubAllGlobals();
  });

  it('sorts member cards on each team alphabetically by first name', () => {
    const teamWithUnsortedMembers = makeTeam(10, 'H-SP1-1', 'practice', [
      makeMember(3, 'Zara', 'Adams'),
      makeMember(1, 'Alice', 'Zimmer'),
      makeMember(2, 'Ben', 'Miller'),
    ]);

    const { container } = render(
      <CohortsContinuityView
        level="silver"
        transport="hillwalking"
        rootUrl="/wp-json/ems/v1"
        nonce="test-nonce"
        units={[]}
        cohorts={[teamWithUnsortedMembers]}
        practiceEvents={practiceEvents}
        qualifierEvents={qualifierEvents}
        practiceExplorers={poolExplorers}
        qualifierExplorers={poolExplorers}
        onRefreshAll={vi.fn()}
        onFeedback={vi.fn()}
      />
    );

    const rowTexts = Array.from(container.querySelectorAll('.ems-compact-member-row')).map(
      (el) => el.textContent || ''
    );
    expect(rowTexts).toHaveLength(3);
    expect(rowTexts[0]).toContain('Alice Zimmer');
    expect(rowTexts[1]).toContain('Ben Miller');
    expect(rowTexts[2]).toContain('Zara Adams');
  });
});
