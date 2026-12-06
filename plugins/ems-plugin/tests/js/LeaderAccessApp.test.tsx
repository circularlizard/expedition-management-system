import React from 'react';
import { describe, it, expect, vi, beforeEach } from 'vitest';
import { render, screen, fireEvent, waitFor, within } from '@testing-library/react';
import {
  LeaderAccessApp,
  LeaderRecord,
  formatUnitLabel,
  normalizeAndSortLeaders,
} from '../../resources/js/admin/leader-invite/LeaderAccessApp';

const sampleLeaders: LeaderRecord[] = [
  {
    email: 'zeta@scouts.org',
    isAllUnits: false,
    units: [
      { id: 1, unitId: '101', name: 'BO-Lauderdale', shortCode: 'BO-LAUD', district: 'Borders' },
    ],
    districts: ['Borders'],
    accessStatus: {
      invited: true,
      invitedAt: '2026-05-01 09:00:00',
      loggedIn: true,
      lastLoginAt: '2026-06-13 12:00:00',
      userId: 12,
    },
    user: {
      id: 12,
      displayName: 'Zeta Leader',
      userLogin: 'zleader',
      hasLeaderRole: true,
      editUrl: '/wp-admin/user-edit.php?user_id=12',
    },
  },
  {
    email: 'alpha@scouts.org',
    isAllUnits: false,
    units: [
      { id: 2, unitId: '102', name: 'BR-Albatross', shortCode: 'BR-ALB', district: 'Braid' },
    ],
    districts: ['Braid'],
    accessStatus: {
      invited: true,
      invitedAt: '2026-06-01 09:00:00',
      loggedIn: false,
      lastLoginAt: null,
      userId: 14,
    },
    user: {
      id: 14,
      displayName: 'Alpha Pending',
      userLogin: 'apending',
      hasLeaderRole: false,
      editUrl: '/wp-admin/user-edit.php?user_id=14',
    },
  },
  {
    email: 'coord@scouts.org',
    isAllUnits: true,
    units: [],
    districts: [],
    accessStatus: {
      invited: false,
      invitedAt: null,
      loggedIn: false,
      lastLoginAt: null,
      userId: null,
    },
    user: null,
  },
  // Duplicate email with unit assignment to verify deduplication merges All-Units + unit
  {
    email: 'COORD@scouts.org',
    isAllUnits: false,
    units: [
      { id: 3, unitId: '103', name: 'PE-Orion', shortCode: 'PE-ORI', district: 'Pentland' },
    ],
    districts: ['Pentland'],
    accessStatus: {
      invited: false,
      invitedAt: null,
      loggedIn: false,
      lastLoginAt: null,
      userId: null,
    },
    user: null,
  },
];

