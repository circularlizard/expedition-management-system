import React from 'react';
import { render, screen, fireEvent, waitFor } from '@testing-library/react';
import { describe, it, expect, vi, beforeEach } from 'vitest';
import EmailTemplatesApp from '../../resources/js/admin/email-templates/EmailTemplatesApp';
import { TeamEmailDispatchModal } from '../../resources/js/shared/TeamEmailDispatchModal';

const mockTemplates = [
    {
        slug: 'general_cohort_update',
        label: 'General Cohort Update',
        category: 'Broadcasts',
        description: 'Season-wide update for Explorers and Parents.',
        subject: 'Silver & Gold Expedition Planning Update',
        reply_to: 'expeditions@sesscouts.org.uk',
        body: '<p>Hi {{explorer_name}}, planning update.</p>',
        default_subject: 'Silver & Gold Expedition Planning Update',
        default_body: '<p>Hi {{explorer_name}}, planning update.</p>',
        is_customized: false,
        tokens: [
            { token: '{{explorer_name}}', label: 'Explorer Name', description: 'First and last name' },
            { token: '{{dofe_level}}', label: 'DofE Level', description: 'Silver or Gold' },
        ],
        addressing_policy: {
            primary_to: 'explorer',
            cc_rules: {
                linked_parents: true,
                second_parent: true,
                unit_leader: false,
                assigned_lic: false,
                custom_emails: [],
            },
            bcc_rules: {
                unit_leader: false,
                assigned_lic: true,
                shared_mailbox: false,
                custom_emails: [],
            },
            leader_copy_mode: 'single_digest',
            allow_dispatch_override: true,
            reply_to: 'expeditions@sesscouts.org.uk',
        },
    },
    {
        slug: 'training_reminder',
        label: 'Training Reminder',
        category: 'Automated Chasers',
        description: 'Locked addressing policy chaser.',
        subject: 'Training Reminder for {{explorer_name}}',
        reply_to: 'expeditions@sesscouts.org.uk',
        body: '<p>Complete your training.</p>',
        default_subject: 'Training Reminder for {{explorer_name}}',
        default_body: '<p>Complete your training.</p>',
        is_customized: false,
        tokens: [{ token: '{{explorer_name}}', label: 'Explorer Name', description: 'Name' }],
        addressing_policy: {
            primary_to: 'explorer',
            cc_rules: {
                linked_parents: true,
                second_parent: true,
                unit_leader: true,
                assigned_lic: false,
                custom_emails: [],
            },
            bcc_rules: {
                unit_leader: false,
                assigned_lic: false,
                shared_mailbox: true,
                custom_emails: [],
            },
            leader_copy_mode: 'single_digest',
            allow_dispatch_override: false,
            reply_to: 'expeditions@sesscouts.org.uk',
        },
    },
];

const mockBroadcastPreview = {
    audience_summary: {
        matched_count: 2,
        parent_cc_count: 1,
        no_email_count: 0,
        deduplicated_merged_count: 1,
        blocker_count: 0,
    },
    warnings: [],
    blockers: [],
    recipients: [
        {
            expedition_signup_id: 101,
            scout_id: 2001,
            explorer_name: 'Adam Taylor',
            explorer_email: 'adam@example.com',
            parent_email: 'parent.adam@example.com',
            recipient_to: 'adam@example.com',
            recipient_cc: ['parent.adam@example.com'],
            has_valid_email: true,
            notification_status: 'draft',
            unit_name: '1st Edinburgh',
        },
        {
            expedition_signup_id: 102,
            scout_id: 2002,
            explorer_name: 'Beth Ross',
            explorer_email: 'beth@example.com',
            recipient_to: 'beth@example.com',
            recipient_cc: [],
            has_valid_email: true,
            notification_status: 'draft',
            is_networker: true,
        },
    ],
    sample_preview: {
        explorer_name: 'Adam Taylor',
        to: 'adam@example.com',
        cc: ['parent.adam@example.com'],
        subject: 'Silver & Gold Expedition Planning Update',
        html: '<p>Hi Adam Taylor, planning update.</p>',
    },
};

