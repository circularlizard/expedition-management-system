import React from 'react';
import { describe, it, expect, vi, beforeEach } from 'vitest';
import { render, screen, fireEvent, waitFor } from '@testing-library/react';
import { Explorer360Drawer } from './Explorer360Drawer';

const mock360Payload = {
  explorer: {
    scout_id: 30001,
    is_synced_osm: true,
    first_name: 'Alice',
    last_name: 'Smith',
    unit_name: 'Kelso ESU',
    patrol: 'Kelso ESU',
    dofe_number: '123456',
    first_aid_level: 'first_response',
  },
  contacts: {
    osm_canonical: { email1: 'alice@example.com', p1_email1: 'parent@example.com' },
    resolved: { explorer_email: 'alice@example.com', parent_email: 'parent@example.com' },
    discrepancies: [],
  },
  signups: [
    {
      id: 11,
      type: 'expedition',
      scout_id: 30001,
      unit_id: 1,
      unit_name: 'Kelso ESU',
      dofe_level: 'silver',
      dofe_number: '123456',
      signup_status: 'submitted',
      kanban_stage: 'team_allocated',
      participant_place_allocated: true,
      anomalies: [],
      expedition_preferences: {
        exped_type: 'Hillwalking',
        exped_practice_dates: ['H-SP1', 'H-SP2'],
        exped_qualifier_dates: ['H-SQ1', 'H-SQ3'],
        exped_team_names: 'Ben Jones, Clara Lee',
      },
      teammate_preferences: [
        {
          target_signup_id: 22,
          target_name: 'Ben Jones',
          preference_type: 'prefer',
          match_status: 'confirmed',
          unit_hint: null,
        },
        {
          target_signup_id: 33,
          target_name: 'Sam Roe',
          preference_type: 'avoid',
          match_status: 'confirmed',
          unit_hint: null,
        },
      ],
    },
  ],
  teams: [
    {
      id: 1,
      team_post_id: 10,
      team_name: 'H-SP1-1',
      dofe_level: 'silver',
      transport_mode: 'foot',
      notification_status: 'draft',
      offer_status: 'pending',
    },
  ],
  training: { status: 'completed', completed_modules: 4, total_modules: 4 },
  history: [],
};

describe('Explorer360Drawer Availability & Preferred Teammates', () => {
  beforeEach(() => {
    vi.stubGlobal(
      'fetch',
      vi.fn().mockResolvedValue({
        ok: true,
        json: async () => mock360Payload,
      })
    );
  });

  it('displays Practice & Qualifier availability and Preferred Teammates in Teams & Training and Sign-ups tabs', async () => {
    render(
      <Explorer360Drawer
        isOpen={true}
        scoutId={30001}
        rootUrl="/wp-json/ems/v1"
        nonce="test-nonce"
        initialTab="teams"
        onClose={vi.fn()}
      />
    );

    // Teams & Training tab (opened directly from Team Builder)
    await waitFor(() => {
      expect(screen.getByText('H-SP1')).toBeInTheDocument();
    });
    expect(screen.getByText('H-SP2')).toBeInTheDocument();
    expect(screen.getByText('H-SQ1')).toBeInTheDocument();
    expect(screen.getByText('H-SQ3')).toBeInTheDocument();
    expect(screen.getByText('Ben Jones')).toBeInTheDocument();
    expect(screen.getByText(/Avoid: Sam Roe/i)).toBeInTheDocument();
    expect(screen.getByText(/Form text: Ben Jones, Clara Lee/)).toBeInTheDocument();

    // Switch to Sign-ups tab -> expedition sign-up box should also show availability and preferred teammates
    fireEvent.click(screen.getByRole('button', { name: /Sign-ups/i }));
    expect(screen.getByText('Practice Availability')).toBeInTheDocument();
    expect(screen.getByText('Qualifier Availability')).toBeInTheDocument();
    expect(screen.getByText('Preferred Teammates')).toBeInTheDocument();
    expect(screen.getByText('H-SP1')).toBeInTheDocument();
    expect(screen.getByText('H-SQ3')).toBeInTheDocument();
    expect(screen.getByText(/Ben Jones, Clara Lee/)).toBeInTheDocument();
  });

  it('warns in Teams & Training tab when duplicate active expedition sign-ups exist and links to Sign-ups tab', async () => {
    const dupPayload = {
      ...mock360Payload,
      signups: [
        mock360Payload.signups[0],
        {
          ...mock360Payload.signups[0],
          id: 9,
          expedition_preferences: {
            exped_type: 'Hillwalking',
            exped_practice_dates: ['H-SP1'],
            exped_qualifier_dates: ['H-SQ1'],
            exped_team_names: '',
          },
        },
      ],
    };
    vi.stubGlobal(
      'fetch',
      vi.fn().mockResolvedValue({
        ok: true,
        json: async () => dupPayload,
      })
    );

    render(
      <Explorer360Drawer
        isOpen={true}
        scoutId={30001}
        rootUrl="/wp-json/ems/v1"
        nonce="test-nonce"
        initialTab="teams"
        onClose={vi.fn()}
      />
    );

    expect(await screen.findByText(/2 active expedition sign-ups/i)).toBeInTheDocument();
    expect(screen.getByText(/Showing most recent \(#11\)/i)).toBeInTheDocument();
    fireEvent.click(screen.getByRole('button', { name: /Review & Archive Duplicate/i }));
    expect(screen.getByTestId('inspector-entry-expedition_11')).toBeInTheDocument();
    expect(screen.getByTestId('inspector-entry-expedition_9')).toBeInTheDocument();
  });
});
