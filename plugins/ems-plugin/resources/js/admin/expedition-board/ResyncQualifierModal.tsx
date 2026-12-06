import React, { useEffect, useMemo, useState } from 'react';
import { FontAwesomeIcon } from '@fortawesome/react-fontawesome';
import {
  faArrowRight,
  faCheck,
  faPlus,
  faRightLeft,
  faTriangleExclamation,
  faXmark,
} from '@fortawesome/free-solid-svg-icons';
import { MatrixExplorer } from './cohortTypes';

export interface ResyncActionItem {
  id: string;
  type: 'move' | 'assign';
  expedition_signup_id: number;
  scout_id: number;
  explorerName: string;
  unitName: string;
  practiceTeamId: number;
  practiceTeamName: string;
  fromTeamId: number | null;
  fromTeamName: string | null;
  fromEventCode: string | null;
  toTeamId: number;
  toTeamName: string;
  toEventCode: string;
  isAvailable: boolean;
  willReNotify: boolean;
  awardLevel: string;
}

export interface QualifierResyncPlan {
  actions: ResyncActionItem[];
  unpairedPracticeTeams: Array<{ id: number; name: string; eventCode: string; memberCount: number }>;
}

const LEVEL_ORDER = ['bronze', 'silver', 'gold', 'other'];

function resolveLevel(team: any): string {
  const raw = String(team.dofe_level || team.level || '').toLowerCase().trim();
  if (raw === 'bronze' || raw === 'silver' || raw === 'gold') return raw;
  return 'other';
}

function getMemberKey(m: any): string {
  const signupId = Number(m.expedition_signup_id || 0);
  if (signupId > 0) return `s:${signupId}`;
  const scoutId = Number(m.scout_id || 0);
  return scoutId > 0 ? `sc:${scoutId}` : '';
}

export function computeQualifierResyncPlan(
  cohorts: any[],
  qualifierExplorers: MatrixExplorer[]
): QualifierResyncPlan {
  const qualAvailByKey = new Map<string, string[]>();
  for (const ex of qualifierExplorers) {
    const avail = (ex.available_events || []).map((c) => String(c).trim().toUpperCase()).filter(Boolean);
    if (Number(ex.expedition_signup_id || 0) > 0) {
      qualAvailByKey.set(`s:${Number(ex.expedition_signup_id)}`, avail);
    }
    if (Number(ex.scout_id || 0) > 0) {
      qualAvailByKey.set(`sc:${Number(ex.scout_id)}`, avail);
    }
  }

  // Map every explorer's current Qualifier team placement
  const currentQualByMember = new Map<string, { team: any; member: any }>();
  for (const t of cohorts) {
    if (t.stage !== 'qualifier') continue;
    for (const m of t.members || []) {
      const key = getMemberKey(m);
      if (key) {
        currentQualByMember.set(key, { team: t, member: m });
      }
    }
  }

  // Group teams by award level and pair Practice <-> Qualifier greedily by highest overlap
  const teamsByLevel = new Map<string, any[]>();
  for (const lvl of LEVEL_ORDER) teamsByLevel.set(lvl, []);
  for (const t of cohorts) {
    const lvl = resolveLevel(t);
    teamsByLevel.get(lvl)!.push(t);
  }

  const actions: ResyncActionItem[] = [];
  const unpairedPracticeTeams: QualifierResyncPlan['unpairedPracticeTeams'] = [];

  for (const lvl of LEVEL_ORDER) {
    const levelTeams = teamsByLevel.get(lvl) || [];
    const practiceList = levelTeams.filter((t) => t.stage === 'practice');
    const qualifierList = levelTeams.filter((t) => t.stage === 'qualifier');
    const usedQualIds = new Set<number>();

    for (const pTeam of practiceList) {
      const pTeamId = Number(pTeam.team_post_id || pTeam.id);
      const pKeys = new Set<string>(
        (pTeam.members || []).map((m: any) => getMemberKey(m)).filter(Boolean)
      );

      let bestQ: any | null = null;
      let bestOverlap = 0;
      for (const qTeam of qualifierList) {
        const qId = Number(qTeam.team_post_id || qTeam.id);
        if (usedQualIds.has(qId)) continue;
        const overlap = (qTeam.members || []).filter((m: any) => pKeys.has(getMemberKey(m))).length;
        if (overlap > bestOverlap) {
          bestOverlap = overlap;
          bestQ = qTeam;
        }
      }

      if (!bestQ || bestOverlap === 0) {
        unpairedPracticeTeams.push({
          id: pTeamId,
          name: String(pTeam.name || `Team #${pTeamId}`),
          eventCode: String(pTeam.expedition_code || ''),
          memberCount: (pTeam.members || []).length,
        });
        continue;
      }

      const qTeamId = Number(bestQ.team_post_id || bestQ.id);
      usedQualIds.add(qTeamId);
      const qEventCode = String(bestQ.expedition_code || '').trim().toUpperCase();
      const qKeys = new Set<string>(
        (bestQ.members || []).map((m: any) => getMemberKey(m)).filter(Boolean)
      );

      for (const m of pTeam.members || []) {
        const key = getMemberKey(m);
        if (!key || qKeys.has(key)) continue;

        const currentQ = currentQualByMember.get(key);
        const signupId = Number(m.expedition_signup_id || 0);
        const scoutId = Number(m.scout_id || 0);
        const explorerName = `${m.first_name || ''} ${m.last_name || ''}`.trim() || `Explorer #${signupId || scoutId}`;
        const availCodes = qualAvailByKey.get(key) || [];
        const isAvailable = availCodes.length === 0 || (qEventCode !== '' && availCodes.includes(qEventCode));

        if (currentQ) {
          const fromTeamId = Number(currentQ.team.team_post_id || currentQ.team.id);
          const notif = String(currentQ.member?.notification_status || 'draft').toLowerCase();
          actions.push({
            id: `move_${fromTeamId}_${qTeamId}_${signupId || scoutId}`,
            type: 'move',
            expedition_signup_id: signupId,
            scout_id: scoutId,
            explorerName,
            unitName: String(m.unit_name || ''),
            practiceTeamId: pTeamId,
            practiceTeamName: String(pTeam.name || ''),
            fromTeamId,
            fromTeamName: String(currentQ.team.name || `Team #${fromTeamId}`),
            fromEventCode: String(currentQ.team.expedition_code || ''),
            toTeamId: qTeamId,
            toTeamName: String(bestQ.name || `Team #${qTeamId}`),
            toEventCode: qEventCode,
            isAvailable,
            willReNotify: notif === 'notified' || notif === 're_notify_needed',
            awardLevel: lvl,
          });
        } else {
          actions.push({
            id: `assign_${qTeamId}_${signupId || scoutId}`,
            type: 'assign',
            expedition_signup_id: signupId,
            scout_id: scoutId,
            explorerName,
            unitName: String(m.unit_name || ''),
            practiceTeamId: pTeamId,
            practiceTeamName: String(pTeam.name || ''),
            fromTeamId: null,
            fromTeamName: null,
            fromEventCode: null,
            toTeamId: qTeamId,
            toTeamName: String(bestQ.name || `Team #${qTeamId}`),
            toEventCode: qEventCode,
            isAvailable,
            willReNotify: false,
            awardLevel: lvl,
          });
        }
      }
    }
  }

  actions.sort((a, b) => a.explorerName.localeCompare(b.explorerName));

  return { actions, unpairedPracticeTeams };
}

