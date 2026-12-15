import React, { useMemo, useState } from 'react';
import { FontAwesomeIcon } from '@fortawesome/react-fontawesome';
import { faCopy, faXmark } from '@fortawesome/free-solid-svg-icons';
import { formatDateShort } from './cohortTypes';
import { EventWithStage } from './BulkMoveTeamsModal';

export interface BulkCopyTeamsModalProps {
  isOpen: boolean;
  onClose: () => void;
  selectedTeams: any[];
  allEvents: EventWithStage[];
  mergedExplorers: any[];
  scoreEventForExplorers: (
    eventCode: string,
    stage: 'training' | 'practice' | 'qualifier',
    explorersList: any[]
  ) => { availableCount: number; total: number; unavailableNames: string[] };
  rootUrl: string;
  nonce: string;
  onSuccess: (msg: string) => Promise<void>;
}

export const BulkCopyTeamsModal: React.FC<BulkCopyTeamsModalProps> = ({
  isOpen,
  onClose,
  selectedTeams,
  allEvents,
  mergedExplorers,
  scoreEventForExplorers,
  rootUrl,
  nonce,
  onSuccess,
}) => {
  const orderedTargetEvents = useMemo(() => {
    const order: Record<string, number> = { qualifier: 0, training: 1, practice: 2 };
    return [...allEvents].sort((a, b) => {
      const s = (order[a.stage] ?? 9) - (order[b.stage] ?? 9);
      if (s !== 0) return s;
      return String(a.start_date || '').localeCompare(String(b.start_date || ''));
    });
  }, [allEvents]);

  const defaultTargetId = useMemo(() => {
    const firstQualifier = orderedTargetEvents.find((ev) => ev.stage === 'qualifier');
    return String(firstQualifier?.id ?? orderedTargetEvents[0]?.id ?? '');
  }, [orderedTargetEvents]);

  const [targetMode, setTargetMode] = useState<'single' | 'per_team'>('single');
  const [batchTargetEventId, setBatchTargetEventId] = useState<string>(defaultTargetId);
  const [perTeamTargets, setPerTeamTargets] = useState<Record<number, string>>(() => {
    const initial: Record<number, string> = {};
    for (const t of selectedTeams) {
      const tid = Number(t.team_post_id || t.id);
      const fallback = orderedTargetEvents.find((ev) => Number(ev.id) !== Number(t.expedition_id)) || orderedTargetEvents[0];
      initial[tid] = String(fallback?.id ?? '');
    }
    return initial;
  });
  const [submitting, setSubmitting] = useState(false);
  const [errorMsg, setErrorMsg] = useState<string | null>(null);

  if (!isOpen) return null;

  const getTeamTargetId = (tid: number): string => {
    if (targetMode === 'single') return batchTargetEventId;
    return perTeamTargets[tid] || batchTargetEventId;
  };

  const allTeamsHaveTarget =
    selectedTeams.length > 0 &&
    selectedTeams.every((t) => Number(getTeamTargetId(Number(t.team_post_id || t.id))) > 0);

  const handleConfirm = async () => {
    if (!allTeamsHaveTarget) return;
    setSubmitting(true);
    setErrorMsg(null);
    try {
      const items = selectedTeams.map((t) => {
        const tid = Number(t.team_post_id || t.id);
        return {
          source_team_id: tid,
          target_expedition_id: Number(getTeamTargetId(tid)),
        };
      });

      const res = await fetch(`${rootUrl}/teams/bulk-copy`, {
        method: 'POST',
        headers: { 'Content-Type': 'application/json', 'X-WP-Nonce': nonce },
        body: JSON.stringify({ items }),
      });
      const data = await res.json();
      if (!res.ok) {
        throw new Error(data?.message || 'Failed to bulk copy teams.');
      }

      const createdCount = Number(data?.created_count ?? items.length);
      const copiedMembers = Number(data?.total_members_copied ?? 0);
      const failedCount = Number(data?.failed_count ?? 0);
      if (createdCount === 0 && failedCount > 0) {
        throw new Error(data?.failed?.[0]?.message || 'No teams could be copied.');
      }

      const msg = `Copied ${createdCount} team${createdCount === 1 ? '' : 's'} (${copiedMembers} member${
        copiedMembers === 1 ? '' : 's'
      } as Draft).${failedCount > 0 ? ` ${failedCount} failed.` : ''}`;
      await onSuccess(msg);
      onClose();
    } catch (err: any) {
      setErrorMsg(err?.message || 'Failed to bulk copy teams.');
    } finally {
      setSubmitting(false);
    }
  };

  return (
    <div
      className="ems-modal-backdrop"
      role="dialog"
      aria-modal="true"
      aria-labelledby="ems-bulk-copy-title"
    >
      <div className="ems-modal-card ems-bulk-modal">
        <div className="ems-modal-header">
          <h2 id="ems-bulk-copy-title" className="ems-m-0" style={{ fontSize: '16px' }}>
            <FontAwesomeIcon icon={faCopy} /> Bulk Copy Teams ({selectedTeams.length})
          </h2>
          <button type="button" className="button-link" onClick={onClose} aria-label="Close bulk copy modal">
            <FontAwesomeIcon icon={faXmark} />
          </button>
        </div>

        <div className="ems-modal-body" style={{ display: 'flex', flexDirection: 'column', gap: '12px' }}>
          {errorMsg && (
            <div className="notice notice-error ems-m-0">
              <p>{errorMsg}</p>
            </div>
          )}

          <div
            style={{
              fontSize: '12.5px',
              color: '#1e40af',
              background: '#eff6ff',
              border: '1px solid #bfdbfe',
              borderRadius: '6px',
              padding: '8px 10px',
            }}
          >
            All copied teams and members will be created strictly with <strong>Draft</strong> status. No offer emails will be sent.
          </div>

          <div className="ems-btn-group" role="group" aria-label="Bulk copy target mode">
            <button
              type="button"
              className={`button button-small ${targetMode === 'single' ? 'button-primary' : ''}`}
              aria-pressed={targetMode === 'single'}
              onClick={() => setTargetMode('single')}
            >
              Single Target Event
            </button>
            <button
              type="button"
              className={`button button-small ${targetMode === 'per_team' ? 'button-primary' : ''}`}
              aria-pressed={targetMode === 'per_team'}
              onClick={() => setTargetMode('per_team')}
            >
              Per-Team Target Event
            </button>
          </div>

          {targetMode === 'single' && (
            <div>
              <label htmlFor="ems-bulk-copy-batch-target" style={{ display: 'block', fontSize: '12.5px', fontWeight: 600, marginBottom: '4px' }}>
                Target Expedition Event for All Selected Teams
              </label>
              <select
                id="ems-bulk-copy-batch-target"
                className="ems-select"
                style={{ width: '100%' }}
                value={batchTargetEventId}
                onChange={(e) => setBatchTargetEventId(e.target.value)}
              >
                <option value="">Select target event…</option>
                {orderedTargetEvents.map((ev) => {
                  const stageTag = ev.stage === 'training' ? 'Training' : ev.stage === 'practice' ? 'Practice' : 'Qualifier';
                  return (
                    <option key={`${ev.stage}_${ev.id}`} value={String(ev.id)}>
                      [{stageTag}] {ev.event_code} — {ev.title} ({formatDateShort(ev.start_date)})
                    </option>
                  );
                })}
              </select>
            </div>
          )}

          <div className="ems-bulk-preview-list">
            {selectedTeams.map((team) => {
              const tid = Number(team.team_post_id || team.id);
              const members = team.members || [];
              const chosenId = getTeamTargetId(tid);
              const chosenEv = orderedTargetEvents.find((ev) => String(ev.id) === String(chosenId)) || null;
              const poolMembers = members
                .map((m: any) => mergedExplorers.find((ex) => ex.expedition_signup_id === m.expedition_signup_id))
                .filter(Boolean);
              const score =
                chosenEv && chosenEv.stage !== 'training' && poolMembers.length > 0
                  ? scoreEventForExplorers(chosenEv.event_code, chosenEv.stage, poolMembers)
                  : null;

              return (
                <div key={tid} className="ems-bulk-preview-row">
                  <div style={{ display: 'flex', justifyContent: 'space-between', alignItems: 'center', gap: '8px', flexWrap: 'wrap' }}>
                    <span>
                      <strong>{team.name}</strong>{' '}
                      <span className="ems-meta-text">({members.length} members → Draft)</span>
                    </span>
                    {targetMode === 'per_team' ? (
                      <select
                        aria-label={`Target event for copying ${team.name}`}
                        className="ems-select ems-select-sm"
                        value={chosenId}
                        onChange={(e) =>
                          setPerTeamTargets((prev) => ({ ...prev, [tid]: e.target.value }))
                        }
                      >
                        <option value="">Select target…</option>
                        {orderedTargetEvents.map((ev) => {
                          const stageTag = ev.stage === 'training' ? 'Training' : ev.stage === 'practice' ? 'Practice' : 'Qualifier';
                          return (
                            <option key={`${ev.stage}_${ev.id}`} value={String(ev.id)}>
                              [{stageTag}] {ev.event_code} ({formatDateShort(ev.start_date)})
                            </option>
                          );
                        })}
                      </select>
                    ) : (
                      <span className="ems-meta-text" style={{ fontSize: '12px' }}>
                        → {chosenEv ? `${chosenEv.event_code} (${formatDateShort(chosenEv.start_date)})` : 'No target'}
                      </span>
                    )}
                  </div>
                  {score && score.unavailableNames.length > 0 && (
                    <div style={{ fontSize: '11.5px', color: '#92400e', marginTop: '3px' }}>
                      Date conflict for {chosenEv?.event_code}: {score.unavailableNames.join(', ')}
                    </div>
                  )}
                </div>
              );
            })}
          </div>
        </div>

        <div className="ems-modal-footer">
          <button type="button" className="button" onClick={onClose} disabled={submitting}>
            Cancel
          </button>
          <button
            type="button"
            className="button button-primary"
            disabled={submitting || !allTeamsHaveTarget || orderedTargetEvents.length === 0}
            onClick={() => void handleConfirm()}
          >
            {submitting
              ? 'Copying…'
              : `Copy ${selectedTeams.length} Team${selectedTeams.length === 1 ? '' : 's'} as Draft`}
          </button>
        </div>
      </div>
    </div>
  );
};
