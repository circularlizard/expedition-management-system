import React, { useState, useEffect, useMemo } from 'react';
import { FontAwesomeIcon } from '@fortawesome/react-fontawesome';
import {
  faChevronDown,
  faChevronRight,
  faCircleCheck,
  faCircleExclamation,
  faPaperPlane,
  faSearch,
  faSpinner,
  faTriangleExclamation,
  faXmark,
} from '@fortawesome/free-solid-svg-icons';
import type { BatchProgressDTO } from '@seee/contracts';

export type DispatchModalMode =
  | 'place_offer'
  | 'compliance_reminder'
  | 'broadcast'
  | 'chaser'
  | 'leader_invite'
  | 'offer_query_reply';

export interface DispatchModalWarning {
  code: string;
  severity?: 'warning' | 'error' | 'info' | string;
  message: string;
  count?: number;
}

export interface DispatchModalRecipient {
  expedition_signup_id: number;
  scout_id?: number;
  explorer_name: string;
  explorer_email: string;
  parent_email?: string;
  recipient_to?: string;
  recipient_cc?: string[];
  has_valid_email: boolean;
  notification_status: string;
  cohort_id?: number | null;
  cohort_name?: string | null;
  team_code?: string | null;
  unit_name?: string;
  is_networker?: boolean;
  shared_parent_email?: boolean;
  missing_parent_email?: boolean;
  warnings?: string[];
  gaps?: string[];
}

export interface DispatchModalSampleEmail {
  subject?: string;
  html?: string;
  message?: string;
  to?: string;
  cc?: string[];
}

export interface DispatchModalResult {
  dispatched_count?: number;
  sent_count?: number;
  failed_count?: number;
  skipped_count?: number;
  batch_id?: string;
  queued_count?: number;
  digest_queued?: boolean;
  status?: string;
  [key: string]: unknown;
}

export interface TeamEmailDispatchModalProps {
  isOpen: boolean;
  onClose: () => void;
  mode: DispatchModalMode;
  title?: string;
  subtitle?: string;
  ariaLabel?: string;
  initialStep?: 1 | 2;
  scopeControls?: React.ReactNode;
  composerSlot?: React.ReactNode;
  recipients: DispatchModalRecipient[];
  warnings?: DispatchModalWarning[];
  loadingPreview?: boolean;
  previewError?: string | null;
  sampleEmail?: DispatchModalSampleEmail | null;
  selectedIds: number[];
  onToggleRecipient: (signupId: number) => void;
  onToggleSelectAll: () => void;
  onInspectExplorer?: (target: { scoutId?: number; signupId?: number }) => void;
  showTeamColumn?: boolean;
  dispatching?: boolean;
  dispatchError?: string | null;
  dispatchResult?: DispatchModalResult | null;
  onDispatch: () => void;
  emptyMessage?: string;
  rootUrl?: string;
  nonce?: string;
  batchProgress?: BatchProgressDTO | null;
  onBatchComplete?: (progress: BatchProgressDTO) => void;
}

const UK_MONTHS = ['Jan', 'Feb', 'Mar', 'Apr', 'May', 'Jun', 'Jul', 'Aug', 'Sep', 'Oct', 'Nov', 'Dec'];

export function formatDispatchUkDate(value: string | null | undefined): string {
  if (!value) return '';
  const match = value.trim().match(/^(\d{4})-(\d{2})-(\d{2})/);
  if (!match) return value;
  const year = match[1];
  const monthIdx = parseInt(match[2], 10) - 1;
  const day = parseInt(match[3], 10);
  if (monthIdx < 0 || monthIdx > 11 || Number.isNaN(day)) return value;
  return `${day} ${UK_MONTHS[monthIdx]} ${year}`;
}