export interface ResyncQualifierModalProps {
  isOpen: boolean;
  onClose: () => void;
  cohorts: any[];
  qualifierExplorers: MatrixExplorer[];
  rootUrl: string;
  nonce: string;
  onSynced: () => Promise<void> | void;
  onFeedback?: (fb: { ok: boolean; msg: string } | null) => void;
}

export const ResyncQualifierModal: React.FC<ResyncQualifierModalProps> = ({
  isOpen,
  onClose,
  cohorts,
  qualifierExplorers,
  rootUrl,
  nonce,
  onSynced,
  onFeedback,
}) => {
  const plan = useMemo(
    () => (isOpen ? computeQualifierResyncPlan(cohorts, qualifierExplorers) : { actions: [], unpairedPracticeTeams: [] }),
    [isOpen, cohorts, qualifierExplorers]
  );

  const [selectedIds, setSelectedIds] = useState<Set<string>>(new Set());
  const [applying, setApplying] = useState(false);
  const [error, setError] = useState<string | null>(null);

  useEffect(() => {
    if (!isOpen) return;
    setError(null);
    setSelectedIds(new Set(plan.actions.filter((a) => a.isAvailable).map((a) => a.id)));
  }, [isOpen, plan.actions]);

  if (!isOpen) return null;

  const toggleAction = (id: string) => {
    setSelectedIds((prev) => {
      const next = new Set(prev);
      if (next.has(id)) next.delete(id);
      else next.add(id);
      return next;
    });
  };

  const selectedActions = plan.actions.filter((a) => selectedIds.has(a.id));
  const availableCount = plan.actions.filter((a) => a.isAvailable).length;
  const unavailableCount = plan.actions.length - availableCount;

  const groupedByTarget = new Map<number, { toTeamName: string; toEventCode: string; practiceTeamName: string; items: ResyncActionItem[] }>();
  for (const act of plan.actions) {
    const existing = groupedByTarget.get(act.toTeamId);
    if (existing) {
      existing.items.push(act);
    } else {
      groupedByTarget.set(act.toTeamId, {
        toTeamName: act.toTeamName,
        toEventCode: act.toEventCode,
        practiceTeamName: act.practiceTeamName,
        items: [act],
      });
    }
  }

  const handleApply = async () => {
    if (selectedActions.length === 0) return;
    setApplying(true);
    setError(null);
    try {
      const payload = selectedActions.map((a) => ({
        type: a.type,
        from_team_id: a.fromTeamId ?? undefined,
        to_team_id: a.toTeamId,
        expedition_signup_id: a.expedition_signup_id,
        scout_id: a.scout_id,
      }));
      const res = await fetch(`${rootUrl}/teams/resync-qualifier`, {
        method: 'POST',
        headers: { 'Content-Type': 'application/json', 'X-WP-Nonce': nonce },
        body: JSON.stringify({ actions: payload }),
      });
      const data = await res.json().catch(() => ({}));
      if (!res.ok || (data && data.code && data.message)) {
        throw new Error(data?.message || `Failed to sync Qualifier teams (HTTP ${res.status})`);
      }

      const reNotifyNote =
        data?.re_notify_count > 0
          ? ` (${data.re_notify_count} marked for re-notification)`
          : '';
      const msg = `Synced ${data?.applied_count ?? selectedActions.length} Qualifier member change(s)${reNotifyNote}.`;
      if (onFeedback) {
        onFeedback({ ok: true, msg });
      }
      await Promise.resolve(onSynced());
      onClose();
    } catch (err) {
      setError(err instanceof Error ? err.message : 'Failed to sync Qualifier teams.');
    } finally {
      setApplying(false);
    }
  };

  return (
    <div className="ems-modal-backdrop" role="dialog" aria-modal="true" aria-label="Sync Qualifier Teams to Practice">
      <div
        className="ems-modal-card ems-overview-card"
        style={{
          maxWidth: '780px',
          maxHeight: '88vh',
          display: 'flex',
          flexDirection: 'column',
          padding: '20px 24px',
          borderRadius: '8px',
          boxSizing: 'border-box',
        }}
      >
        <div className="ems-modal-header" style={{ display: 'flex', justifyContent: 'space-between', alignItems: 'center', marginBottom: '12px' }}>
          <div>
            <h3 style={{ margin: 0, display: 'flex', alignItems: 'center', gap: '8px' }}>
              <FontAwesomeIcon icon={faRightLeft} /> Sync Qualifiers to Practice
            </h3>
            <p className="ems-meta-text" style={{ margin: '4px 0 0' }}>
              Review proposed Qualifier moves and additions needed to match your current Practice teams.
            </p>
          </div>
          <button type="button" className="button button-small" onClick={onClose} aria-label="Close">
            <FontAwesomeIcon icon={faXmark} />
          </button>
        </div>

        {error && (
          <div className="notice notice-error ems-mb-12">
            <p>{error}</p>
          </div>
        )}

        <div style={{ overflowY: 'auto', flex: 1, paddingRight: '4px' }}>
          {plan.actions.length === 0 ? (
            <div style={{ padding: '20px', textAlign: 'center', background: '#f0fdf4', borderRadius: '8px', color: '#166534' }}>
              <FontAwesomeIcon icon={faCheck} /> All paired Qualifier teams are already in sync with Practice.
            </div>
          ) : (
            <>
              <div
                style={{
                  display: 'flex',
                  justifyContent: 'space-between',
                  alignItems: 'center',
                  flexWrap: 'wrap',
                  gap: '8px',
                  padding: '8px 12px',
                  background: '#f8fafc',
                  borderRadius: '6px',
                  marginBottom: '12px',
                  fontSize: '12.5px',
                }}
              >
                <span>
                  <strong>{plan.actions.length}</strong> change{plan.actions.length === 1 ? '' : 's'} proposed
                  {unavailableCount > 0 && (
                    <span style={{ color: '#92400e', marginLeft: '8px' }}>
                      ({unavailableCount} unavailable for target Qualifier date — unchecked by default)
                    </span>
                  )}
                </span>
                <div style={{ display: 'flex', gap: '6px' }}>
                  <button
                    type="button"
                    className="button button-small"
                    onClick={() => setSelectedIds(new Set(plan.actions.filter((a) => a.isAvailable).map((a) => a.id)))}
                  >
                    Select Available ({availableCount})
                  </button>
                  <button
                    type="button"
                    className="button button-small"
                    onClick={() => setSelectedIds(new Set(plan.actions.map((a) => a.id)))}
                  >
                    Select All ({plan.actions.length})
                  </button>
                  <button
                    type="button"
                    className="button button-small"
                    onClick={() => setSelectedIds(new Set())}
                  >
                    Clear
                  </button>
                </div>
              </div>

              <div style={{ display: 'flex', flexDirection: 'column', gap: '12px' }}>
                {Array.from(groupedByTarget.entries()).map(([toTeamId, group]) => (
                  <div
                    key={toTeamId}
                    style={{ border: '1px solid #e2e8f0', borderRadius: '8px', padding: '10px 12px', background: '#fff' }}
                  >
                    <div style={{ fontSize: '13px', fontWeight: 700, marginBottom: '8px', display: 'flex', justifyContent: 'space-between', flexWrap: 'wrap', gap: '6px' }}>
                      <span>
                        Target Qualifier: {group.toTeamName} {group.toEventCode ? `(${group.toEventCode})` : ''}
                      </span>
                      <span style={{ fontSize: '12px', fontWeight: 500, color: '#64748b' }}>
                        Matching Practice: {group.practiceTeamName}
                      </span>
                    </div>

                    <div style={{ display: 'flex', flexDirection: 'column', gap: '6px' }}>
                      {group.items.map((item) => {
                        const checked = selectedIds.has(item.id);
                        return (
                          <label
                            key={item.id}
                            style={{
                              display: 'flex',
                              alignItems: 'center',
                              justifyContent: 'space-between',
                              gap: '10px',
                              padding: '6px 8px',
                              borderRadius: '6px',
                              background: checked ? '#f0f9ff' : '#f8fafc',
                              cursor: 'pointer',
                              fontSize: '12.5px',
                            }}
                          >
                            <span style={{ display: 'flex', alignItems: 'center', gap: '8px', flexWrap: 'wrap' }}>
                              <input
                                type="checkbox"
                                checked={checked}
                                onChange={() => toggleAction(item.id)}
                              />
                              <strong>{item.explorerName}</strong>
                              {item.unitName && <span className="ems-meta-text">({item.unitName})</span>}
                              {item.type === 'move' ? (
                                <span style={{ display: 'inline-flex', alignItems: 'center', gap: '4px', color: '#1e40af' }}>
                                  <span>{item.fromTeamName}</span>
                                  <FontAwesomeIcon icon={faArrowRight} />
                                  <span>{item.toTeamName}</span>
                                </span>
                              ) : (
                                <span style={{ display: 'inline-flex', alignItems: 'center', gap: '4px', color: '#047857' }}>
                                  <FontAwesomeIcon icon={faPlus} />
                                  <span>Add to {item.toTeamName}</span>
                                </span>
                              )}
                            </span>
                            <span style={{ display: 'inline-flex', alignItems: 'center', gap: '6px', flexShrink: 0 }}>
                              {!item.isAvailable && (
                                <span
                                  style={{
                                    background: '#fef3c7',
                                    color: '#92400e',
                                    padding: '2px 6px',
                                    borderRadius: '4px',
                                    fontSize: '11px',
                                    fontWeight: 600,
                                  }}
                                >
                                  <FontAwesomeIcon icon={faTriangleExclamation} /> Unavailable ({item.toEventCode})
                                </span>
                              )}
                              {item.willReNotify && (
                                <span
                                  style={{
                                    background: '#ede9fe',
                                    color: '#5b21b6',
                                    padding: '2px 6px',
                                    borderRadius: '4px',
                                    fontSize: '11px',
                                  }}
                                >
                                  Re-notify
                                </span>
                              )}
                            </span>
                          </label>
                        );
                      })}
                    </div>
                  </div>
                ))}
              </div>
            </>
          )}

          {plan.unpairedPracticeTeams.length > 0 && (
            <div style={{ marginTop: '12px', padding: '8px 12px', background: '#f8fafc', borderRadius: '6px', fontSize: '12px', color: '#475569' }}>
              <strong>Unpaired Practice teams</strong> (not synced automatically — use <em>Copy to Qualifier…</em> if needed):{' '}
              {plan.unpairedPracticeTeams.map((t) => t.name).join(', ')}
            </div>
          )}
        </div>

        <div style={{ display: 'flex', justifyContent: 'flex-end', gap: '8px', marginTop: '14px', paddingTop: '10px', borderTop: '1px solid #e2e8f0' }}>
          <button type="button" className="button" onClick={onClose} disabled={applying}>
            Cancel
          </button>
          <button
            type="button"
            className="button button-primary"
            disabled={applying || selectedActions.length === 0}
            onClick={handleApply}
          >
            {applying ? 'Applying…' : `Apply Selected Moves (${selectedActions.length})`}
          </button>
        </div>
      </div>
    </div>
  );
};

export default ResyncQualifierModal;
