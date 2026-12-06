import React, { useCallback, useEffect, useState } from 'react';
import { FontAwesomeIcon } from '@fortawesome/react-fontawesome';
import {
  faArrowRight,
  faCheck,
  faPlus,
  faRightLeft,
  faTriangleExclamation,
  faXmark,
} from '@fortawesome/free-solid-svg-icons';
import { toCohortTransportMode } from './cohortTypes';
import type { PlanningLevel } from './TeamScopeBar';

export interface ConflictProposalPayload {
  from_team_id: number;
  to_team_id: number;
  member_a_signup_id: number;
  member_a_scout_id: number;
  member_b_signup_id: number | null;
  member_b_scout_id: number | null;
  member_b_name: string | null;
}

export interface ExplorerImpactDetail {
  name: string;
  unit_name: string;
  target_team_units: Record<string, number>;
  wishlist_matched: string[];
  wishlist_left_behind: string[];
  unit_mates_matched: string[];
  unit_mates_left_behind: string[];
}

export interface ConflictProposal {
  type: 'move' | 'swap' | 'assign';
  score: number;
  summary: string;
  positives: string[];
  warnings: string[];
  impact?: {
    explorer_a: ExplorerImpactDetail;
    explorer_b: ExplorerImpactDetail | null;
  };
  action_payload: ConflictProposalPayload;
}

export interface DateConflictItem {
  conflict_id: string;
  conflict_type: 'unavailable' | 'split_date';
  stage: 'practice' | 'qualifier';
  expedition_signup_id: number;
  scout_id: number;
  explorer_name: string;
  unit_name: string;
  team_post_id: number;
  team_name: string;
  expedition_code: string;
  available_codes: string[];
  other_stage_team_code: string | null;
  paired_partner_team_id: number | null;
  paired_partner_team_name: string | null;
  reason: string;
  proposals: ConflictProposal[];
}

export interface ConflictSolutionsSummary {
  total_conflicts: number;
  unavailable_count: number;
  split_date_count: number;
  solvable_count: number;
}

export interface DateConflictResolverModalProps {
  isOpen: boolean;
  onClose: () => void;
  levels: PlanningLevel[];
  transport: string;
  rootUrl: string;
  nonce: string;
  focusSignupId?: number | null;
  onResolved: () => Promise<void> | void;
  onFeedback?: (fb: { ok: boolean; msg: string } | null) => void;
}

