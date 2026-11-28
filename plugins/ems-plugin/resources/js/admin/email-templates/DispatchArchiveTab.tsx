import React, { useEffect, useMemo, useState } from 'react';
import { FontAwesomeIcon } from '@fortawesome/react-fontawesome';
import { faChevronDown, faChevronRight, faRotate } from '@fortawesome/free-solid-svg-icons';
import type { NotificationLogEntry } from './types';

interface DispatchArchiveTabProps {
    rootUrl: string;
    nonce: string;
}

interface BatchGroup {
    key: string;
    batch_id: string | null;
    template_slug: string;
    subject: string;
    created_at: string;
    items: NotificationLogEntry[];
    sentCount: number;
    queuedCount: number;
    failedCount: number;
    skippedCount: number;
}

export const DispatchArchiveTab: React.FC<DispatchArchiveTabProps> = ({ rootUrl, nonce }) => {
    const [logs, setLogs] = useState<NotificationLogEntry[]>([]);
    const [loading, setLoading] = useState<boolean>(true);
    const [error, setError] = useState<string | null>(null);
    const [searchQuery, setSearchQuery] = useState<string>('');
    const [expandedBatches, setExpandedBatches] = useState<Record<string, boolean>>({});

    const loadLogs = async () => {
        setLoading(true);
        setError(null);
        try {
            const res = await fetch(`${rootUrl}/notifications/logs?grouped=false&limit=200`, {
                headers: { 'X-WP-Nonce': nonce },
            });
            const data = await res.json();
            if (!res.ok) {
                throw new Error(data?.message || 'Failed to load dispatch archive.');
            }
            const items: NotificationLogEntry[] = Array.isArray(data)
                ? data
                : Array.isArray(data?.items)
                ? data.items
                : [];
            setLogs(items);
        } catch (err: any) {
            setError(err?.message || 'Failed to load dispatch archive.');
        } finally {
            setLoading(false);
        }
    };

    useEffect(() => {
        loadLogs();
    }, []);

    const filteredLogs = useMemo(() => {
        const q = searchQuery.trim().toLowerCase();
        if (!q) return logs;
        return logs.filter((row) =>
            [
                row.batch_id,
                row.template_slug,
                row.template_label,
                row.recipient_to,
                row.recipient_cc,
                row.recipient_bcc,
                row.explorer_name,
                row.unit_name,
                row.team_code,
                row.subject,
                row.status,
            ]
                .filter(Boolean)
                .join(' ')
                .toLowerCase()
                .includes(q)
        );
    }, [logs, searchQuery]);

    const groupedBatches = useMemo<BatchGroup[]>(() => {
        const map = new Map<string, BatchGroup>();
        for (const item of filteredLogs) {
            const key = item.batch_id ? `batch:${item.batch_id}` : `single:${item.id}`;
            let group = map.get(key);
            if (!group) {
                group = {
                    key,
                    batch_id: item.batch_id || null,
                    template_slug: item.template_label || item.template_slug,
                    subject: item.subject || '—',
                    created_at: item.sent_at || item.created_at || '',
                    items: [],
                    sentCount: 0,
                    queuedCount: 0,
                    failedCount: 0,
                    skippedCount: 0,
                };
                map.set(key, group);
            }
            group.items.push(item);
            if (item.status === 'sent') group.sentCount += 1;
            else if (item.status === 'queued') group.queuedCount += 1;
            else if (item.status === 'failed') group.failedCount += 1;
            else if (item.status === 'skipped_no_email') group.skippedCount += 1;
        }
        return Array.from(map.values());
    }, [filteredLogs]);

    const toggleExpand = (key: string) => {
        setExpandedBatches((prev) => ({ ...prev, [key]: !prev[key] }));
    };

    return (
        <div className="ems-panel">
            <div className="ems-flex-between ems-wrap ems-gap-12 ems-mb-12">
                <div>
                    <h2 className="ems-mt-0 ems-mb-4">12-Month Dispatch Archive</h2>
                    <p className="ems-meta-text ems-mt-0 ems-mb-0">
                        Audit trail of individual and batched emails grouped by <code>batch_id</code>.
                    </p>
                </div>
                <div className="ems-flex-center ems-gap-8">
                    <input
                        type="search"
                        placeholder="Search recipient, template, or batch ID…"
                        aria-label="Search dispatch archive"
                        value={searchQuery}
                        onChange={(e) => setSearchQuery(e.target.value)}
                        style={{ minWidth: '260px' }}
                    />
                    <button
                        type="button"
                        className="button button-secondary"
                        onClick={loadLogs}
                        disabled={loading}
                    >
                        <FontAwesomeIcon icon={faRotate} spin={loading} /> Refresh
                    </button>
                </div>
            </div>

            {error && (
                <div className="notice notice-error ems-mb-12">
                    <p>{error}</p>
                </div>
            )}

            {loading ? (
                <div className="ems-meta-text">Loading 12-month dispatch archive…</div>
            ) : groupedBatches.length === 0 ? (
                <div className="ems-meta-text">No dispatch records found.</div>
            ) : (
                <table className="widefat striped">
                    <thead>
                        <tr>
                            <th style={{ width: '32px' }} />
                            <th>Batch / Template</th>
                            <th>Subject</th>
                            <th>Recipients</th>
                            <th>Delivery Summary</th>
                            <th>Timestamp</th>
                        </tr>
                    </thead>
                    <tbody>
                        {groupedBatches.map((group) => {
                            const isExpanded = Boolean(expandedBatches[group.key]);
                            return (
                                <React.Fragment key={group.key}>
                                    <tr className="ems-archive-batch-row">
                                        <td>
                                            <button
                                                type="button"
                                                className="button-link"
                                                aria-expanded={isExpanded}
                                                aria-label={`Expand batch ${group.batch_id || group.key}`}
                                                onClick={() => toggleExpand(group.key)}
                                            >
                                                <FontAwesomeIcon icon={isExpanded ? faChevronDown : faChevronRight} />
                                            </button>
                                        </td>
                                        <td>
                                            <strong>{group.template_slug}</strong>
                                            {group.batch_id && (
                                                <div className="ems-meta-text ems-small-text">
                                                    Batch: <code>{group.batch_id}</code>
                                                </div>
                                            )}
                                        </td>
                                        <td>{group.subject}</td>
                                        <td>
                                            <strong>{group.items.length}</strong>{' '}
                                            <span className="ems-meta-text ems-small-text">
                                                {(() => {
                                                    const names = Array.from(
                                                        new Set(
                                                            group.items
                                                                .map((i) => i.explorer_name || i.recipient_to || '')
                                                                .filter(Boolean)
                                                        )
                                                    );
                                                    if (names.length === 0) return '';
                                                    const preview = names.slice(0, 2).join(', ');
                                                    return names.length > 2 ? `(${preview} +${names.length - 2})` : `(${preview})`;
                                                })()}
                                            </span>
                                        </td>
                                        <td>
                                            <span className="ems-badge ems-badge--success">Sent: {group.sentCount}</span>
                                            {group.queuedCount > 0 && (
                                                <span className="ems-badge ems-badge--info ems-ml-6">
                                                    Queued: {group.queuedCount}
                                                </span>
                                            )}
                                            {group.failedCount > 0 && (
                                                <span className="ems-badge ems-badge--error ems-ml-6">
                                                    Failed: {group.failedCount}
                                                </span>
                                            )}
                                            {group.skippedCount > 0 && (
                                                <span className="ems-badge ems-ml-6">
                                                    Skipped: {group.skippedCount}
                                                </span>
                                            )}
                                        </td>
                                        <td className="ems-meta-text">{group.created_at || '—'}</td>
                                    </tr>
                                    {isExpanded && (
                                        <tr>
                                            <td colSpan={6} style={{ padding: '8px 16px', background: '#f8fafc' }}>
                                                <table className="widefat ems-archive-subtable">
                                                    <thead>
                                                        <tr>
                                                            <th>Explorer</th>
                                                            <th>Unit / Team</th>
                                                            <th>To:</th>
                                                            <th>CC:</th>
                                                            <th>BCC:</th>
                                                            <th>Mode</th>
                                                            <th>Status</th>
                                                            <th>Sent At</th>
                                                        </tr>
                                                    </thead>
                                                    <tbody>
                                                        {group.items.map((row) => (
                                                            <tr key={row.id}>
                                                                <td>
                                                                    <strong>
                                                                        {row.explorer_name ||
                                                                            (row.dispatch_mode === 'digest_copy'
                                                                                ? 'Leader / Archive Copy'
                                                                                : '—')}
                                                                    </strong>
                                                                </td>
                                                                <td className="ems-meta-text">
                                                                    {[row.unit_name, row.team_code].filter(Boolean).join(' · ') || '—'}
                                                                </td>
                                                                <td>{row.recipient_to || '—'}</td>
                                                                <td>{row.recipient_cc || '—'}</td>
                                                                <td>{row.recipient_bcc || '—'}</td>
                                                                <td>
                                                                    <code>{row.dispatch_mode}</code>
                                                                </td>
                                                                <td>
                                                                    <span
                                                                        className={`ems-badge ${
                                                                            row.status === 'sent'
                                                                                ? 'ems-badge--success'
                                                                                : row.status === 'failed'
                                                                                ? 'ems-badge--error'
                                                                                : 'ems-badge--info'
                                                                        }`}
                                                                    >
                                                                        {row.status}
                                                                    </span>
                                                                    {row.error_message && (
                                                                        <div className="ems-meta-text ems-small-text">
                                                                            {row.error_message}
                                                                        </div>
                                                                    )}
                                                                </td>
                                                                <td className="ems-meta-text">
                                                                    {row.sent_at || row.created_at || '—'}
                                                                </td>
                                                            </tr>
                                                        ))}
                                                    </tbody>
                                                </table>
                                            </td>
                                        </tr>
                                    )}
                                </React.Fragment>
                            );
                        })}
                    </tbody>
                </table>
            )}
        </div>
    );
};
