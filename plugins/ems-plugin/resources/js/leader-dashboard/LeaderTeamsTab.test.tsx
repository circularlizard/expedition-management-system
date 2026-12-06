import React from 'react';
import { describe, it, expect, vi, beforeEach, afterEach } from 'vitest';
import { render, screen, fireEvent, waitFor } from '@testing-library/react';
import { LeaderTeamsTab } from './LeaderTeamsTab';

describe('LeaderTeamsTab', () => {
  const originalFetch = globalThis.fetch;

  beforeEach(() => {
    vi.restoreAllMocks();
  });

  afterEach(() => {
    globalThis.fetch = originalFetch;
  });

  it('groups cards by event by default, shows prominent names with secondary unit, only unavailable flag, and toggles to Matched Teams', async () => {
    const mockFetch = vi.fn(async () => ({
      ok: true,
      status: 200,
      json: async () => ({
        visibility: 'review',
        scope_labels: ['PE-Wildfire'],
        is_all_units: false,
        events_legend: [],
        paired_rows: [
          {
            practice: {
              team_post_id: 101,
              name: 'H-SP2-2',
              expedition_code: 'H-SP2',
              expedition_title: 'Pentlands Practice 2',
              start_date: '2026-06-04',
              date_label: '4–6 Jun',
              stage: 'practice',
              dofe_level: 'silver',
              member_count: 2,
              size_ok: false,
            },
            qualifier: {
              team_post_id: 201,
              name: 'H-SQ3-2',
              expedition_code: 'H-SQ3',
              expedition_title: 'Borders Qualifier 3',
              start_date: '2026-09-10',
              date_label: '10–12 Sep',
              stage: 'qualifier',
              dofe_level: 'silver',
              member_count: 1,
              size_ok: false,
            },
            split_count: 1,
            unified_members: [
              {
                explorer_name: 'Kara Lear',
                unit_name: 'PE-Wildfire',
                membership: 'both',
                is_own_scope: true,
                practice_unavailable: true,
                qualifier_unavailable: false,
              },
              {
                explorer_name: 'Dylan Ballantyne',
                unit_name: 'BR-SMESU',
                membership: 'practice_only',
                is_own_scope: false,
              },
            ],
          },
        ],
        unpaired_qualifiers: [],
      }),
    }));

    globalThis.fetch = mockFetch as unknown as typeof fetch;

    render(<LeaderTeamsTab rootUrl="/wp-json/ems/v1" nonce="test-nonce" />);

    await waitFor(() => {
      expect(screen.getAllByText(/PE-Wildfire/).length).toBeGreaterThanOrEqual(2);
      expect(screen.getByText(/Pentlands Practice 2/)).toBeTruthy();
      expect(screen.getByText(/Borders Qualifier 3/)).toBeTruthy();
      expect(screen.getAllByText('Kara Lear').length).toBe(2);
      expect(screen.getByText('Dylan Ballantyne')).toBeTruthy();
      expect(screen.getByText('Unavailable this date')).toBeTruthy();
      expect(screen.queryByText(/Alt\. Dates/i)).toBeNull();
      expect(screen.queryByText(/ASN/i)).toBeNull();
    });

    const byEventBtn = screen.getByRole('button', { name: /By Event/i });
    const matchedBtn = screen.getByRole('button', { name: /Matched Teams/i });
    expect(byEventBtn).toHaveAttribute('aria-pressed', 'true');
    expect(byEventBtn).toHaveClass('ems-teams-toggle-btn--active');
    expect(matchedBtn).toHaveAttribute('aria-pressed', 'false');

    // Switch to Matched Teams view
    fireEvent.click(matchedBtn);
    expect(matchedBtn).toHaveAttribute('aria-pressed', 'true');
    expect(matchedBtn).toHaveClass('ems-teams-toggle-btn--active');
    expect(byEventBtn).toHaveAttribute('aria-pressed', 'false');
    expect(screen.getByText('H-SP2-2')).toBeTruthy();
    expect(screen.getByText('H-SQ3-2')).toBeTruthy();
  });

  it('renders all teams for admin even when visibility is hidden', async () => {
    const mockFetch = vi.fn(async () => ({
      ok: true,
      status: 200,
      json: async () => ({
        visibility: 'hidden',
        is_admin: true,
        scope_labels: ['All Units'],
        is_all_units: true,
        events_legend: [],
        paired_rows: [
          {
            practice: {
              team_post_id: 101,
              name: 'H-SP2-2',
              expedition_code: 'H-SP2',
              date_label: '4–6 Jun',
              stage: 'practice',
              dofe_level: 'silver',
              member_count: 1,
              size_ok: false,
            },
            qualifier: null,
            split_count: 0,
            unified_members: [
              {
                explorer_name: 'Kara Lear',
                unit_name: 'PE-Wildfire',
                membership: 'practice_only',
                is_own_scope: true,
              },
            ],
          },
        ],
        unpaired_qualifiers: [],
      }),
    }));

    globalThis.fetch = mockFetch as unknown as typeof fetch;

    render(<LeaderTeamsTab rootUrl="/wp-json/ems/v1" nonce="test-nonce" />);

    await waitFor(() => {
      expect(screen.getByText(/Admin View/)).toBeTruthy();
      expect(screen.getByText('H-SP2-2')).toBeTruthy();
      expect(screen.getByText('Kara Lear')).toBeTruthy();
    });
  });

  it('only shows filters for scheduled levels and hides transport filter when only one mode is scheduled', async () => {
    const mockFetch = vi.fn(async () => ({
      ok: true,
      status: 200,
      json: async () => ({
        visibility: 'review',
        is_admin: false,
        scope_labels: ['All Units'],
        is_all_units: true,
        available_scopes: {
          levels: ['silver', 'gold'],
          transports: ['hillwalking'],
          by_level: {
            silver: ['hillwalking'],
            gold: ['hillwalking'],
          },
        },
        events_legend: [],
        paired_rows: [],
        unpaired_qualifiers: [],
      }),
    }));

    globalThis.fetch = mockFetch as unknown as typeof fetch;

    render(<LeaderTeamsTab rootUrl="/wp-json/ems/v1" nonce="test-nonce" />);

    await waitFor(() => {
      expect(screen.getByRole('button', { name: 'Silver' })).toBeTruthy();
      expect(screen.getByRole('button', { name: 'Gold' })).toBeTruthy();
      expect(screen.queryByRole('button', { name: 'Bronze' })).toBeNull();
      expect(screen.queryByRole('button', { name: /Paddling/i })).toBeNull();
      expect(screen.queryByRole('button', { name: /Biking/i })).toBeNull();
    });
  });

  it('distinguishes Unavailable this date from Unavailable all dates when no planned event matches', async () => {
    const mockFetch = vi.fn(async () => ({
      ok: true,
      status: 200,
      json: async () => ({
        visibility: 'review',
        scope_labels: ['PE-Wildfire'],
        is_all_units: false,
        events_legend: [
          { event_code: 'H-SP1', stage: 'practice', date_label: '1–3 May' },
          { event_code: 'H-SP2', stage: 'practice', date_label: '4–6 Jun' },
        ],
        paired_rows: [
          {
            practice: {
              team_post_id: 101,
              name: 'H-SP2-1',
              expedition_code: 'H-SP2',
              expedition_title: 'Pentlands Practice 2',
              start_date: '2026-06-04',
              date_label: '4–6 Jun',
              stage: 'practice',
              dofe_level: 'silver',
              member_count: 2,
              size_ok: false,
            },
            qualifier: null,
            split_count: 0,
            unified_members: [
              {
                explorer_name: 'Alice Alt',
                unit_name: 'PE-Wildfire',
                membership: 'practice_only',
                is_own_scope: true,
                practice_unavailable: true,
                practice_alt_codes: ['H-SP1'],
              },
              {
                explorer_name: 'Bob None',
                unit_name: 'PE-Wildfire',
                membership: 'practice_only',
                is_own_scope: true,
                practice_unavailable: true,
                practice_alt_codes: ['NONE'],
              },
            ],
          },
        ],
        unpaired_qualifiers: [],
      }),
    }));

    globalThis.fetch = mockFetch as unknown as typeof fetch;

    render(<LeaderTeamsTab rootUrl="/wp-json/ems/v1" nonce="test-nonce" />);

    await waitFor(() => {
      expect(screen.getByText('Alice Alt')).toBeTruthy();
      expect(screen.getByText('Bob None')).toBeTruthy();
      expect(screen.getByText('Unavailable this date')).toBeTruthy();
      expect(screen.getByText('Unavailable all dates')).toBeTruthy();
    });
  });
});