describe('LeaderAccessApp', () => {
  beforeEach(() => {
    vi.restoreAllMocks();
  });

  it('deduplicates by email and sorts All-Units leaders to the top', () => {
    const result = normalizeAndSortLeaders(sampleLeaders);
    expect(result).toHaveLength(3);
    expect(result[0].email).toBe('coord@scouts.org');
    expect(result[0].isAllUnits).toBe(true);
    expect(result[0].units).toHaveLength(1);
    expect(result[1].email).toBe('alpha@scouts.org');
    expect(result[2].email).toBe('zeta@scouts.org');
  });

  it('folds district into unit label cleanly', () => {
    expect(
      formatUnitLabel({ id: 1, unitId: '101', name: 'BO-Lauderdale', shortCode: 'BO-LAUD', district: 'Borders' }),
    ).toBe('BO-Lauderdale · Borders');
    expect(
      formatUnitLabel({ id: 2, unitId: '102', name: 'Standalone Unit', shortCode: '', district: '' }),
    ).toBe('Standalone Unit');
  });

  it('renders unified table with All Units badge, folded districts, and consolidated statuses', () => {
    render(
      <LeaderAccessApp
        leaders={sampleLeaders}
        restUrl="/wp-json/ems/v1"
        nonce="test-nonce"
        formAction="/wp-admin/admin.php?page=ems-units-sync&tab=leaders"
        formNonce="form-nonce"
      />,
    );

    const rows = screen.getAllByRole('row');
    // 1 header row + 3 deduplicated leader rows
    expect(rows).toHaveLength(4);

    // First body row is All-Units coordinator with both All Units badge and directly assigned unit
    const firstRow = rows[1];
    expect(within(firstRow).getByText('coord@scouts.org')).toBeInTheDocument();
    expect(within(firstRow).getByText('All Units')).toBeInTheDocument();
    expect(within(firstRow).getByText('PE-Orion · Pentland')).toBeInTheDocument();
    expect(within(firstRow).getByText('Not Invited')).toBeInTheDocument();
    expect(within(firstRow).getByRole('button', { name: 'Revoke All-Units' })).toBeInTheDocument();

    // Second row is invited but never logged in, missing leader role
    const secondRow = rows[2];
    expect(within(secondRow).getByText('alpha@scouts.org')).toBeInTheDocument();
    expect(within(secondRow).getByText('BR-Albatross · Braid')).toBeInTheDocument();
    expect(within(secondRow).getByText('Invited · Never logged in')).toBeInTheDocument();
    expect(within(secondRow).getByText('Missing EMS Leader Role')).toBeInTheDocument();
    expect(within(secondRow).getByRole('button', { name: 'Grant All-Units' })).toBeInTheDocument();

    // Third row is active with last login date
    const thirdRow = rows[3];
    expect(within(thirdRow).getByText('zeta@scouts.org')).toBeInTheDocument();
    expect(within(thirdRow).getByText('BO-Lauderdale · Borders')).toBeInTheDocument();
    expect(within(thirdRow).getByText('Active')).toBeInTheDocument();
    expect(within(thirdRow).getByText(/Jun 2026|2026-06-13/)).toBeInTheDocument();
  });

  it('filters by quick filter pills and search input', () => {
    render(
      <LeaderAccessApp
        leaders={sampleLeaders}
        restUrl="/wp-json/ems/v1"
        nonce="test-nonce"
        formAction="/wp-admin/admin.php?page=ems-units-sync&tab=leaders"
        formNonce="form-nonce"
      />,
    );

    // Filter: All-Units
    fireEvent.click(screen.getByRole('tab', { name: /All-Units/i }));
    expect(screen.getAllByRole('row')).toHaveLength(2);
    expect(screen.getByText('coord@scouts.org')).toBeInTheDocument();

    // Filter: Never Logged In
    fireEvent.click(screen.getByRole('tab', { name: /Never Logged In/i }));
    expect(screen.getAllByRole('row')).toHaveLength(2);
    expect(screen.getByText('alpha@scouts.org')).toBeInTheDocument();

    // Filter: Not Invited
    fireEvent.click(screen.getByRole('tab', { name: /Not Invited/i }));
    expect(screen.getAllByRole('row')).toHaveLength(2);
    expect(screen.getByText('coord@scouts.org')).toBeInTheDocument();

    // Reset to All and search by unit/district
    fireEvent.click(screen.getByRole('tab', { name: /^All\s*\(/i }));
    const searchInput = screen.getByLabelText('Search leaders');
    fireEvent.change(searchInput, { target: { value: 'Lauderdale' } });
    expect(screen.getAllByRole('row')).toHaveLength(2);
    expect(screen.getByText('zeta@scouts.org')).toBeInTheDocument();
  });

  it('validates and submits Grant All-Units form and row scope toggles', () => {
    const onScopeSubmit = vi.fn();
    render(
      <LeaderAccessApp
        leaders={sampleLeaders}
        restUrl="/wp-json/ems/v1"
        nonce="test-nonce"
        formAction="/wp-admin/admin.php?page=ems-units-sync&tab=leaders"
        formNonce="form-nonce"
        onScopeSubmit={onScopeSubmit}
      />,
    );

    const grantInput = screen.getByLabelText('Grant All-Units Access email');
    const addBtn = screen.getByRole('button', { name: 'Add' });

    // Invalid email shows validation error
    fireEvent.change(grantInput, { target: { value: 'not-an-email' } });
    fireEvent.click(addBtn);
    expect(screen.getByRole('alert')).toHaveTextContent('Please enter a valid email address.');
    expect(onScopeSubmit).not.toHaveBeenCalled();

    // Valid email triggers grant callback
    fireEvent.change(grantInput, { target: { value: 'Regional@Scouts.org' } });
    fireEvent.click(addBtn);
    expect(onScopeSubmit).toHaveBeenCalledWith('grant', 'regional@scouts.org');

    // Row Revoke All-Units button
    fireEvent.click(screen.getByRole('button', { name: 'Revoke All-Units' }));
    expect(onScopeSubmit).toHaveBeenCalledWith('revoke', 'coord@scouts.org');
  });

  it('disables Invite All Uninvited Leaders button when count is 0 and opens preview modal when enabled', async () => {
    const fetchMock = vi.fn().mockResolvedValue({
      ok: true,
      json: async () => ({
        recipients: [
          {
            expedition_signup_id: 1,
            explorer_name: 'coord@scouts.org',
            explorer_email: 'coord@scouts.org',
            recipient_to: 'coord@scouts.org',
            recipient_cc: [],
            has_valid_email: true,
            notification_status: 'draft',
            unit_name: 'All Units',
          },
        ],
        sample_email: {
          to: 'coord@scouts.org',
          cc: [],
          subject: 'Invite',
          message: 'Hello',
        },
      }),
    });
    vi.stubGlobal('fetch', fetchMock);

    // 1 uninvited leader in sampleLeaders
    const { rerender } = render(
      <LeaderAccessApp
        leaders={sampleLeaders}
        restUrl="/wp-json/ems/v1"
        nonce="test-nonce"
        formAction="/wp-admin/admin.php?page=ems-units-sync&tab=leaders"
        formNonce="form-nonce"
      />,
    );

    const bulkBtn = screen.getByRole('button', { name: 'Invite All Uninvited Leaders (1)' });
    expect(bulkBtn).not.toBeDisabled();
    fireEvent.click(bulkBtn);

    await waitFor(() => {
      expect(fetchMock).toHaveBeenCalledWith(
        '/wp-json/ems/v1/notifications/leader-invite/preview',
        expect.objectContaining({ method: 'POST' }),
      );
    });

    // When all leaders are already invited/active, button is disabled with (0)
    const allInvited = sampleLeaders.filter((l) => l.accessStatus.invited);
    rerender(
      <LeaderAccessApp
        leaders={allInvited}
        restUrl="/wp-json/ems/v1"
        nonce="test-nonce"
        formAction="/wp-admin/admin.php?page=ems-units-sync&tab=leaders"
        formNonce="form-nonce"
      />,
    );

    const disabledBulkBtn = screen.getByRole('button', { name: 'Invite All Uninvited Leaders (0)' });
    expect(disabledBulkBtn).toBeDisabled();
  });
});
