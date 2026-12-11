import React from 'react';
import { describe, it, expect, vi, beforeEach } from 'vitest';
import { render, screen, fireEvent, waitFor, within } from '@testing-library/react';
import CohortsContinuityView from '../../resources/js/admin/expedition-board/CohortsContinuityView';
import { Cohort, MatrixEvent, MatrixExplorer } from '../../resources/js/admin/expedition-board/cohortTypes';

const mockPracticeEvents: MatrixEvent[] = [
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

const mockQualifierEvents: MatrixEvent[] = [
  {
    id: 201,
    event_code: 'H-SQ2',
    title: 'Silver Qualifier 2',
    level: 'silver',
    type: 'qualifying',
    transport: 'hillwalking',
    start_date: '2027-07-18',
    end_date: '2027-07-20',
    teams: [],
  },
];

const mockCohorts: Cohort[] = [
  {
    id: 11,
    name: 'Cohort Alpha',
    dofe_level: 'silver',
    transport_mode: 'foot',
    practice_expedition_id: null,
    qualifier_expedition_id: null,
    practice_team_post_id: null,
    qualifier_team_post_id: null,
    cohort_status: 'forming',
    notes: null,
    created_by: 1,
    created_at: '2026-11-16T00:00:00Z',
    updated_at: '2026-11-16T00:00:00Z',
    member_count: 2,
    members: [
      {
        id: 1,
        cohort_id: 11,
        expedition_signup_id: 501,
        scout_id: 1001,
        availability_override: null,
        member_status: 'active',
        notification_status: 'draft',
        notes: null,
        unit_id: 10,
        unit_name: 'Unit A',
        first_name: 'Alice',
        last_name: 'MacLeod',
        explorer_first_name: 'Alice',
        explorer_last_name: 'MacLeod',
        explorer_email: 'alice@example.com',
        parent_email: null,
        dofe_level: 'silver',
        expedition_preferences: null,
        additional_support_needs: null,
        asn_validated: null,
        first_aid_status: 'first_response',
        first_aid_expiry: '2028-01-01',
        first_aid_level: 'first_response',
        signup_status: 'pending',
      },
      {
        id: 2,
        cohort_id: 11,
        expedition_signup_id: 502,
        scout_id: 0,
        availability_override: null,
        member_status: 'active',
        notification_status: 'draft',
        notes: null,
        unit_id: 10,
        unit_name: 'Unit A',
        first_name: 'Ben',
        last_name: 'Fraser',
        explorer_first_name: 'Ben',
        explorer_last_name: 'Fraser',
        explorer_email: 'ben@example.com',
        parent_email: null,
        dofe_level: 'silver',
        expedition_preferences: null,
        additional_support_needs: null,
        asn_validated: null,
        first_aid_status: 'none',
        first_aid_expiry: null,
        first_aid_level: null,
        signup_status: 'pending',
      },
    ],
  },
];

const mockScheduleCandidates = [
  {
    expedition_id: 101,
    expedition_code: 'H-SP1',
    title: 'Silver Practice 1',
    expedition_date: '2027-06-05',
    stage: 'practice',
    available_count: 1,
    total_count: 2,
    unavailable_members: [
      {
        expedition_signup_id: 502,
        scout_id: 0,
        name: 'Ben Fraser',
      },
    ],
    first_aid_count: 1,
    asn_count: 0,
    size_valid: false,
  },
  {
    expedition_id: 201,
    expedition_code: 'H-SQ2',
    title: 'Silver Qualifier 2',
    expedition_date: '2027-07-18',
    stage: 'qualifier',
    available_count: 2,
    total_count: 2,
    unavailable_members: [],
    first_aid_count: 1,
    asn_count: 0,
    size_valid: false,
  },
];

describe('CohortsContinuityView — Event-Scoped Team Builder', () => {
  beforeEach(() => {
    vi.restoreAllMocks();
  });

  it('renders existing teams and creates a new event-scoped team via POST /teams', async () => {
    const onRefreshAll = vi.fn().mockResolvedValue(undefined);
    const onFeedback = vi.fn();

    const fetchMock = vi.fn(async (url: string, init?: RequestInit) => {
      if (url.includes('/teams') && init?.method === 'POST') {
        return {
          ok: true,
          json: async () => ({ id: 99, name: 'H-SP1-2' }),
        };
      }
      return { ok: true, json: async () => ({}) };
    });

    global.fetch = fetchMock as unknown as typeof fetch;

    const explorers: MatrixExplorer[] = [];
    const teams = mockCohorts.map((c) => ({
      ...c,
      team_post_id: c.id,
      expedition_id: 101,
      event_code: 'H-SP1',
      event_title: 'Silver Practice 1',
      stage: 'practice',
      start_date: '2027-06-05',
    }));

    render(
      <CohortsContinuityView
        level="silver"
        transport="hillwalking"
        rootUrl="https://example.com/wp-json/ems/v1"
        nonce="test-nonce"
        units={[]}
        cohorts={teams}
        practiceEvents={mockPracticeEvents}
        qualifierEvents={mockQualifierEvents}
        practiceExplorers={explorers}
        qualifierExplorers={explorers}
        onRefreshAll={onRefreshAll}
        onFeedback={onFeedback}
      />
    );

    expect(screen.getByRole('heading', { name: 'Cohort Alpha' })).toBeInTheDocument();
    expect(screen.getByText('Alice MacLeod')).toBeInTheDocument();
    expect(screen.getByText('Ben Fraser')).toBeInTheDocument();

    const eventSelect = screen.getByLabelText(/Select event for new team/i);
    fireEvent.change(eventSelect, { target: { value: '101' } });

    const createBtn = screen.getByRole('button', { name: /Create Team/i });
    fireEvent.click(createBtn);

    await waitFor(() => {
      const postCall = fetchMock.mock.calls.find(
        (c: any[]) => String(c[0]).endsWith('/teams') && c[1]?.method === 'POST'
      );
      expect(postCall).toBeTruthy();
      const body = JSON.parse(String(postCall![1]?.body));
      expect(body).toEqual({
        expedition_id: 101,
        team_code: '',
      });
    });

    expect(onRefreshAll).toHaveBeenCalled();
  });

  it('supports selecting and creating teams for training events without paired qualifiers', async () => {
    const fetchMock = vi.fn().mockResolvedValue({
      ok: true,
      json: async () => ({ id: 88, name: 'H-TR1-B' }),
    });
    vi.stubGlobal('fetch', fetchMock);
    const onRefreshAll = vi.fn().mockResolvedValue(undefined);
    const onFeedback = vi.fn();

    const trainingEvents: MatrixEvent[] = [
      {
        id: 301,
        event_code: 'H-TR1',
        title: 'Hillwalking Training Weekend',
        level: 'silver',
        type: 'training',
        transport: 'hillwalking',
        start_date: '2027-04-10',
        end_date: '2027-04-12',
        teams: [],
      },
    ];

    const trainingTeams = [
      {
        id: 77,
        team_post_id: 77,
        name: 'H-TR1-A',
        team_code: 'H-TR1-A',
        expedition_id: 301,
        expedition_code: 'H-TR1',
        expedition_title: 'Hillwalking Training Weekend',
        stage: 'training',
        dofe_level: 'silver',
        start_date: '2027-04-10',
        members: [],
      },
    ];

    render(
      <CohortsContinuityView
        level="silver"
        transport="hillwalking"
        rootUrl="https://example.com/wp-json/ems/v1"
        nonce="test-nonce"
        units={[]}
        cohorts={trainingTeams}
        trainingEvents={trainingEvents}
        practiceEvents={mockPracticeEvents}
        qualifierEvents={mockQualifierEvents}
        trainingExplorers={[]}
        practiceExplorers={[]}
        qualifierExplorers={[]}
        onRefreshAll={onRefreshAll}
        onFeedback={onFeedback}
      />
    );

    expect(screen.getByRole('button', { name: 'Training' })).toBeInTheDocument();
    const eventSelect = screen.getByLabelText(/Select event for new team/i);
    expect(eventSelect.innerHTML).toContain('[Training] H-TR1');

    fireEvent.change(eventSelect, { target: { value: '301' } });
    fireEvent.click(screen.getAllByRole('button', { name: /Create Team/i })[0]);

    await waitFor(() => {
      const postCall = fetchMock.mock.calls.find(
        (c: any[]) => String(c[0]).endsWith('/teams') && c[1]?.method === 'POST'
      );
      expect(postCall).toBeTruthy();
      expect(JSON.parse(String(postCall![1]?.body))).toEqual({
        expedition_id: 301,
        team_code: '',
      });
    });

    // Training team renders cleanly without "Copy to Qualifier"
    expect(screen.getByRole('heading', { name: 'H-TR1-A' })).toBeInTheDocument();
    expect(screen.queryByRole('button', { name: /Copy to Qualifier/i })).not.toBeInTheDocument();
  });

  it('renders 0-team training events with direct Create Team action when Training filter is active and preserves empty state when no events match', async () => {
    const fetchMock = vi.fn().mockResolvedValue({
      ok: true,
      json: async () => ({ id: 91, name: 'H-T1-1' }),
    });
    vi.stubGlobal('fetch', fetchMock);
    const onRefreshAll = vi.fn().mockResolvedValue(undefined);
    const onFeedback = vi.fn();

    const trainingEvents: MatrixEvent[] = [
      {
        id: 305,
        event_code: 'H-T1',
        title: 'Combined 1-day Training (Hill)',
        level: 'silver',
        type: 'training',
        transport: 'hillwalking',
        start_date: '2027-05-08',
        end_date: '2027-05-08',
        teams: [],
      },
    ];

    const trainingExplorers: MatrixExplorer[] = [
      {
        expedition_signup_id: 601,
        scout_id: 2001,
        first_name: 'Cara',
        last_name: 'Reid',
        unit_name: 'BO-Kelso',
        team_preferences: '',
        available_events: ['H-T1'],
        allocated_event_code: null,
        allocated_team_code: null,
        allocated_team_id: null,
        has_asn: false,
        additional_support_needs: '',
        first_aid_status: 'none',
      },
    ];

    const { rerender } = render(
      <CohortsContinuityView
        level="silver"
        transport="hillwalking"
        rootUrl="https://example.com/wp-json/ems/v1"
        nonce="test-nonce"
        units={[]}
        cohorts={[]}
        trainingEvents={trainingEvents}
        practiceEvents={mockPracticeEvents}
        qualifierEvents={mockQualifierEvents}
        trainingExplorers={trainingExplorers}
        practiceExplorers={[]}
        qualifierExplorers={[]}
        onRefreshAll={onRefreshAll}
        onFeedback={onFeedback}
      />
    );

    fireEvent.click(screen.getByRole('button', { name: 'Training' }));

    expect(screen.queryByText(/No event teams found for this level\/transport yet/i)).not.toBeInTheDocument();
    const eventGroup = screen.getByTestId('event-group-H-T1');
    expect(eventGroup).toBeInTheDocument();
    expect(within(eventGroup).getByText(/Combined 1-day Training \(Hill\)/i)).toBeInTheDocument();
    expect(within(eventGroup).getByText(/0 teams · 0 explorers/i)).toBeInTheDocument();

    fireEvent.click(screen.getByRole('button', { name: /Create team for H-T1/i }));

    await waitFor(() => {
      const postCall = fetchMock.mock.calls.find(
        (c: any[]) => String(c[0]).endsWith('/teams') && c[1]?.method === 'POST'
      );
      expect(postCall).toBeTruthy();
      expect(JSON.parse(String(postCall![1]?.body))).toEqual({
        expedition_id: 305,
        team_code: '',
      });
    });

    // When zero matching training events exist, keep the empty state
    rerender(
      <CohortsContinuityView
        level="silver"
        transport="hillwalking"
        rootUrl="https://example.com/wp-json/ems/v1"
        nonce="test-nonce"
        units={[]}
        cohorts={[]}
        trainingEvents={[]}
        practiceEvents={mockPracticeEvents}
        qualifierEvents={mockQualifierEvents}
        trainingExplorers={trainingExplorers}
        practiceExplorers={[]}
        qualifierExplorers={[]}
        onRefreshAll={onRefreshAll}
        onFeedback={onFeedback}
      />
    );

    expect(screen.getByText(/No event teams found for this level\/transport yet/i)).toBeInTheDocument();
  });

  it('assigns an explorer from Explorers Pool into a training team', async () => {
    const fetchMock = vi.fn().mockResolvedValue({
      ok: true,
      json: async () => ({ added: 1 }),
    });
    vi.stubGlobal('fetch', fetchMock);
    const onRefreshAll = vi.fn().mockResolvedValue(undefined);
    const onFeedback = vi.fn();

    const trainingEvents: MatrixEvent[] = [
      {
        id: 305,
        event_code: 'H-T1',
        title: 'Combined 1-day Training (Hill)',
        level: 'silver',
        type: 'training',
        transport: 'hillwalking',
        start_date: '2027-05-08',
        end_date: '2027-05-08',
        teams: [],
      },
    ];

    const trainingTeams = [
      {
        id: 91,
        team_post_id: 91,
        name: 'H-T1-1',
        team_code: 'H-T1-1',
        expedition_id: 305,
        expedition_code: 'H-T1',
        expedition_title: 'Combined 1-day Training (Hill)',
        stage: 'training',
        dofe_level: 'silver',
        start_date: '2027-05-08',
        members: [],
      },
    ];

    const trainingExplorers: MatrixExplorer[] = [
      {
        expedition_signup_id: 601,
        scout_id: 2001,
        first_name: 'Cara',
        last_name: 'Reid',
        unit_name: 'BO-Kelso',
        team_preferences: '',
        available_events: ['H-T1'],
        allocated_event_code: null,
        allocated_team_code: null,
        allocated_team_id: null,
        has_asn: false,
        additional_support_needs: '',
        first_aid_status: 'none',
      },
    ];

    render(
      <CohortsContinuityView
        level="silver"
        transport="hillwalking"
        rootUrl="https://example.com/wp-json/ems/v1"
        nonce="test-nonce"
        units={[]}
        cohorts={trainingTeams}
        trainingEvents={trainingEvents}
        practiceEvents={[]}
        qualifierEvents={[]}
        trainingExplorers={trainingExplorers}
        practiceExplorers={[]}
        qualifierExplorers={[]}
        onRefreshAll={onRefreshAll}
        onFeedback={onFeedback}
      />
    );

    fireEvent.click(screen.getByRole('button', { name: 'Training' }));

    const checkbox = screen.getByRole('checkbox', { name: /Select Cara Reid/i });
    fireEvent.click(checkbox);

    fireEvent.click(screen.getByRole('button', { name: /Add 1 Selected/i }));

    await waitFor(() => {
      const postCall = fetchMock.mock.calls.find(
        (c: any[]) => String(c[0]).endsWith('/teams/91/members') && c[1]?.method === 'POST'
      );
      expect(postCall).toBeTruthy();
      expect(JSON.parse(String(postCall![1]?.body))).toEqual({
        expedition_signup_ids: [601],
      });
    });
  });

  it('copies a practice team to a training event via Copy to Event', async () => {
    const fetchMock = vi.fn().mockResolvedValue({
      ok: true,
      json: async () => ({ id: 92, name: 'H-T1-2', copied_count: 1 }),
    });
    vi.stubGlobal('fetch', fetchMock);
    const onRefreshAll = vi.fn().mockResolvedValue(undefined);
    const onFeedback = vi.fn();

    const trainingEvents: MatrixEvent[] = [
      {
        id: 305,
        event_code: 'H-T1',
        title: 'Combined 1-day Training (Hill)',
        level: 'silver',
        type: 'training',
        transport: 'hillwalking',
        start_date: '2027-05-08',
        end_date: '2027-05-08',
        teams: [],
      },
    ];

    const practiceTeams = [
      {
        id: 55,
        team_post_id: 55,
        name: 'H-SP1-1',
        team_code: 'H-SP1-1',
        expedition_id: 101,
        expedition_code: 'H-SP1',
        expedition_title: 'Silver Practice 1',
        stage: 'practice',
        dofe_level: 'silver',
        start_date: '2027-06-05',
        members: [
          {
            id: 1,
            expedition_signup_id: 601,
            scout_id: 2001,
            first_name: 'Cara',
            last_name: 'Reid',
            unit_name: 'BO-Kelso',
            notification_status: 'draft',
            offer_status: 'pending',
            first_aid_status: 'none',
            first_aid_level: 'none',
            expedition_preferences: null,
          },
        ],
      },
    ];

    render(
      <CohortsContinuityView
        level="silver"
        transport="hillwalking"
        rootUrl="https://example.com/wp-json/ems/v1"
        nonce="test-nonce"
        units={[]}
        cohorts={practiceTeams}
        trainingEvents={trainingEvents}
        practiceEvents={mockPracticeEvents}
        qualifierEvents={mockQualifierEvents}
        trainingExplorers={[]}
        practiceExplorers={[]}
        qualifierExplorers={[]}
        onRefreshAll={onRefreshAll}
        onFeedback={onFeedback}
      />
    );

    fireEvent.click(screen.getByRole('button', { name: /Copy to Event/i }));

    const targetSelect = screen.getByLabelText(/Target event for copying H-SP1-1/i);
    expect(targetSelect.innerHTML).toContain('[Qualifier] H-SQ2');
    expect(targetSelect.innerHTML).toContain('[Training] H-T1');

    fireEvent.change(targetSelect, { target: { value: '305' } });
    fireEvent.click(screen.getByRole('button', { name: /Copy Team/i }));

    await waitFor(() => {
      const postCall = fetchMock.mock.calls.find(
        (c: any[]) => String(c[0]).endsWith('/teams/55/copy-to-event') && c[1]?.method === 'POST'
      );
      expect(postCall).toBeTruthy();
      expect(JSON.parse(String(postCall![1]?.body))).toEqual({
        target_expedition_id: 305,
      });
    });

    expect(onFeedback).toHaveBeenCalledWith({
      ok: true,
      msg: 'Copied 1 member(s) into Training team "H-T1-2".',
    });
  });
});
