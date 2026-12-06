import React from 'react';
import { describe, it, expect, vi, beforeEach, afterEach } from 'vitest';
import { render, screen, fireEvent, waitFor } from '@testing-library/react';
import { DateConflictResolverModal } from './DateConflictResolverModal';
import { TeamScopeBar } from './TeamScopeBar';

describe('DateConflictResolverModal and TeamScopeBar actions', () => {
  const originalFetch = globalThis.fetch;

  beforeEach(() => {
    vi.restoreAllMocks();
  });

  afterEach(() => {
    globalThis.fetch = originalFetch;
  });

  it('renders Resolve Conflicts and Export Review PDF buttons in TeamScopeBar and triggers callbacks', () => {
    const onResolve = vi.fn();
    const onExportPdf = vi.fn();

    render(
      <TeamScopeBar
        levels={['silver']}
        transport="hillwalking"
        pendingNotifyCount={0}
        onChangeLevels={vi.fn()}
        onChangeTransport={vi.fn()}
        onOpenNotify={vi.fn()}
        onOpenConflictResolver={onResolve}
        onExportPdf={onExportPdf}
      />
    );

    fireEvent.click(screen.getByRole('button', { name: /Resolve Conflicts/i }));
    expect(onResolve).toHaveBeenCalledTimes(1);

    fireEvent.click(screen.getByRole('button', { name: /Export Review PDF/i }));
    expect(onExportPdf).toHaveBeenCalledTimes(1);
  });

  it('fetches conflict solutions and applies a 1-for-1 swap via POST /teams/swap-members', async () => {
    const onResolved = vi.fn().mockResolvedValue(undefined);
    const onFeedback = vi.fn();

    const mockFetch = vi.fn(async (url: string, opts?: RequestInit) => {
      if (url.includes('/teams-builder/conflict-solutions')) {
        return {
          ok: true,
          status: 200,
          json: async () => ({
            summary: {
              total_conflicts: 1,
              unavailable_count: 1,
              split_date_count: 0,
              solvable_count: 1,
            },
            conflicts: [
              {
                conflict_id: 'practice_101_10',
                conflict_type: 'unavailable',
                stage: 'practice',
                expedition_signup_id: 10,
                scout_id: 30010,
                explorer_name: 'Ben Jones',
                unit_name: 'Pentland ESU',
                team_post_id: 101,
                team_name: 'H-SP1-1',
                expedition_code: 'H-SP1',
                available_codes: ['H-SP2'],
                other_stage_team_code: null,
                paired_partner_team_id: null,
                paired_partner_team_name: null,
                reason: 'Assigned to H-SP1-1 (H-SP1) which is not in their available Practice dates.',
                proposals: [
                  {
                    type: 'swap',
                    score: 120,
                    summary: 'Swap Ben Jones (H-SP1-1) ↔ Eve Scott (H-SP2-1)',
                    positives: ['Resolves unavailable date', 'Preserves team sizes'],
                    warnings: [],
                    impact: {
                      explorer_a: {
                        name: 'Ben Jones',
                        unit_name: 'Pentland ESU',
                        target_team_units: { 'Pentland ESU': 1, 'Braid ESU': 5 },
                        wishlist_matched: ['Sam Green'],
                        wishlist_left_behind: ['Alice Smith'],
                        unit_mates_matched: ['Sam Green'],
                        unit_mates_left_behind: ['Alice Smith'],
                      },
                      explorer_b: {
                        name: 'Eve Scott',
                        unit_name: 'Braid ESU',
                        target_team_units: { 'Pentland ESU': 1, 'Leith ESU': 2 },
                        wishlist_matched: [],
                        wishlist_left_behind: ['Fiona Reid'],
                        unit_mates_matched: [],
                        unit_mates_left_behind: ['Fiona Reid'],
                      },
                    },
                    action_payload: {
                      from_team_id: 101,
                      to_team_id: 102,
                      member_a_signup_id: 10,
                      member_a_scout_id: 30010,
                      member_b_signup_id: 20,
                      member_b_scout_id: 30020,
                      member_b_name: 'Eve Scott',
                    },
                  },
                ],
              },
            ],
          }),
        } as Response;
      }

      if (url.includes('/teams/swap-members') && opts?.method === 'POST') {
        return {
          ok: true,
          status: 200,
          json: async () => ({ swapped: true }),
        } as Response;
      }

      return { ok: false, status: 404, json: async () => ({}) } as Response;
    });

    globalThis.fetch = mockFetch as unknown as typeof fetch;

    render(
      <DateConflictResolverModal
        isOpen={true}
        onClose={vi.fn()}
        levels={['silver']}
        transport="hillwalking"
        rootUrl="/wp-json/ems/v1"
        nonce="test-nonce"
        onResolved={onResolved}
        onFeedback={onFeedback}
      />
    );

    await waitFor(() => {
      expect(screen.getByText(/Swap Ben Jones \(H-SP1-1\) ↔ Eve Scott \(H-SP2-1\)/)).toBeTruthy();
      expect(screen.getByText(/Pentland ESU \(1\), Braid ESU \(5\)/)).toBeTruthy();
      expect(screen.getByText(/Wishlist: Sam Green/)).toBeTruthy();
      expect(screen.getByText(/Wishlist: Alice Smith/)).toBeTruthy();
      expect(screen.getByText(/Swap partner: Eve Scott/)).toBeTruthy();
      expect(screen.getByText(/Wishlist: Fiona Reid/)).toBeTruthy();
    });

    fireEvent.click(screen.getByRole('button', { name: /Apply Swap/i }));

    await waitFor(() => {
      expect(mockFetch).toHaveBeenCalledWith(
        '/wp-json/ems/v1/teams/swap-members',
        expect.objectContaining({
          method: 'POST',
        })
      );
      expect(onResolved).toHaveBeenCalled();
      expect(onFeedback).toHaveBeenCalledWith(
        expect.objectContaining({ ok: true })
      );
    });
  });
});
