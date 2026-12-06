import React from 'react';
import { describe, it, expect, vi, beforeEach, afterEach } from 'vitest';
import { render, screen, waitFor } from '@testing-library/react';
import { LeaderTeamsTab } from './LeaderTeamsTab';

describe('LeaderTeamsTab', () => {
  const originalFetch = globalThis.fetch;

  beforeEach(() => {
    vi.restoreAllMocks();
  });

  afterEach(() => {
    globalThis.fetch = originalFetch;
  });

  it('renders scope banner, in-scope explorer details, and redacted other-unit teammates', async () => {
    const mockFetch = vi.fn(async () => ({
      ok: true,
      status: 200,
      json: async () => ({
        visibility: 'review',
        scope_labels: ['PE-Wildfire'],
        is_all_units: false,
        events_legend: [
          { event_code: 'H-SP2', stage: 'practice', date_label: '4–6 Jun' },
        ],
        paired_rows: [
          {
            practice: {
              team_post_id: 101,
              name: 'H-SP2-2',
              expedition_code: 'H-SP2',
              date_label: '4–6 Jun',
              stage: 'practice',
              dofe_level: 'silver',
              member_count: 2,
              size_ok: false,
              fa_count: 1,
              fa_ok: false,
            },
            qualifier: null,
            split_count: 0,
            unified_members: [
              {
                explorer_name: 'Kara Lear',
                unit_name: 'PE-Wildfire',
                membership: 'practice_only',
                is_own_scope: true,
                has_valid_first_aid: true,
                practice_alt_codes: ['H-SP1', 'H-SP3'],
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
      expect(screen.getByText(/Draft for Review/)).toBeTruthy();
      expect(screen.getByText('Kara Lear')).toBeTruthy();
      expect(screen.getByText('Dylan Ballantyne')).toBeTruthy();
      expect(screen.getByText('Other unit teammate')).toBeTruthy();
      expect(screen.getByText(/H-SP1, H-SP3/)).toBeTruthy();
    });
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
              fa_count: 0,
              fa_ok: false,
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
});