export const DateConflictResolverModal: React.FC<DateConflictResolverModalProps> = ({
  isOpen,
  onClose,
  levels,
  transport,
  rootUrl,
  nonce,
  focusSignupId = null,
  onResolved,
  onFeedback,
}) => {
  const [loading, setLoading] = useState(false);
  const [applyingKey, setApplyingKey] = useState<string | null>(null);
  const [error, setError] = useState<string | null>(null);
  const [statusMsg, setStatusMsg] = useState<string | null>(null);
  const [summary, setSummary] = useState<ConflictSolutionsSummary | null>(null);
  const [conflicts, setConflicts] = useState<DateConflictItem[]>([]);
  const [filterFocus, setFilterFocus] = useState<number | null>(focusSignupId);

  useEffect(() => {
    setFilterFocus(focusSignupId);
  }, [focusSignupId, isOpen]);

  const fetchConflicts = useCallback(async () => {
    setLoading(true);
    setError(null);
    try {
      const params = new URLSearchParams({
        dofe_level: levels.join(',') || 'silver',
        transport_mode: toCohortTransportMode(transport),
      });
      const res = await fetch(`${rootUrl}/teams-builder/conflict-solutions?${params.toString()}`, {
        headers: { 'X-WP-Nonce': nonce },
      });
      const data = await res.json().catch(() => ({}));
      if (!res.ok || (data && data.code && data.message)) {
        throw new Error(data?.message || `Failed to load conflict solutions (HTTP ${res.status})`);
      }
      setSummary(data.summary ?? null);
      setConflicts(Array.isArray(data.conflicts) ? data.conflicts : []);
    } catch (err) {
      setError(err instanceof Error ? err.message : 'Failed to load conflict solutions.');
    } finally {
      setLoading(false);
    }
  }, [levels, transport, rootUrl, nonce]);

  useEffect(() => {
    if (isOpen) {
      setStatusMsg(null);
      void fetchConflicts();
    }
  }, [isOpen, fetchConflicts]);

  if (!isOpen) return null;

  const handleApplyProposal = async (conflict: DateConflictItem, proposal: ConflictProposal, idx: number) => {
    const key = `${conflict.conflict_id}_${idx}`;
    setApplyingKey(key);
    setError(null);
    setStatusMsg(null);

    try {
      const p = proposal.action_payload;
      let res: Response;

      if (proposal.type === 'swap') {
        res = await fetch(`${rootUrl}/teams/swap-members`, {
          method: 'POST',
          headers: { 'Content-Type': 'application/json', 'X-WP-Nonce': nonce },
          body: JSON.stringify({
            team_a_id: p.from_team_id,
            member_a_signup_id: p.member_a_signup_id,
            member_a_scout_id: p.member_a_scout_id,
            team_b_id: p.to_team_id,
            member_b_signup_id: p.member_b_signup_id,
            member_b_scout_id: p.member_b_scout_id,
          }),
        });
      } else if (proposal.type === 'assign') {
        res = await fetch(`${rootUrl}/teams/${p.to_team_id}/members`, {
          method: 'POST',
          headers: { 'Content-Type': 'application/json', 'X-WP-Nonce': nonce },
          body: JSON.stringify({
            expedition_signup_ids: [p.member_a_signup_id],
          }),
        });
      } else {
        res = await fetch(`${rootUrl}/teams/${p.from_team_id}/members/move`, {
          method: 'POST',
          headers: { 'Content-Type': 'application/json', 'X-WP-Nonce': nonce },
          body: JSON.stringify({
            target_team_id: p.to_team_id,
            expedition_signup_id: p.member_a_signup_id,
            scout_id: p.member_a_scout_id,
          }),
        });
      }

      const data = await res.json().catch(() => ({}));
      if (!res.ok || (data && data.code && data.message)) {
        throw new Error(data?.message || `Failed to apply ${proposal.type} (HTTP ${res.status})`);
      }

      const msg = `Applied: ${proposal.summary}`;
      setStatusMsg(msg);
      if (onFeedback) {
        onFeedback({ ok: true, msg });
      }
      await Promise.all([Promise.resolve(onResolved()), fetchConflicts()]);
    } catch (err) {
      setError(err instanceof Error ? err.message : 'Failed to apply conflict resolution.');
    } finally {
      setApplyingKey(null);
    }
  };

  const visibleConflicts =
    filterFocus && filterFocus > 0
      ? conflicts.filter((c) => c.expedition_signup_id === filterFocus)
      : conflicts;

  return (
    <div
      role="dialog"
      aria-modal="true"
      aria-label="Resolve Date Conflicts"
      style={{
        position: 'fixed',
        inset: 0,
        background: 'rgba(15, 23, 42, 0.55)',
        zIndex: 100000,
        display: 'flex',
        alignItems: 'center',
        justifyContent: 'center',
        padding: '20px',
      }}
    >
      <div
        className="ems-panel"
        style={{
          width: '100%',
          maxWidth: '820px',
          maxHeight: '85vh',
          display: 'flex',
          flexDirection: 'column',
          overflow: 'hidden',
          background: '#ffffff',
          borderRadius: '8px',
          boxShadow: '0 20px 50px rgba(0,0,0,0.25)',
        }}
      >
        <div
          style={{
            display: 'flex',
            justifyContent: 'space-between',
            alignItems: 'center',
            padding: '14px 18px',
            borderBottom: '1px solid #e2e8f0',
            background: '#f8fafc',
          }}
        >
          <div>
            <h2 style={{ margin: 0, fontSize: '16px', color: '#0f172a' }}>
              <FontAwesomeIcon icon={faRightLeft} style={{ marginRight: '8px', color: '#b45309' }} />
              Date Conflict Solutions &amp; Suggested Swaps
            </h2>
            {summary && (
              <div style={{ fontSize: '12px', color: '#475569', marginTop: '3px' }}>
                {summary.total_conflicts} conflict{summary.total_conflicts === 1 ? '' : 's'} (
                {summary.unavailable_count} unavailable, {summary.split_date_count} split-date) &middot;{' '}
                <strong>{summary.solvable_count}</strong> with automated move/swap proposals
              </div>
            )}
          </div>
          <button
            type="button"
            className="button button-link"
            aria-label="Close Resolve Date Conflicts modal"
            onClick={onClose}
            style={{ color: '#475569', fontSize: '16px', textDecoration: 'none' }}
          >
            <FontAwesomeIcon icon={faXmark} />
          </button>
        </div>

        <div style={{ padding: '16px 18px', overflowY: 'auto', flex: 1 }}>
          {error && (
            <div className="notice notice-error" style={{ margin: '0 0 12px 0' }}>
              <p>{error}</p>
            </div>
          )}
          {statusMsg && (
            <div className="notice notice-success" style={{ margin: '0 0 12px 0' }}>
              <p>{statusMsg}</p>
            </div>
          )}

          {filterFocus && filterFocus > 0 && conflicts.length > visibleConflicts.length && (
            <div style={{ marginBottom: '12px', display: 'flex', alignItems: 'center', justifyContent: 'space-between', background: '#eff6ff', padding: '8px 12px', borderRadius: '6px', fontSize: '12px' }}>
              <span>Showing conflicts for selected explorer only.</span>
              <button type="button" className="button button-small" onClick={() => setFilterFocus(null)}>
                Show all {conflicts.length} conflicts
              </button>
            </div>
          )}

          {loading ? (
            <p style={{ color: '#64748b' }}>Analyzing date conflicts and computing move/swap options…</p>
          ) : visibleConflicts.length === 0 ? (
            <div style={{ padding: '24px', textAlign: 'center', color: '#166534', background: '#f0fdf4', borderRadius: '6px', border: '1px solid #bbf7d0' }}>
              <FontAwesomeIcon icon={faCheck} style={{ marginRight: '6px' }} />
              No date conflicts found for this scope.
            </div>
          ) : (
            <div style={{ display: 'flex', flexDirection: 'column', gap: '12px' }}>
              {visibleConflicts.map((c) => {
                const isUnavail = c.conflict_type === 'unavailable';
                return (
                  <div
                    key={c.conflict_id}
                    style={{
                      border: '1px solid #cbd5e1',
                      borderRadius: '6px',
                      padding: '12px',
                      background: '#ffffff',
                    }}
                  >
                    <div style={{ display: 'flex', justifyContent: 'space-between', alignItems: 'flex-start', gap: '8px', flexWrap: 'wrap', marginBottom: '6px' }}>
                      <div>
                        <strong style={{ fontSize: '13.5px', color: '#0f172a' }}>{c.explorer_name}</strong>{' '}
                        <span style={{ fontSize: '12px', color: '#64748b' }}>({c.unit_name})</span>{' '}
                        <span
                          className="ems-badge"
                          style={{
                            background: isUnavail ? '#fee2e2' : '#ffedd5',
                            color: isUnavail ? '#991b1b' : '#9a3412',
                            border: `1px solid ${isUnavail ? '#fca5a5' : '#fdba74'}`,
                            marginLeft: '4px',
                          }}
                        >
                          {isUnavail ? 'Unavailable' : 'Split Date'}
                        </span>
                      </div>
                      <span style={{ fontSize: '11.5px', color: '#475569' }}>
                        Available ({c.stage === 'practice' ? 'Practice' : 'Qualifier'}):{' '}
                        <strong>{c.available_codes.length > 0 ? c.available_codes.join(', ') : 'None listed'}</strong>
                      </span>
                    </div>

                    <div style={{ fontSize: '12px', color: '#334155', marginBottom: '10px' }}>{c.reason}</div>

                    {c.proposals.length === 0 ? (
                      <div style={{ fontSize: '12px', color: '#92400e', background: '#fffbeb', padding: '8px 10px', borderRadius: '4px', border: '1px solid #fde68a' }}>
                        <FontAwesomeIcon icon={faTriangleExclamation} style={{ marginRight: '6px' }} />
                        No automatic move or 1-for-1 swap found without violating availability, capacity, or avoid rules.
                      </div>
                    ) : (
                      <div style={{ display: 'flex', flexDirection: 'column', gap: '8px' }}>
                        {c.proposals.map((p, idx) => {
                          const key = `${c.conflict_id}_${idx}`;
                          const isApplying = applyingKey === key;
                          const btnLabel =
                            p.type === 'swap'
                              ? 'Apply Swap'
                              : p.type === 'assign'
                                ? 'Add to Team'
                                : 'Apply Move';
                          const btnIcon =
                            p.type === 'swap'
                              ? faRightLeft
                              : p.type === 'assign'
                                ? faPlus
                                : faArrowRight;

                          return (
                            <div
                              key={key}
                              style={{
                                display: 'flex',
                                justifyContent: 'space-between',
                                alignItems: 'center',
                                gap: '12px',
                                padding: '8px 10px',
                                background: idx === 0 ? '#f8fafc' : '#ffffff',
                                border: `1px solid ${idx === 0 ? '#93c5fd' : '#e2e8f0'}`,
                                borderRadius: '5px',
                              }}
                            >
                              <div style={{ flex: 1, minWidth: 0 }}>
                                <div style={{ fontSize: '12.5px', fontWeight: 600, color: '#0f172a', marginBottom: '4px' }}>
                                  {idx === 0 && (
                                    <span
                                      style={{
                                        display: 'inline-block',
                                        marginRight: '6px',
                                        padding: '0 5px',
                                        fontSize: '10px',
                                        borderRadius: '3px',
                                        background: '#dbeafe',
                                        color: '#1e40af',
                                      }}
                                    >
                                      Recommended
                                    </span>
                                  )}
                                  {p.summary}
                                </div>
                                <div style={{ display: 'flex', flexWrap: 'wrap', gap: '4px' }}>
                                  {p.positives.map((pos, pi) => (
                                    <span
                                      key={`pos_${pi}`}
                                      style={{
                                        fontSize: '10.5px',
                                        padding: '1px 6px',
                                        borderRadius: '999px',
                                        background: '#dcfce7',
                                        color: '#166534',
                                      }}
                                    >
                                      ✓ {pos}
                                    </span>
                                  ))}
                                  {p.warnings.map((w, wi) => (
                                    <span
                                      key={`warn_${wi}`}
                                      style={{
                                        fontSize: '10.5px',
                                        padding: '1px 6px',
                                        borderRadius: '999px',
                                        background: '#fef3c7',
                                        color: '#92400e',
                                      }}
                                    >
                                      ⚠ {w}
                                    </span>
                                  ))}
                                </div>
                                {p.impact && (
                                  <div
                                    style={{
                                      marginTop: '6px',
                                      paddingTop: '6px',
                                      borderTop: '1px dashed #e2e8f0',
                                      fontSize: '11px',
                                      color: '#334155',
                                      display: 'flex',
                                      flexDirection: 'column',
                                      gap: '4px',
                                    }}
                                  >
                                    {(() => {
                                      const renderImpactRow = (imp: ExplorerImpactDetail, roleLabel: string) => {
                                        const unitList = Object.entries(imp.target_team_units || {})
                                          .map(([u, count]) => `${u} (${count})`)
                                          .join(', ');
                                        return (
                                          <div style={{ lineHeight: 1.4 }}>
                                            <div>
                                              <strong>{roleLabel} {imp.name}</strong>{' '}
                                              <span style={{ color: '#64748b' }}>({imp.unit_name})</span>
                                              {unitList && (
                                                <span style={{ color: '#475569' }}>
                                                  {' '}· Dest. units: <em>{unitList}</em>
                                                </span>
                                              )}
                                            </div>
                                            <div style={{ display: 'flex', flexWrap: 'wrap', gap: '8px', marginTop: '2px' }}>
                                              <span>
                                                <strong>Matches:</strong>{' '}
                                                {imp.wishlist_matched.length > 0 ? (
                                                  <span style={{ color: '#166534' }}>
                                                    Wishlist: {imp.wishlist_matched.join(', ')}
                                                  </span>
                                                ) : null}
                                                {imp.wishlist_matched.length > 0 && imp.unit_mates_matched.length > 0 ? ' · ' : null}
                                                {imp.unit_mates_matched.length > 0 ? (
                                                  <span style={{ color: '#1e40af' }}>
                                                    Same unit: {imp.unit_mates_matched.join(', ')}
                                                  </span>
                                                ) : null}
                                                {imp.wishlist_matched.length === 0 && imp.unit_mates_matched.length === 0 ? (
                                                  <span style={{ color: '#64748b' }}>None (new unit on team)</span>
                                                ) : null}
                                              </span>
                                              {(imp.wishlist_left_behind.length > 0 || imp.unit_mates_left_behind.length > 0) && (
                                                <span>
                                                  <strong>Left behind:</strong>{' '}
                                                  {imp.wishlist_left_behind.length > 0 ? (
                                                    <span style={{ color: '#b45309' }}>
                                                      Wishlist: {imp.wishlist_left_behind.join(', ')}
                                                    </span>
                                                  ) : null}
                                                  {imp.wishlist_left_behind.length > 0 && imp.unit_mates_left_behind.length > 0 ? ' · ' : null}
                                                  {imp.unit_mates_left_behind.length > 0 ? (
                                                    <span style={{ color: '#64748b' }}>
                                                      Unit: {imp.unit_mates_left_behind.join(', ')}
                                                    </span>
                                                  ) : null}
                                                </span>
                                              )}
                                            </div>
                                          </div>
                                        );
                                      };

                                      return (
                                        <>
                                          {renderImpactRow(p.impact.explorer_a, p.type === 'swap' ? 'Moving:' : 'Impact:')}
                                          {p.impact.explorer_b && renderImpactRow(p.impact.explorer_b, 'Swap partner:')}
                                        </>
                                      );
                                    })()}
                                  </div>
                                )}
                              </div>
                              <button
                                type="button"
                                className={`button button-small ${idx === 0 ? 'button-primary' : ''}`}
                                disabled={applyingKey !== null}
                                onClick={() => void handleApplyProposal(c, p, idx)}
                              >
                                <FontAwesomeIcon icon={btnIcon} style={{ marginRight: '4px' }} />
                                {isApplying ? 'Applying…' : btnLabel}
                              </button>
                            </div>
                          );
                        })}
                      </div>
                    )}
                  </div>
                );
              })}
            </div>
          )}
        </div>

        <div
          style={{
            display: 'flex',
            justifyContent: 'flex-end',
            padding: '10px 18px',
            borderTop: '1px solid #e2e8f0',
            background: '#f8fafc',
          }}
        >
          <button type="button" className="button" onClick={onClose}>
            Close
          </button>
        </div>
      </div>
    </div>
  );
};
