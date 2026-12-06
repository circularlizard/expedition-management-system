import React from 'react';
import { describe, it, expect, vi, beforeEach } from 'vitest';
import { render, screen, fireEvent, waitFor } from '@testing-library/react';
import { ResyncQualifierModal, computeQualifierResyncPlan } from './ResyncQualifierModal';
import { MatrixExplorer } from './cohortTypes';

const makeMember = (signupId: number, first: string, last: string, notif = 'draft') => ({
  id: signupId,
  expedition_signup_id: signupId,
  scout_id: 3000 + signupId,
  first_name: first,
  last_name: last,
  unit_name: 'Unit A',
  notification_status: notif,
});

const makeExplorer = (signupId: number, first: string, last: string, availableEvents: string[]): MatrixExplorer => ({
  expedition_signup_id: signupId,
  scout_id: 3000 + signupId,
  first_name: first,
  last_name: last,
  unit_name: 'Unit A',
  team_preferences: '',
  available_events: availableEvents,
  allocated_event_code: null,
  allocated_team_code: null,
  allocated_team_id: null,
  has_asn: false,
  additional_support_needs: '',
  first_aid_status: 'none',
});

describe('ResyncQualifierModal', () => {
  beforeEach(() => {
    vi.restoreAllMocks();
  });

  it('computes move and assign actions, leaves qualifier-only and unpaired practice teams alone, and marks unavailable unchecked', () => {
    const cohorts = [
      {
        id: 10,
        team_post_id: 10,
        name: 'H-SP1-1',
        expedition_id: 101,
        expedition_code: 'H-SP1',
        stage: 'practice',
        dofe_level: 'silver',
        members: [
          makeMember(1, 'Alice', 'Smith'),
          makeMember(2, 'Ben', 'Jones'),
          makeMember(3, 'Cara', 'Lee'),
        ],
      },
      {
        id: 11,
        team_post_id: 11,
        name: 'H-SP1-2',
        expedition_id: 101,
        expedition_code: 'H-SP1',
        stage: 'practice',
        dofe_level: 'silver',
        members: [makeMember(4, 'Dan', 'Brown')], // unpaired practice team
      },
      {
        id: 20,
        team_post_id: 20,
        name: 'H-SQ1-1',
        expedition_id: 201,
        expedition_code: 'H-SQ1',
        stage: 'qualifier',
        dofe_level: 'silver',
        members: [
          makeMember(1, 'Alice', 'Smith'),
          makeMember(99, 'QualOnly', 'Person'), // qualifier-only explorer
        ],
      },
      {
        id: 21,
        team_post_id: 21,
        name: 'H-SQ1-2',
        expedition_id: 201,
        expedition_code: 'H-SQ1',
        stage: 'qualifier',
        dofe_level: 'silver',
        members: [
          makeMember(2, 'Ben', 'Jones', 'notified'), // moved in Practice to H-SP1-1
        ],
      },
    ];

    const qualifierExplorers: MatrixExplorer[] = [
      makeExplorer(1, 'Alice', 'Smith', ['H-SQ1']),
      makeExplorer(2, 'Ben', 'Jones', ['H-SQ1']),
      makeExplorer(3, 'Cara', 'Lee', ['H-SQ2']), // unavailable for H-SQ1
    ];

    const plan = computeQualifierResyncPlan(cohorts, qualifierExplorers);
    expect(plan.unpairedPracticeTeams).toHaveLength(1);
    expect(plan.unpairedPracticeTeams[0].name).toBe('H-SP1-2');

    // Should propose moving Ben (available, notified) and assigning Cara (unavailable) to H-SQ1-1.
    // Alice is already in H-SQ1-1; QualOnly is left alone.
    expect(plan.actions).toHaveLength(2);
    const ben = plan.actions.find((a) => a.explorerName === 'Ben Jones')!;
    const cara = plan.actions.find((a) => a.explorerName === 'Cara Lee')!;

    expect(ben.type).toBe('move');
    expect(ben.fromTeamId).toBe(21);
    expect(ben.toTeamId).toBe(20);
    expect(ben.isAvailable).toBe(true);
    expect(ben.willReNotify).toBe(true);

    expect(cara.type).toBe('assign');
    expect(cara.toTeamId).toBe(20);
    expect(cara.isAvailable).toBe(false);
  });

  it('pre-selects only available moves and submits checked actions to POST /teams/resync-qualifier', async () => {
    const fetchMock = vi.fn().mockResolvedValue({
      ok: true,
      json: async () => ({
        applied_count: 1,
        skipped_count: 0,
        re_notify_count: 1,
        errors: [],
      }),
    });
    vi.stubGlobal('fetch', fetchMock);

    const onSynced = vi.fn().mockResolvedValue(undefined);
    const onClose = vi.fn();
    const onFeedback = vi.fn();

    const cohorts = [
      {
        id: 10,
        team_post_id: 10,
        name: 'H-SP1-1',
        expedition_id: 101,
        expedition_code: 'H-SP1',
        stage: 'practice',
        dofe_level: 'silver',
        members: [
          makeMember(1, 'Alice', 'Smith'),
          makeMember(2, 'Ben', 'Jones'),
          makeMember(3, 'Cara', 'Lee'),
        ],
      },
      {
        id: 20,
        team_post_id: 20,
        name: 'H-SQ1-1',
        expedition_id: 201,
        expedition_code: 'H-SQ1',
        stage: 'qualifier',
        dofe_level: 'silver',
        members: [makeMember(1, 'Alice', 'Smith')],
      },
      {
        id: 21,
        team_post_id: 21,
        name: 'H-SQ1-2',
        expedition_id: 201,
        expedition_code: 'H-SQ1',
        stage: 'qualifier',
        dofe_level: 'silver',
        members: [makeMember(2, 'Ben', 'Jones', 'notified')],
      },
    ];

    const qualifierExplorers: MatrixExplorer[] = [
      makeExplorer(1, 'Alice', 'Smith', ['H-SQ1']),
      makeExplorer(2, 'Ben', 'Jones', ['H-SQ1']),
      makeExplorer(3, 'Cara', 'Lee', ['H-SQ2']),
    ];

    render(
      <ResyncQualifierModal
        isOpen={true}
        onClose={onClose}
        cohorts={cohorts}
        qualifierExplorers={qualifierExplorers}
        rootUrl="/wp-json/ems/v1"
        nonce="test-nonce"
        onSynced={onSynced}
        onFeedback={onFeedback}
      />
    );

    const checkboxes = screen.getAllByRole('checkbox') as HTMLInputElement[];
    expect(checkboxes).toHaveLength(2);
    // Ben (available) is checked; Cara (unavailable) is unchecked
    expect(checkboxes[0].checked).toBe(true);
    expect(checkboxes[1].checked).toBe(false);
    expect(screen.getByText(/Unavailable \(H-SQ1\)/i)).toBeInTheDocument();

    fireEvent.click(screen.getByRole('button', { name: /Apply Selected Moves \(1\)/i }));

    await waitFor(() => {
      expect(fetchMock).toHaveBeenCalledWith(
        '/wp-json/ems/v1/teams/resync-qualifier',
        expect.objectContaining({
          method: 'POST',
          body: JSON.stringify({
            actions: [
              {
                type: 'move',
                from_team_id: 21,
                to_team_id: 20,
                expedition_signup_id: 2,
                scout_id: 3002,
              },
            ],
          }),
        })
      );
      expect(onSynced).toHaveBeenCalled();
      expect(onClose).toHaveBeenCalled();
      expect(onFeedback).toHaveBeenCalledWith(
        expect.objectContaining({
          ok: true,
          msg: expect.stringContaining('Synced 1 Qualifier member change(s)'),
        })
      );
    });

    vi.unstubAllGlobals();
  });
});