describe('AdminEmailBroadcast & Addressing Policy UI', () => {
    beforeEach(() => {
        vi.restoreAllMocks();
        (window as any).emsEmailTemplates = {
            root_url: '/wp-json/ems/v1',
            nonce: 'test-nonce',
            current_user_email: 'admin@example.com',
        };
    });

    it('edits and saves template addressing_policy in Templates tab', async () => {
        let savedPayload: any = null;
        global.fetch = vi.fn().mockImplementation((url: string, init?: RequestInit) => {
            if (url.endsWith('/email-templates') && (!init?.method || init.method === 'GET')) {
                return Promise.resolve({ ok: true, json: async () => mockTemplates });
            }
            if (url.endsWith('/email-templates/general_cohort_update') && init?.method === 'PUT') {
                savedPayload = JSON.parse(String(init.body));
                return Promise.resolve({
                    ok: true,
                    json: async () => ({ ...mockTemplates[0], ...savedPayload }),
                });
            }
            return Promise.resolve({ ok: true, json: async () => [] });
        }) as any;

        render(<EmailTemplatesApp />);

        await waitFor(() => {
            expect(screen.getByText('Recipients & CC/BCC Defaults')).toBeInTheDocument();
        });

        fireEvent.change(screen.getByLabelText('Primary Recipient (To:)'), {
            target: { value: 'parent' },
        });
        fireEvent.click(screen.getByRole('radio', { name: /BCC on every individual email/i }));
        fireEvent.click(screen.getByRole('button', { name: /Save Template/i }));

        await waitFor(() => {
            expect(savedPayload).not.toBeNull();
            expect(savedPayload.addressing_policy.primary_to).toBe('parent');
            expect(savedPayload.addressing_policy.leader_copy_mode).toBe('per_email_bcc');
        });
    });

    it('switches audience scope, inherits CC/BCC overrides, and locks when allow_dispatch_override is false', async () => {
        global.fetch = vi.fn().mockImplementation((url: string) => {
            if (url.endsWith('/email-templates')) {
                return Promise.resolve({ ok: true, json: async () => mockTemplates });
            }
            if (url.includes('/expeditions?per_page=100')) {
                return Promise.resolve({
                    ok: true,
                    json: async () => [{ id: 10, event_code: 'H-SP1', title: 'Silver Practice 1' }],
                });
            }
            if (url.endsWith('/notifications/broadcast/preview')) {
                return Promise.resolve({ ok: true, json: async () => mockBroadcastPreview });
            }
            return Promise.resolve({ ok: true, json: async () => [] });
        }) as any;

        render(<EmailTemplatesApp />);

        await waitFor(() => {
            expect(screen.getByRole('button', { name: 'Send Broadcast' })).toBeInTheDocument();
        });

        fireEvent.click(screen.getByRole('button', { name: 'Send Broadcast' }));

        await waitFor(() => {
            expect(screen.getByText(/To: Individual email per Explorer \(locked\)/i)).toBeInTheDocument();
        });

        // Switch audience scope to Specific Expedition Event / Team(s)
        fireEvent.click(screen.getByRole('radio', { name: /Specific Expedition Event \/ Team\(s\)/i }));
        await waitFor(() => {
            expect(screen.getByLabelText('Expedition Event')).toBeInTheDocument();
        });

        // Select locked template -> CC/BCC checkboxes should become disabled
        fireEvent.change(screen.getByLabelText('Load Template'), {
            target: { value: 'training_reminder' },
        });

        await waitFor(() => {
            expect(
                screen.getByText(/CC\/BCC options are locked by this template's addressing policy\./i)
            ).toBeInTheDocument();
        });
        expect(screen.getByRole('checkbox', { name: /Linked Parent\(s\)/i })).toBeDisabled();
    });

    it('renders missing_parent_email blocker, place_offer badges, and batch progress polling in TeamEmailDispatchModal', async () => {
        global.fetch = vi.fn().mockResolvedValue({
            ok: true,
            json: async () => ({
                batch_id: 'batch-123',
                total: 2,
                queued: 0,
                sent: 2,
                failed: 0,
                skipped_no_email: 0,
                status: 'completed',
            }),
        }) as any;

        const onToggleRecipient = vi.fn();
        render(
            <TeamEmailDispatchModal
                isOpen={true}
                onClose={vi.fn()}
                mode="place_offer"
                recipients={[
                    {
                        expedition_signup_id: 11,
                        scout_id: 101,
                        explorer_name: 'Minor Missing Parent',
                        explorer_email: 'minor@example.com',
                        has_valid_email: true,
                        missing_parent_email: true,
                        notification_status: 'draft',
                    },
                    {
                        expedition_signup_id: 12,
                        scout_id: 102,
                        explorer_name: 'Shared Family',
                        explorer_email: 'family@example.com',
                        parent_email: 'family@example.com',
                        has_valid_email: true,
                        shared_parent_email: true,
                        notification_status: 'draft',
                    },
                    {
                        expedition_signup_id: 13,
                        scout_id: 103,
                        explorer_name: 'Adult Networker',
                        explorer_email: 'net@example.com',
                        has_valid_email: true,
                        is_networker: true,
                        notification_status: 'notified',
                    },
                ]}
                selectedIds={[12, 13]}
                onToggleRecipient={onToggleRecipient}
                onToggleSelectAll={vi.fn()}
                onDispatch={vi.fn()}
                dispatchResult={{ batch_id: 'batch-123', queued_count: 2, status: 'queued' }}
                rootUrl="/wp-json/ems/v1"
                nonce="test-nonce"
            />
        );

        // Missing parent email blocker warning & disabled checkbox
        expect(
            screen.getByText(/1 under-18 recipient\(s\) are missing a parent\/carer email address/i)
        ).toBeInTheDocument();
        expect(screen.getByRole('checkbox', { name: 'Select Minor Missing Parent' })).toBeDisabled();

        // Role badges
        expect(screen.getByText('Shared Email — Parent Offer Only')).toBeInTheDocument();
        expect(screen.getByText('Networker')).toBeInTheDocument();

        // Batch progress polling output
        await waitFor(() => {
            expect(screen.getByRole('progressbar')).toBeInTheDocument();
            expect(screen.getByText(/2 \/ 2/)).toBeInTheDocument();
        });
    });

    it('groups 12-Month Dispatch Archive by batch_id and expands recipient rows', async () => {
        global.fetch = vi.fn().mockImplementation((url: string) => {
            if (url.endsWith('/email-templates')) {
                return Promise.resolve({ ok: true, json: async () => mockTemplates });
            }
            if (url.includes('/notifications/logs')) {
                return Promise.resolve({
                    ok: true,
                    json: async () => [
                        {
                            id: 1,
                            batch_id: 'batch-abc',
                            template_slug: 'general_cohort_update',
                            template_label: 'General Cohort Update',
                            dispatch_mode: 'batched',
                            recipient_to: 'adam@example.com',
                            recipient_cc: 'parent.adam@example.com',
                            explorer_name: 'Adam Taylor',
                            subject: 'Planning Update',
                            status: 'sent',
                            sent_at: '2026-11-28 10:00:00',
                        },
                    ],
                });
            }
            return Promise.resolve({ ok: true, json: async () => [] });
        }) as any;

        render(<EmailTemplatesApp />);

        await waitFor(() => {
            expect(screen.getByRole('button', { name: '12-Month Dispatch Archive' })).toBeInTheDocument();
        });

        fireEvent.click(screen.getByRole('button', { name: '12-Month Dispatch Archive' }));

        await waitFor(() => {
            expect(screen.getByText('batch-abc')).toBeInTheDocument();
        });

        fireEvent.click(screen.getByRole('button', { name: /Expand batch batch-abc/i }));
        expect(screen.getAllByText(/Adam Taylor/).length).toBeGreaterThan(0);
        expect(screen.getByText('parent.adam@example.com')).toBeInTheDocument();
    });
});
