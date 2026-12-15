import React, { useMemo, useState } from 'react';
import { FontAwesomeIcon } from '@fortawesome/react-fontawesome';
import { faRightLeft, faTriangleExclamation, faXmark } from '@fortawesome/free-solid-svg-icons';
import { MatrixEvent, formatDateShort } from './cohortTypes';

export type EventWithStage = MatrixEvent & { stage: 'training' | 'practice' | 'qualifier' };

export interface BulkMoveTeamsModalProps {
  isOpen: boolean;
  onClose: () => void;
  selectedTeams: any[];
  allEvents: EventWithStage[];
  allTeams: any[];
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

function normalizeStage(raw?: string | null): 'training' | 'practice' | 'qualifier' {
  const s = String(raw || '').trim().toLowerCase();
  if (s === 'training') return 'training';
  if (s === 'qualifier' || s === 'qualifying') return 'qualifier';
  return 'practice';
}

export const BulkMoveTeamsModal: React.FC<BulkMoveTeamsModalProps> = ({
  isOpen,
  onClose,
  selectedTeams,
  allEvents,
  allTeams,
  mergedExplorers,
  scoreEventForExplorers,
  rootUrl,
  nonce,
  onSuccess,
}) => {
  const notifiedTeamIds = useMemo(() => {
    const ids = new Set<number>();
    for (const t of selectedTeams) {
      const tid = Number(t.team_post_id || t.id);
      const hasNotified = (t.members || []).some(
        (m: any) => String(m.notification_status || 'draft').toLowerCase() === 'notified'
      );
      if (hasNotified) ids.add(tid);
    }
    return ids;
  }, [selectedTeams]);

  const draftOnlyTeams = useMemo(
    () => selectedTeams.filter((t) => !notifiedTeamIds.has(Number(t.team_post_id || t.id))),
    [selectedTeams, notifiedTeamIds]
  );

  const [skipNotifiedTeams, setSkipNotifiedTeams] = useState<boolean>(
    () => notifiedTeamIds.size > 0 && draftOnlyTeams.length > 0
  );

  const effectiveTeams = useMemo(
    () => (skipNotifiedTeams ? draftOnlyTeams : selectedTeams),
    [skipNotifiedTeams, draftOnlyTeams, selectedTeams]
  );

  const compatibleEvents = useMemo(() => {
    if (selectedTeams.length === 0) return [];
    const stages = new Set(selectedTeams.map((t) => normalizeStage(t.stage)));
    const sourceEventIds = new Set(selectedTeams.map((t) => Number(t.expedition_id || 0)));
    const levels = new Set(
      selectedTeams
        .map((t) => String(t.dofe_level || '').trim().toLowerCase())
        .filter((l) => l && l !== 'multiple' && l !== 'other')
    );

    return allEvents.filter((ev) => {
      if (stages.size === 1 && !stages.has(ev.stage)) return false;
      if (sourceEventIds.size === 1 && sourceEventIds.has(Number(ev.id))) return false;
      const evLevel = String(ev.level || '').trim().toLowerCase();
      if (levels.size === 1 && evLevel && evLevel !== 'multiple' && !levels.has(evLevel)) {
        return false;
      }
      return true;
    });
  }, [allEvents, selectedTeams]);

  const [targetEventId, setTargetEventId] = useState<string>(() =>
    compatibleEvents[0] ? String(compatibleEvents[0].id) : ''
  );
  const [submitting, setSubmitting] = useState(false);
  const [errorMsg, setErrorMsg] = useState<string | null>(null);

  if (!isOpen) return null;

  const selectedTarget = compatibleEvents.find((ev) => String(ev.id) === targetEventId) || null;

  const existingTeamsOnTarget = selectedTarget
    ? allTeams.filter((t) => Number(t.expedition_id || 0) === Number(selectedTarget.id)).length
    : 0;

  const handleConfirm = async () => {
    if (!targetEventId || effectiveTeams.length === 0) return;
    setSubmitting(true);
    setErrorMsg(null);
    try {
      const teamIds = selectedTeams.map((t) => Number(t.team_post_id || t.id));
      const res = await fetch(`${rootUrl}/teams/bulk-move`, {
        method: 'POST',
        headers: { 'Content-Type': 'application/json', 'X-WP-Nonce': nonce },
        body: JSON.stringify({
          team_ids: teamIds,
          target_event_id: Number(targetEventId),
          draft_only: skipNotifiedTeams,
        }),
      });
      const data = await res.json();
      if (!res.ok) {
        throw new Error(data?.message || 'Failed to bulk move teams.');
      }
      const movedCount = Number(data?.moved_count ?? 0);
      const skippedCount = Number(data?.skipped_count ?? 0);
      const failedCount = Number(data?.failed_count ?? 0);
      if (movedCount === 0 && failedCount > 0) {
        throw new Error(data?.failed?.[0]?.message || 'No teams could be moved.');
      }
      const targetLabel = selectedTarget ? selectedTarget.event_code : `Event #${targetEventId}`;
      const parts = [`Moved ${movedCount} team${movedCount === 1 ? '' : 's'} to ${targetLabel}`];
      if (skippedCount > 0) parts.push(`${skippedCount} notified team${skippedCount === 1 ? '' : 's'} skipped`);
      if (failedCount > 0) parts.push(`${failedCount} failed`);
      await onSuccess(`${parts.join(' · ')}.`);
      onClose();
    } catch (err: any) {
      setErrorMsg(err?.message || 'Failed to bulk move teams.');
    } finally {
      setSubmitting(false);
    }
  };

  return (
    <div
      className="ems-modal-backdrop"
      role="dialog"
      aria-modal="true"
      aria-labelledby="ems-bulk-move-title"
    >
      <div className="ems-modal-card ems-bulk-modal">
        <div className="ems-modal-header">
          <h2 id="ems-bulk-move-title" className="ems-m-0" style={{ fontSize: '16px' }}>
            <FontAwesomeIcon icon={faRightLeft} /> Bulk Move Teams ({selectedTeams.length})
          </h2>
          <button type="button" className="button-link" onClick={onClose} aria-label="Close bulk move modal">
            <FontAwesomeIcon icon={faXmark} />
          </button>
        </div>

        <div className="ems-modal-body" style={{ display: 'flex', flexDirection: 'column', gap: '12px' }}>
          {errorMsg && (
            <div className="notice notice-error ems-m-0">
              <p>{errorMsg}</p>
            </div>
          )}

          {notifiedTeamIds.size > 0 && (
            <div className="ems-bulk-warning-box" role="alert">
              <div style={{ display: 'flex', alignItems: 'flex-start', gap: '8px' }}>
                <FontAwesomeIcon icon={faTriangleExclamation} style={{ color: '#b45309', marginTop: '2px' }} />
                <div style={{ fontSize: '12.5px', color: '#78350f' }}>
                  <strong>
                    {notifiedTeamIds.size} selected team{notifiedTeamIds.size === 1 ? ' has' : 's have'} notified members.
                  </strong>{' '}
                  Moving a notified team marks those members for re-notification.
                  <div style={{ marginTop: '6px' }}>
                    <label style={{ display: 'inline-flex', alignItems: 'center', gap: '6px', cursor: 'pointer', fontWeight: 600 }}>
                      <input
                        type="checkbox"
                        checked={skipNotifiedTeams}
                        onChange={(e) => setSkipNotifiedTeams(e.target.checked)}
                      />
                      Skip teams with notified members (move {draftOnlyTeams.length} draft-only team
                      {draftOnlyTeams.length === 1 ? '' : 's'})
                    </label>
                  </div>
                </div>
              </div>
            </div>
          )}

          <div>
            <label htmlFor="ems-bulk-move-target" style={{ display: 'block', fontSize: '12.5px', fontWeight: 600, marginBottom: '4px' }}>
              Target Expedition Event
            </label>
            {compatibleEvents.length === 0 ? (
              <p className="ems-meta-text ems-m-0">
                No compatible target events found for the selected teams (teams must share stage, level, and transport).
              </p>
            ) : (
              <select
                id="ems-bulk-move-target"
                className="ems-select"
                style={{ width: '100%' }}
                value={targetEventId}
                onChange={(e) => setTargetEventId(e.target.value)}
              >
                {compatibleEvents.map((ev) => (
                  <option key={ev.id} value={String(ev.id)}>
                    {ev.event_code} — {ev.title} ({formatDateShort(ev.start_date)})
                  </option>
                ))}
              </select>
            )}
          </div>

          {selectedTarget && existingTeamsOnTarget > 0 && (
            <div style={{ fontSize: '12px', color: '#475569', background: '#f8fafc', padding: '8px 10px', borderRadius: '6px', border: '1px solid #e2e8f0' }}>
              Capacity note: <strong>{selectedTarget.event_code}</strong> already has{' '}
              <strong>{existingTeamsOnTarget}</strong> team{existingTeamsOnTarget === 1 ? '' : 's'} assigned.
            </div>
          )}

          <div className="ems-bulk-preview-list">
            {selectedTeams.map((team) => {
              const tid = Number(team.team_post_id || team.id);
              const members = team.members || [];
              const isNotified = notifiedTeamIds.has(tid);
              const willSkip = skipNotifiedTeams && isNotified;
              const poolMembers = members
                .map((m: any) => mergedExplorers.find((ex) => ex.expedition_signup_id === m.expedition_signup_id))
                .filter(Boolean);
              const score =
                selectedTarget && selectedTarget.stage !== 'training' && poolMembers.length > 0
                  ? scoreEventForExplorers(selectedTarget.event_code, selectedTarget.stage, poolMembers)
                  : null;
              const sizeWarn = members.length > 0 && (members.length < 4 || members.length > 7);

              return (
                <div
                  key={tid}
                  className={`ems-bulk-preview-row ${willSkip ? 'ems-bulk-preview-row--skipped' : ''}`}
                >
                  <div style={{ display: 'flex', justifyContent: 'space-between', alignItems: 'center', gap: '8px' }}>
                    <span>
                      <strong>{team.name}</strong>{' '}
                      <span className="ems-meta-text">({members.length} members)</span>
                    </span>
                    <span className="ems-badge" style={{ background: willSkip ? '#fef3c7' : '#f1f5f9', color: willSkip ? '#92400e' : '#334155' }}>
                      {willSkip ? 'Skipped (Notified)' : isNotified ? 'Will mark re-notify' : 'Draft-only'}
                    </span>
                  </div>
                  {!willSkip && score && score.unavailableNames.length > 0 && (
                    <div style={{ fontSize: '11.5px', color: '#92400e', marginTop: '3px' }}>
                      Date conflict for {selectedTarget?.event_code}: {score.unavailableNames.join(', ')}
                    </div>
                  )}
                  {!willSkip && sizeWarn && (
                    <div style={{ fontSize: '11.5px', color: '#92400e', marginTop: '2px' }}>
                      Capacity warning: {members.length} members (official range 4–7).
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
            disabled={submitting || !targetEventId || effectiveTeams.length === 0}
            onClick={() => void handleConfirm()}
          >
            {submitting
              ? 'Moving…'
              : `Move ${effectiveTeams.length} Team${effectiveTeams.length === 1 ? '' : 's'}`}
          </button>
        </div>
      </div>
    </div>
  );
};