export function formatEventSubtitle(
  eventCode?: string | null,
  eventTitle?: string | null,
  eventDate?: string | null
): string {
  const code = (eventCode || '').trim();
  const title = (eventTitle || '').trim();
  let eventPart = '';
  if (code && title) {
    if (title.toLowerCase() === code.toLowerCase() || title.toLowerCase().startsWith(code.toLowerCase())) {
      eventPart = title;
    } else {
      eventPart = `${code} — ${title}`;
    }
  } else {
    eventPart = code || title;
  }
  const datePart = formatDispatchUkDate(eventDate);
  if (eventPart && datePart) return `${eventPart} · ${datePart}`;
  return eventPart || datePart || '';
}

const WARNING_LABELS: Record<string, { label: string; isError?: boolean }> = {
  unmatched_osm: { label: 'Unmatched OSM' },
  insufficient_first_aid: { label: 'First Aid < 2', isError: true },
  team_size_out_of_range: { label: 'Team Size (4–7)' },
  date_conflict_pending: { label: 'Date Conflict' },
  unlinked_oidc: { label: 'Unlinked OIDC' },
  missing_email: { label: 'Missing Email', isError: true },
  missing_parent_email: { label: 'Missing Parent Email', isError: true },
  unpopulated_team_token: { label: 'Unpopulated Team Token' },
};

const OFFER_STATUS_STYLES: Record<string, { label: string; bg: string; color: string }> = {
  draft: { label: 'Draft', bg: '#f3f4f6', color: '#374151' },
  notified: { label: 'Notified', bg: '#dcfce7', color: '#166534' },
  re_notify_needed: { label: 'Re-notify Needed', bg: '#fef3c7', color: '#92400e' },
  accepted: { label: 'Accepted', bg: '#dbeafe', color: '#1e40af' },
  queried: { label: 'Queried', bg: '#fef3c7', color: '#92400e' },
  declined: { label: 'Declined', bg: '#fee2e2', color: '#991b1b' },
};

function getOfferStatusBadge(status: string): { label: string; bg: string; color: string } {
  const key = (status || 'draft').toLowerCase();
  return (
    OFFER_STATUS_STYLES[key] || {
      label: status || 'Draft',
      bg: '#f3f4f6',
      color: '#374151',
    }
  );
}

function getGapBadgeStyle(gap: string): { bg: string; color: string; border: string } {
  const lower = gap.toLowerCase();
  if (lower.includes('first aid') || lower.includes('not started')) {
    return { bg: '#fef2f2', color: '#991b1b', border: '#fecaca' };
  }
  if (lower.includes('unlinked') || lower.includes('offer')) {
    return { bg: '#fffbeb', color: '#92400e', border: '#fde68a' };
  }
  return { bg: '#f1f5f9', color: '#334155', border: '#cbd5e1' };
}

