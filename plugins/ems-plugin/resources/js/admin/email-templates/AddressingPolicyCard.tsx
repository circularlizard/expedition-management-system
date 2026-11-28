import React from 'react';
import type { AddressingPolicy, AddressingPolicyLeaderCopyMode, AddressingPolicyPrimaryTo } from '@seee/contracts';

interface AddressingPolicyCardProps {
    policy: AddressingPolicy;
    onChange: (next: AddressingPolicy) => void;
}

const PRIMARY_TO_OPTIONS: Array<{ value: AddressingPolicyPrimaryTo; label: string }> = [
    { value: 'explorer', label: 'Explorer — Individual email per participant' },
    { value: 'parent', label: 'Parent / Carer' },
    { value: 'unit_leader', label: 'Unit Leader' },
    { value: 'lic', label: 'Leader in Charge' },
    { value: 'admin', label: 'Shared Mailbox' },
];

function parseEmailList(raw: string): string[] {
    return raw
        .split(/[\s,;]+/)
        .map((s) => s.trim())
        .filter(Boolean);
}

export const AddressingPolicyCard: React.FC<AddressingPolicyCardProps> = ({ policy, onChange }) => {
    const updateCc = (patch: Partial<AddressingPolicy['cc_rules']>) => {
        onChange({
            ...policy,
            cc_rules: { ...policy.cc_rules, ...patch },
        });
    };

    const updateBcc = (patch: Partial<AddressingPolicy['bcc_rules']>) => {
        onChange({
            ...policy,
            bcc_rules: { ...policy.bcc_rules, ...patch },
        });
    };

    return (
        <div className="ems-addressing-card ems-mb-16" aria-label="Recipients and CC/BCC Defaults">
            <h3 className="ems-mt-0 ems-mb-8">Recipients &amp; CC/BCC Defaults</h3>

            <div className="ems-mb-12">
                <label htmlFor="ems-tpl-primary-to" className="ems-font-semibold ems-display-block ems-mb-4">
                    Primary Recipient (To:)
                </label>
                <select
                    id="ems-tpl-primary-to"
                    className="ems-w-full"
                    value={policy.primary_to}
                    onChange={(e) =>
                        onChange({
                            ...policy,
                            primary_to: e.target.value as AddressingPolicyPrimaryTo,
                        })
                    }
                >
                    {PRIMARY_TO_OPTIONS.map((opt) => (
                        <option key={opt.value} value={opt.value}>
                            {opt.label}
                        </option>
                    ))}
                </select>
            </div>

            <div className="ems-addressing-grid ems-mb-12">
                <div>
                    <div className="ems-font-semibold ems-mb-6">Default CC: Recipients</div>
                    <label className="ems-addressing-check">
                        <input
                            type="checkbox"
                            checked={policy.cc_rules.linked_parents}
                            onChange={(e) => updateCc({ linked_parents: e.target.checked })}
                        />
                        <span>Linked Parent(s)</span>
                    </label>
                    <label className="ems-addressing-check">
                        <input
                            type="checkbox"
                            checked={policy.cc_rules.second_parent}
                            onChange={(e) => updateCc({ second_parent: e.target.checked })}
                        />
                        <span>Second Parent</span>
                    </label>
                    <label className="ems-addressing-check">
                        <input
                            type="checkbox"
                            checked={policy.cc_rules.unit_leader}
                            onChange={(e) => updateCc({ unit_leader: e.target.checked })}
                        />
                        <span>Unit Leader</span>
                    </label>
                    <label className="ems-addressing-check">
                        <input
                            type="checkbox"
                            checked={policy.cc_rules.assigned_lic}
                            onChange={(e) => updateCc({ assigned_lic: e.target.checked })}
                        />
                        <span>Assigned LiC</span>
                    </label>
                    <div className="ems-mt-6">
                        <label htmlFor="ems-tpl-cc-custom" className="ems-meta-text ems-small-text ems-display-block ems-mb-4">
                            Additional CC emails (comma-separated)
                        </label>
                        <input
                            id="ems-tpl-cc-custom"
                            type="text"
                            className="ems-w-full"
                            placeholder="e.g. coordinator@example.org"
                            value={policy.cc_rules.custom_emails.join(', ')}
                            onChange={(e) => updateCc({ custom_emails: parseEmailList(e.target.value) })}
                        />
                    </div>
                </div>

                <div>
                    <div className="ems-font-semibold ems-mb-6">Default BCC: / Leader Copy</div>
                    <label className="ems-addressing-check">
                        <input
                            type="checkbox"
                            checked={policy.bcc_rules.unit_leader}
                            onChange={(e) => updateBcc({ unit_leader: e.target.checked })}
                        />
                        <span>Unit Leader</span>
                    </label>
                    <label className="ems-addressing-check">
                        <input
                            type="checkbox"
                            checked={policy.bcc_rules.assigned_lic}
                            onChange={(e) => updateBcc({ assigned_lic: e.target.checked })}
                        />
                        <span>Assigned LiC</span>
                    </label>
                    <label className="ems-addressing-check">
                        <input
                            type="checkbox"
                            checked={policy.bcc_rules.shared_mailbox}
                            onChange={(e) => updateBcc({ shared_mailbox: e.target.checked })}
                        />
                        <span>Shared Mailbox (expeditions@sesscouts.org.uk)</span>
                    </label>
                    <div className="ems-mt-6">
                        <label htmlFor="ems-tpl-bcc-custom" className="ems-meta-text ems-small-text ems-display-block ems-mb-4">
                            Additional BCC emails (comma-separated)
                        </label>
                        <input
                            id="ems-tpl-bcc-custom"
                            type="text"
                            className="ems-w-full"
                            placeholder="e.g. archive@example.org"
                            value={policy.bcc_rules.custom_emails.join(', ')}
                            onChange={(e) => updateBcc({ custom_emails: parseEmailList(e.target.value) })}
                        />
                    </div>
                </div>
            </div>

            <div className="ems-mb-12">
                <div className="ems-font-semibold ems-mb-6">Leader / Mailbox Copy Mode</div>
                <label className="ems-addressing-check">
                    <input
                        type="radio"
                        name="ems_leader_copy_mode"
                        value="single_digest"
                        checked={policy.leader_copy_mode === 'single_digest'}
                        onChange={() =>
                            onChange({ ...policy, leader_copy_mode: 'single_digest' as AddressingPolicyLeaderCopyMode })
                        }
                    />
                    <span>Send 1 summary copy per batch (recommended — prevents inbox flooding)</span>
                </label>
                <label className="ems-addressing-check">
                    <input
                        type="radio"
                        name="ems_leader_copy_mode"
                        value="per_email_bcc"
                        checked={policy.leader_copy_mode === 'per_email_bcc'}
                        onChange={() =>
                            onChange({ ...policy, leader_copy_mode: 'per_email_bcc' as AddressingPolicyLeaderCopyMode })
                        }
                    />
                    <span>BCC on every individual email</span>
                </label>
            </div>

            <label className="ems-addressing-check ems-font-semibold">
                <input
                    type="checkbox"
                    checked={policy.allow_dispatch_override}
                    onChange={(e) => onChange({ ...policy, allow_dispatch_override: e.target.checked })}
                />
                <span>Allow coordinator to adjust CC/BCC options when sending</span>
            </label>
        </div>
    );
};
