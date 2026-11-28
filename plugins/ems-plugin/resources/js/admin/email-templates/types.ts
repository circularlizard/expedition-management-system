import type { AddressingPolicy } from '@seee/contracts';
import type { ShortcodeOption } from '../expedition-board/RichTextEditor';

export interface EmailTemplateToken extends ShortcodeOption {
    example?: string;
}

export interface EmailTemplateRecord {
    slug: string;
    label: string;
    category: string;
    description: string;
    subject: string;
    reply_to: string;
    body: string;
    default_subject: string;
    default_body: string;
    is_customized: boolean;
    tokens: EmailTemplateToken[];
    addressing_policy?: AddressingPolicy;
    default_addressing_policy?: AddressingPolicy;
}

export interface EmailTemplatesConfig {
    root_url: string;
    nonce: string;
    current_user_email?: string;
}

export interface NotificationLogEntry {
    id: number;
    batch_id?: string | null;
    template_slug: string;
    template_label?: string;
    dispatch_mode: 'immediate' | 'batched' | 'digest_copy' | string;
    recipient_to: string;
    recipient_cc?: string | null;
    recipient_bcc?: string | null;
    explorer_name?: string | null;
    scout_id?: number | null;
    unit_name?: string | null;
    team_code?: string | null;
    subject?: string | null;
    status: 'queued' | 'sent' | 'failed' | 'skipped_no_email' | string;
    error_message?: string | null;
    created_at?: string;
    sent_at?: string | null;
}

export function createDefaultAddressingPolicy(replyTo = ''): AddressingPolicy {
    return {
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
            assigned_lic: false,
            shared_mailbox: false,
            custom_emails: [],
        },
        leader_copy_mode: 'single_digest',
        allow_dispatch_override: true,
        reply_to: replyTo,
    };
}

export function normalizeAddressingPolicy(
    raw?: Partial<AddressingPolicy> | null,
    replyTo = ''
): AddressingPolicy {
    const base = createDefaultAddressingPolicy(replyTo);
    if (!raw) return base;
    return {
        primary_to: raw.primary_to || base.primary_to,
        cc_rules: {
            linked_parents: raw.cc_rules?.linked_parents ?? base.cc_rules.linked_parents,
            second_parent: raw.cc_rules?.second_parent ?? base.cc_rules.second_parent,
            unit_leader: raw.cc_rules?.unit_leader ?? base.cc_rules.unit_leader,
            assigned_lic: raw.cc_rules?.assigned_lic ?? base.cc_rules.assigned_lic,
            custom_emails: Array.isArray(raw.cc_rules?.custom_emails) ? raw.cc_rules.custom_emails : [],
        },
        bcc_rules: {
            unit_leader: raw.bcc_rules?.unit_leader ?? base.bcc_rules.unit_leader,
            assigned_lic: raw.bcc_rules?.assigned_lic ?? base.bcc_rules.assigned_lic,
            shared_mailbox: raw.bcc_rules?.shared_mailbox ?? base.bcc_rules.shared_mailbox,
            custom_emails: Array.isArray(raw.bcc_rules?.custom_emails) ? raw.bcc_rules.custom_emails : [],
        },
        leader_copy_mode: raw.leader_copy_mode || base.leader_copy_mode,
        allow_dispatch_override: raw.allow_dispatch_override ?? base.allow_dispatch_override,
        reply_to: raw.reply_to ?? replyTo,
    };
}
