import React from 'react';
import type { EmailTemplateRecord } from './types';

interface CronRulesTabProps {
    templates: EmailTemplateRecord[];
    onEditTemplate: (slug: string) => void;
}

const CRON_RULES = [
    {
        slug: 'training_reminder',
        ruleName: 'Training Compliance Deadline Reminder',
        schedule: 'Daily (Communicated Deadline Window)',
        description: 'Reminds Explorers and linked Parents when training modules remain incomplete.',
    },
    {
        slug: 'route_card_due',
        ruleName: 'Route Card Submission Chaser',
        schedule: 'Daily (Communicated Deadline Window)',
        description: 'Notifies Explorers and linked Parents ahead of the Route Card submission deadline.',
    },
];

export const CronRulesTab: React.FC<CronRulesTabProps> = ({ templates, onEditTemplate }) => {
    const templateMap = new Map(templates.map((t) => [t.slug, t]));

    return (
        <div className="ems-panel">
            <h2 className="ems-mt-0 ems-mb-4">Automated Cron &amp; Chaser Rules</h2>
            <p className="ems-meta-text ems-mt-0 ems-mb-16">
                Automated chasers use each template&apos;s configured <code>addressing_policy</code> and respect
                two-tier communicated deadlines.
            </p>

            <table className="widefat striped">
                <thead>
                    <tr>
                        <th>Rule</th>
                        <th>Schedule</th>
                        <th>Template</th>
                        <th>Addressing Policy</th>
                        <th>Actions</th>
                    </tr>
                </thead>
                <tbody>
                    {CRON_RULES.map((rule) => {
                        const tpl = templateMap.get(rule.slug);
                        const policy = tpl?.addressing_policy;
                        return (
                            <tr key={rule.slug}>
                                <td>
                                    <strong>{rule.ruleName}</strong>
                                    <div className="ems-meta-text ems-small-text">{rule.description}</div>
                                </td>
                                <td>{rule.schedule}</td>
                                <td>
                                    <code>{rule.slug}</code>
                                </td>
                                <td className="ems-small-text">
                                    {policy ? (
                                        <>
                                            <div>To: <strong>{policy.primary_to}</strong></div>
                                            <div>
                                                CC: {policy.cc_rules.linked_parents ? 'Linked Parents' : 'None'}
                                                {policy.bcc_rules.unit_leader ? ' · BCC: Unit Leader' : ''}
                                                {policy.bcc_rules.assigned_lic ? ' · BCC: Assigned LiC' : ''}
                                            </div>
                                        </>
                                    ) : (
                                        <span className="ems-meta-text">Default policy</span>
                                    )}
                                </td>
                                <td>
                                    <button
                                        type="button"
                                        className="button button-small"
                                        disabled={!tpl}
                                        onClick={() => onEditTemplate(rule.slug)}
                                    >
                                        Edit Template
                                    </button>
                                </td>
                            </tr>
                        );
                    })}
                </tbody>
            </table>
        </div>
    );
};