export const TeamEmailDispatchModal: React.FC<TeamEmailDispatchModalProps> = ({
  isOpen,
  onClose,
  mode,
  title,
  subtitle,
  ariaLabel,
  initialStep = 1,
  scopeControls,
  composerSlot,
  recipients,
  warnings = [],
  loadingPreview = false,
  previewError = null,
  sampleEmail = null,
  selectedIds,
  onToggleRecipient,
  onToggleSelectAll,
  onInspectExplorer,
  showTeamColumn = false,
  dispatching = false,
  dispatchError = null,
  dispatchResult = null,
  onDispatch,
  emptyMessage = 'No explorers found for the selected scope.',
  rootUrl,
  nonce,
  batchProgress = null,
  onBatchComplete,
}) => {
  const [step, setStep] = useState<1 | 2>(initialStep);
  const [templateExpanded, setTemplateExpanded] = useState<boolean>(true);
  const [confirmed, setConfirmed] = useState<boolean>(false);
  const [searchQuery, setSearchQuery] = useState<string>('');
  const [polledProgress, setPolledProgress] = useState<BatchProgressDTO | null>(null);

  useEffect(() => {
    if (!isOpen) return;
    setStep(initialStep);
    setConfirmed(false);
    setTemplateExpanded(true);
    setSearchQuery('');
    setPolledProgress(null);
  }, [isOpen, mode, initialStep]);

  useEffect(() => {
    const batchId = dispatchResult?.batch_id;
    if (!isOpen || !batchId || !rootUrl) {
      return;
    }

    let cancelled = false;
    let timerId: number | undefined;

    const pollBatch = async () => {
      try {
        const res = await fetch(`${rootUrl}/notifications/batches/${encodeURIComponent(batchId)}`, {
          headers: nonce ? { 'X-WP-Nonce': nonce } : {},
        });
        if (!res.ok) return;
        const data: BatchProgressDTO = await res.json();
        if (cancelled) return;
        setPolledProgress(data);
        if (data.status === 'completed' || data.status === 'failed') {
          onBatchComplete?.(data);
          return;
        }
        timerId = window.setTimeout(pollBatch, 1500);
      } catch {
        if (!cancelled) {
          timerId = window.setTimeout(pollBatch, 2500);
        }
      }
    };

    pollBatch();

    return () => {
      cancelled = true;
      if (timerId !== undefined) {
        window.clearTimeout(timerId);
      }
    };
  }, [isOpen, dispatchResult?.batch_id, rootUrl, nonce]);

  const activeProgress = batchProgress ?? polledProgress;

  const isRecipientBlocked = (r: DispatchModalRecipient): boolean =>
    Boolean(r.missing_parent_email || (r.warnings && r.warnings.includes('missing_parent_email')));

  const validRecipients = useMemo(
    () => recipients.filter((r) => r.has_valid_email && r.expedition_signup_id > 0 && !isRecipientBlocked(r)),
    [recipients]
  );

  const missingEmailCount = useMemo(
    () => recipients.filter((r) => !r.has_valid_email).length,
    [recipients]
  );

  const missingParentEmailCount = useMemo(
    () => recipients.filter((r) => isRecipientBlocked(r)).length,
    [recipients]
  );

  const filteredRecipients = useMemo(() => {
    const q = searchQuery.trim().toLowerCase();
    if (!q) return recipients;
    return recipients.filter((r) => {
      const hay = [
        r.explorer_name,
        r.explorer_email,
        r.parent_email,
        r.recipient_to,
        ...(r.recipient_cc || []),
        r.team_code,
        r.unit_name,
      ]
        .filter(Boolean)
        .join(' ')
        .toLowerCase();
      return hay.includes(q);
    });
  }, [recipients, searchQuery]);

  const allValidSelected =
    validRecipients.length > 0 &&
    validRecipients.every((r) => selectedIds.includes(r.expedition_signup_id));

  const effectiveWarnings = useMemo(() => {
    const list: DispatchModalWarning[] = [...warnings];
    if (missingEmailCount > 0 && !list.some((w) => w.code === 'missing_email')) {
      list.push({
        code: 'missing_email',
        severity: 'error',
        message: `${missingEmailCount} recipient(s) do not have a valid email address and cannot be notified.`,
        count: missingEmailCount,
      });
    }
    if (missingParentEmailCount > 0 && !list.some((w) => w.code === 'missing_parent_email')) {
      list.push({
        code: 'missing_parent_email',
        severity: 'error',
        message: `${missingParentEmailCount} under-18 recipient(s) are missing a parent/carer email address (Place Offer blocker).`,
        count: missingParentEmailCount,
      });
    }
    return list;
  }, [warnings, missingEmailCount, missingParentEmailCount]);

  if (!isOpen) {
    return null;
  }

  const resolvedTitle =
    title ||
    (mode === 'place_offer'
      ? 'Manual Place Offer Dispatch'
      : mode === 'broadcast'
      ? 'Review & Dispatch Broadcast'
      : mode === 'chaser'
      ? 'Send Chaser Email'
      : mode === 'leader_invite'
      ? 'Send Unit Leader Invitation'
      : mode === 'offer_query_reply'
      ? 'Respond to Offer Query'
      : 'Send Team Readiness Reminder');
  const resolvedAriaLabel = ariaLabel || resolvedTitle;
  const sampleHtml = sampleEmail?.html ?? sampleEmail?.message ?? '';
  const sampleSubject = sampleEmail?.subject ?? '';

  return (
    <div
      className="ems-modal-backdrop"
      role="dialog"
      aria-modal="true"
      aria-label={resolvedAriaLabel}
    >
      <div className="ems-modal-card ems-overview-card ems-dispatch-modal">
        {/* Header & Context */}
        <div className="ems-dispatch-modal__header">
          <div>
            <h2 className="ems-dispatch-modal__title">{resolvedTitle}</h2>
            {subtitle && <div className="ems-dispatch-modal__subtitle">{subtitle}</div>}
          </div>
          <button
            type="button"
            className="button button-link ems-dispatch-modal__close"
            onClick={onClose}
            aria-label="Close modal"
            disabled={dispatching}
          >
            <FontAwesomeIcon icon={faXmark} size="lg" />
          </button>
        </div>

        {/* 2-Stage Step Bar */}
        <div className="ems-dispatch-steps" role="tablist" aria-label="Email dispatch steps">
          <button
            type="button"
            role="tab"
            aria-selected={step === 1}
            className={`ems-dispatch-step ${step === 1 ? 'ems-dispatch-step--active' : 'ems-dispatch-step--done'}`}
            disabled={dispatching}
            onClick={() => setStep(1)}
          >
            <span className="ems-dispatch-step__num">1</span>
            <span>Select Recipients ({selectedIds.length})</span>
          </button>
          <span className="ems-dispatch-step__sep" aria-hidden="true">→</span>
          <button
            type="button"
            role="tab"
            aria-selected={step === 2}
            className={`ems-dispatch-step ${step === 2 ? 'ems-dispatch-step--active' : ''}`}
            disabled={loadingPreview || selectedIds.length === 0}
            onClick={() => setStep(2)}
          >
            <span className="ems-dispatch-step__num">2</span>
            <span>Review &amp; Send</span>
          </button>
        </div>

        {/* Stage 1: Optional Scope Controls (Place Offer batch/team selector) */}
        {step === 1 && scopeControls}

        {/* Success / Batch Progress Banner after Dispatch */}
        {(dispatchResult || activeProgress) && (
          <div className="ems-dispatch-alert ems-dispatch-alert--ok ems-dispatch-section" style={{ flexDirection: 'column', alignItems: 'stretch' }}>
            <div style={{ display: 'flex', alignItems: 'center', gap: '8px' }}>
              <FontAwesomeIcon icon={activeProgress && activeProgress.status !== 'completed' ? faSpinner : faCircleCheck} spin={Boolean(activeProgress && activeProgress.status !== 'completed')} />
              <div>
                <strong>
                  {mode === 'place_offer'
                    ? 'Place Offer emails dispatched!'
                    : mode === 'broadcast'
                    ? activeProgress && activeProgress.status !== 'completed'
                      ? 'Dispatching broadcast batch…'
                      : 'Broadcast batch queued & dispatched!'
                    : mode === 'chaser'
                    ? 'Chaser email sent!'
                    : mode === 'leader_invite'
                    ? 'Unit Leader invitation(s) sent!'
                    : 'Readiness reminder emails dispatched successfully!'}
                </strong>
                <span style={{ marginLeft: '8px' }}>
                  {activeProgress ? (
                    <>
                      Sent <strong>{activeProgress.sent} / {activeProgress.total}</strong>
                      {activeProgress.queued > 0 && <> · Queued: <strong>{activeProgress.queued}</strong></>}
                      {activeProgress.failed > 0 && <> · Failed: <strong>{activeProgress.failed}</strong></>}
                      {activeProgress.skipped_no_email > 0 && <> · Skipped: <strong>{activeProgress.skipped_no_email}</strong></>}
                    </>
                  ) : (
                    <>
                      Sent: <strong>{dispatchResult?.dispatched_count ?? dispatchResult?.sent_count ?? dispatchResult?.queued_count ?? 0}</strong>
                      {typeof dispatchResult?.failed_count === 'number' && dispatchResult.failed_count > 0 && (
                        <> · Failed: <strong>{dispatchResult.failed_count}</strong></>
                      )}
                      {typeof dispatchResult?.skipped_count === 'number' && dispatchResult.skipped_count > 0 && (
                        <> · Skipped: <strong>{dispatchResult.skipped_count}</strong></>
                      )}
                    </>
                  )}
                </span>
              </div>
            </div>
            {activeProgress && activeProgress.total > 0 && (
              <div className="ems-batch-progress-track" role="progressbar" aria-valuenow={activeProgress.sent} aria-valuemin={0} aria-valuemax={activeProgress.total}>
                <div
                  className="ems-batch-progress-fill"
                  style={{ width: `${Math.min(100, Math.round((activeProgress.sent / activeProgress.total) * 100))}%` }}
                />
              </div>
            )}
          </div>
        )}

        {/* Error Notices */}
        {previewError && (
          <div className="ems-error-notice" role="alert">
            <FontAwesomeIcon icon={faCircleExclamation} /> {previewError}
          </div>
        )}
        {dispatchError && (
          <div className="ems-error-notice" role="alert">
            <FontAwesomeIcon icon={faCircleExclamation} /> {dispatchError}
          </div>
        )}

        {loadingPreview ? (
          <div style={{ padding: '32px', textAlign: 'center', color: '#64748b' }}>
            <FontAwesomeIcon icon={faSpinner} spin size="lg" />
            <div style={{ marginTop: '8px', fontSize: '13px' }}>Loading recipient preview &amp; readiness checks…</div>
          </div>
        ) : step === 1 ? (
          <>
            {/* STAGE 1: Pre-Flight Readiness Banner */}
            <div className="ems-dispatch-section">
              <div className="ems-dispatch-section__title" style={{ marginBottom: '6px' }}>
                Pre-Flight Readiness Checks
              </div>

              {effectiveWarnings.length === 0 ? (
                <div className="ems-dispatch-alert ems-dispatch-alert--ok">
                  <FontAwesomeIcon icon={faCircleCheck} />
                  <span>
                    {recipients.length > 0
                      ? 'All pre-flight readiness checks passed (team size 4–7, First Aid Rule of Two, OSM match, emails valid).'
                      : emptyMessage}
                  </span>
                </div>
              ) : (
                <ul className="ems-dispatch-alert-list">
                  {effectiveWarnings.map((w, idx) => {
                    const meta = WARNING_LABELS[w.code] || { label: w.code };
                    const isError = w.severity === 'error' || meta.isError;
                    return (
                      <li
                        key={`${w.code}-${idx}`}
                        className={`ems-dispatch-alert ${
                          isError ? 'ems-dispatch-alert--error' : 'ems-dispatch-alert--warn'
                        }`}
                      >
                        <FontAwesomeIcon icon={isError ? faCircleExclamation : faTriangleExclamation} />
                        <span
                          className="ems-badge"
                          style={{
                            background: isError ? '#fee2e2' : '#fef3c7',
                            color: isError ? '#991b1b' : '#92400e',
                            border: `1px solid ${isError ? '#fca5a5' : '#fcd34d'}`,
                          }}
                        >
                          {meta.label}
                        </span>
                        <span>{w.message}</span>
                      </li>
                    );
                  })}
                </ul>
              )}
            </div>

            {/* 2. Unified Recipient Table */}
            <div className="ems-dispatch-section">
              <div className="ems-dispatch-section__header">
                <div className="ems-dispatch-section__title">
                  Recipients ({selectedIds.length} of {recipients.length} selected)
                </div>
                {validRecipients.length > 0 && (
                  <button
                    type="button"
                    className="button button-small"
                    onClick={onToggleSelectAll}
                    disabled={dispatching}
                  >
                    {allValidSelected ? 'Deselect All' : 'Select All Valid'}
                  </button>
                )}
              </div>

              {recipients.length > 0 && (
                <div className="ems-dispatch-search-row">
                  <FontAwesomeIcon icon={faSearch} className="ems-dispatch-search-icon" />
                  <input
                    type="search"
                    className="ems-w-full"
                    placeholder="Filter recipients by name, email, unit, or team…"
                    aria-label="Filter recipients"
                    value={searchQuery}
                    onChange={(e) => setSearchQuery(e.target.value)}
                  />
                </div>
              )}

              {recipients.length === 0 ? (
                <div
                  style={{
                    padding: '16px',
                    textAlign: 'center',
                    background: '#f8fafc',
                    border: '1px solid #dcdcde',
                    borderRadius: '4px',
                    color: '#64748b',
                    fontSize: '13px',
                  }}
                >
                  {emptyMessage}
                </div>
              ) : (
                <div className="ems-dispatch-table-wrap">
                  <table className="widefat striped" style={{ border: 0 }}>
                    <thead>
                      <tr>
                        <th style={{ width: '36px' }}>Send</th>
                        <th>Explorer</th>
                        <th>Email &amp; Parent CC</th>
                        {showTeamColumn && <th>Team</th>}
                        <th>{mode === 'place_offer' ? 'Status' : mode === 'broadcast' || mode === 'chaser' || mode === 'leader_invite' ? 'Addressing / Routing' : 'Compliance Gaps'}</th>
                      </tr>
                    </thead>
                    <tbody>
                      {filteredRecipients.map((rec, idx) => {
                        const signupId = rec.expedition_signup_id || 0;
                        const blocked = isRecipientBlocked(rec);
                        const canSelect = rec.has_valid_email && signupId > 0 && !blocked;
                        const checked = canSelect && selectedIds.includes(signupId);
                        const offerBadge = getOfferStatusBadge(rec.notification_status);
                        const gaps = rec.gaps || [];
                        const toDisplay = rec.recipient_to || rec.explorer_email;
                        const ccDisplay = rec.recipient_cc && rec.recipient_cc.length > 0
                          ? rec.recipient_cc.join(', ')
                          : rec.parent_email || '';

                        return (
                          <tr
                            key={`${signupId}-${idx}`}
                            className={!canSelect ? 'ems-dispatch-row--invalid' : undefined}
                          >
                            <td>
                              <input
                                type="checkbox"
                                checked={checked}
                                disabled={!canSelect || dispatching}
                                aria-label={`Select ${rec.explorer_name}`}
                                onChange={() => canSelect && onToggleRecipient(signupId)}
                              />
                            </td>
                            <td>
                              {onInspectExplorer ? (
                                <button
                                  type="button"
                                  className="button-link ems-dispatch-explorer-btn"
                                  onClick={() =>
                                    onInspectExplorer({
                                      scoutId: rec.scout_id && rec.scout_id > 0 ? rec.scout_id : undefined,
                                      signupId: signupId > 0 ? signupId : undefined,
                                    })
                                  }
                                >
                                  {rec.explorer_name || 'Unnamed Explorer'}
                                </button>
                              ) : (
                                <strong>{rec.explorer_name || 'Unnamed Explorer'}</strong>
                              )}
                              {rec.unit_name && (
                                <div className="ems-dispatch-cc">{rec.unit_name}</div>
                              )}
                              {rec.warnings && rec.warnings.length > 0 && (
                                <div className="ems-dispatch-gap-list" style={{ marginTop: '3px' }}>
                                  {rec.warnings.map((wCode) => {
                                    const meta = WARNING_LABELS[wCode] || { label: wCode };
                                    return (
                                      <span
                                        key={wCode}
                                        className="ems-badge"
                                        style={{
                                          fontSize: '10px',
                                          padding: '2px 6px',
                                          background: meta.isError ? '#fee2e2' : '#fef3c7',
                                          color: meta.isError ? '#991b1b' : '#92400e',
                                        }}
                                      >
                                        {meta.label}
                                      </span>
                                    );
                                  })}
                                </div>
                              )}
                            </td>
                            <td style={{ fontSize: '12px' }}>
                              <div>
                                {rec.has_valid_email && toDisplay ? (
                                  toDisplay
                                ) : (
                                  <span style={{ color: '#991b1b', fontWeight: 600 }}>
                                    Missing / invalid email
                                  </span>
                                )}
                              </div>
                              {ccDisplay ? (
                                <div className="ems-dispatch-cc">Parent CC: {ccDisplay}</div>
                              ) : (
                                <div className="ems-dispatch-cc">Parent CC: None recorded</div>
                              )}
                            </td>
                            {showTeamColumn && (
                              <td style={{ fontSize: '12px' }}>
                                <div>{rec.team_code || '—'}</div>
                                {rec.cohort_name && (
                                  <div className="ems-dispatch-cc">{rec.cohort_name}</div>
                                )}
                              </td>
                            )}
                            <td>
                              {mode === 'place_offer' ? (
                                <div className="ems-dispatch-gap-list">
                                  <span
                                    className="ems-badge"
                                    style={{ background: offerBadge.bg, color: offerBadge.color }}
                                  >
                                    {offerBadge.label}
                                  </span>
                                  {blocked ? (
                                    <span className="ems-badge" style={{ background: '#fee2e2', color: '#991b1b' }}>
                                      Missing Parent Email
                                    </span>
                                  ) : rec.is_networker ? (
                                    <span className="ems-badge" style={{ background: '#e0f2fe', color: '#075985' }}>
                                      Networker
                                    </span>
                                  ) : rec.shared_parent_email ? (
                                    <span className="ems-badge" style={{ background: '#fef3c7', color: '#92400e' }}>
                                      Shared Email — Parent Offer Only
                                    </span>
                                  ) : (
                                    <span className="ems-badge" style={{ background: '#f0fdf4', color: '#166534' }}>
                                      Parent Approval + Youth Info
                                    </span>
                                  )}
                                </div>
                              ) : mode === 'broadcast' || mode === 'chaser' || mode === 'leader_invite' ? (
                                <div className="ems-dispatch-gap-list">
                                  {blocked ? (
                                    <span className="ems-badge" style={{ background: '#fee2e2', color: '#991b1b' }}>
                                      Missing Parent Email
                                    </span>
                                  ) : rec.is_networker ? (
                                    <span className="ems-badge" style={{ background: '#e0f2fe', color: '#075985' }}>
                                      Networker
                                    </span>
                                  ) : rec.shared_parent_email ? (
                                    <span className="ems-badge" style={{ background: '#fef3c7', color: '#92400e' }}>
                                      Shared Email — Parent Offer Only
                                    </span>
                                  ) : (
                                    <span className="ems-badge" style={{ background: '#f0fdf4', color: '#166534' }}>
                                      Individual Email
                                    </span>
                                  )}
                                </div>
                              ) : gaps.length === 0 ? (
                                <span style={{ color: '#15803d', fontWeight: 600, fontSize: '12px' }}>
                                  All checks complete
                                </span>
                              ) : (
                                <div className="ems-dispatch-gap-list">
                                  {gaps.map((g, gIdx) => {
                                    const gStyle = getGapBadgeStyle(g);
                                    return (
                                      <span
                                        key={gIdx}
                                        className="ems-badge"
                                        style={{
                                          fontSize: '11px',
                                          background: gStyle.bg,
                                          color: gStyle.color,
                                          border: `1px solid ${gStyle.border}`,
                                        }}
                                      >
                                        {g}
                                      </span>
                                    );
                                  })}
                                </div>
                              )}
                            </td>
                          </tr>
                        );
                      })}
                    </tbody>
                  </table>
                </div>
              )}
            </div>
          </>
        ) : (
          <>
            {/* STAGE 2: Addressing Summary, Preview / Composer, and Confirmation */}
            <div className="ems-dispatch-section">
              <div className="ems-dispatch-alert ems-dispatch-alert--ok">
                <FontAwesomeIcon icon={faCircleCheck} />
                <span>
                  Ready to send <strong>{selectedIds.length}</strong> individual zero-exposure email(s)
                  {sampleEmail?.to ? (
                    <> · Sample <strong>To:</strong> {sampleEmail.to}</>
                  ) : null}
                  {sampleEmail?.cc && sampleEmail.cc.length > 0 ? (
                    <> · <strong>CC:</strong> {sampleEmail.cc.join(', ')}</>
                  ) : null}
                </span>
              </div>
            </div>

            {/* Expandable Preview Email Template */}
            {sampleEmail && (
              <div className="ems-dispatch-section">
                <button
                  type="button"
                  className="button button-secondary"
                  onClick={() => setTemplateExpanded((prev) => !prev)}
                  aria-expanded={templateExpanded}
                  style={{ display: 'inline-flex', alignItems: 'center', gap: '6px' }}
                >
                  <FontAwesomeIcon icon={templateExpanded ? faChevronDown : faChevronRight} />
                  Preview Email Template
                </button>

                {templateExpanded && (
                  <div style={{ marginTop: '8px' }}>
                    {sampleSubject && (
                      <div className="ems-meta-text ems-mb-4" style={{ fontSize: '12.5px' }}>
                        <strong>Subject:</strong> {sampleSubject}
                      </div>
                    )}
                    <div
                      className="ems-email-preview-box"
                      dangerouslySetInnerHTML={{ __html: sampleHtml }}
                    />
                  </div>
                )}
              </div>
            )}

            {/* 3b. Optional Editable Composer Slot (e.g. Chaser / 1:1 Reply) */}
            {composerSlot}

            {/* 4. Confirmation Gate */}
            <div className="ems-dispatch-confirm-box">
              <label className="ems-dispatch-confirm-label">
                <input
                  type="checkbox"
                  checked={confirmed}
                  disabled={dispatching || selectedIds.length === 0}
                  onChange={(e) => setConfirmed(e.target.checked)}
                  style={{ marginTop: '2px' }}
                />
                <span>
                  {mode === 'broadcast'
                    ? 'I confirm I have reviewed the recipients and addressing settings and want to dispatch these emails.'
                    : 'I confirm I have reviewed the recipients and warnings and want to dispatch these emails.'}
                </span>
              </label>
            </div>
          </>
        )}

        {/* Footer */}
        <div className="ems-dispatch-modal__footer">
          {step === 1 ? (
            <>
              <button
                type="button"
                className="button button-secondary"
                onClick={onClose}
                disabled={dispatching}
              >
                Cancel
              </button>
              <button
                type="button"
                className="button button-primary"
                disabled={loadingPreview || selectedIds.length === 0}
                onClick={() => setStep(2)}
              >
                Next: Review &amp; Send ({selectedIds.length}) &rarr;
              </button>
            </>
          ) : (
            <>
              <button
                type="button"
                className="button button-secondary"
                onClick={() => (dispatchResult ? onClose() : setStep(1))}
                disabled={dispatching}
              >
                {dispatchResult ? 'Close' : '← Back to Recipients'}
              </button>
              <button
                type="button"
                className="button button-primary"
                disabled={loadingPreview || dispatching || !confirmed || selectedIds.length === 0}
                onClick={onDispatch}
                style={{ display: 'inline-flex', alignItems: 'center', gap: '6px' }}
              >
                {dispatching ? (
                  <>
                    <FontAwesomeIcon icon={faSpinner} spin />
                    Dispatching…
                  </>
                ) : (
                  <>
                    <FontAwesomeIcon icon={faPaperPlane} />
                    Dispatch Emails ({selectedIds.length})
                  </>
                )}
              </button>
            </>
          )}
        </div>
      </div>
    </div>
  );
};

export default TeamEmailDispatchModal;
