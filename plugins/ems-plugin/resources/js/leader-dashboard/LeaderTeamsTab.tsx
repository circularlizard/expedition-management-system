import React, { useCallback, useEffect, useMemo, useState } from 'react';
import { FontAwesomeIcon } from '@fortawesome/react-fontawesome';
import {
  faPersonHiking,
  faBicycle,
  faWater,
  faCalendarDays,
  faLink,
} from '@fortawesome/free-solid-svg-icons';

export interface LeaderTeamMember {
  explorer_name: string;
  unit_name: string;
  membership: 'both' | 'practice_only' | 'qualifier_only' | string;
  is_own_scope: boolean;
  practice_unavailable?: boolean;
  qualifier_unavailable?: boolean;
  practice_alt_codes?: string[];
  qualifier_alt_codes?: string[];
}

export interface LeaderTeamHeader {
  team_post_id: number;
  name: string;
  expedition_code: string;
  expedition_title?: string;
  start_date?: string;
  date_label: string;
  stage: 'practice' | 'qualifier' | string;
  dofe_level: string;
  member_count: number;
  size_ok: boolean;
}

export interface LeaderTeamPair {
  practice: LeaderTeamHeader | null;
  qualifier: LeaderTeamHeader | null;
  split_count: number;
  unified_members: LeaderTeamMember[];
}

export interface AvailableScopes {
  levels: string[];
  transports: string[];
  by_level: Record<string, string[]>;
}

export interface LeaderTeamsResponse {
  visibility: 'hidden' | 'review' | 'confirmed' | 'unavailable' | string;
  is_admin?: boolean;
  scope_labels: string[];
  is_all_units: boolean;
  available_scopes?: AvailableScopes;
  events_legend: Array<{ event_code: string; stage: string; date_label: string }>;
  paired_rows: LeaderTeamPair[];
  unpaired_qualifiers: LeaderTeamPair[];
}

export interface LeaderTeamsTabProps {
  rootUrl: string;
  nonce: string;
}

interface TeamCardData {
  header: LeaderTeamHeader;
  members: Array<{
    explorer_name: string;
    unit_name: string;
    is_own_scope: boolean;
    is_unavailable: boolean;
    no_planned_event?: boolean;
  }>;
}

type AwardLevel = 'bronze' | 'silver' | 'gold' | 'other';

const AWARD_LEVEL_ORDER: AwardLevel[] = ['bronze', 'silver', 'gold', 'other'];

const AWARD_LEVEL_LABELS: Record<AwardLevel, string> = {
  bronze: 'Bronze',
  silver: 'Silver',
  gold: 'Gold',
  other: 'Other',
};

const AWARD_LEVEL_STYLES: Record<AwardLevel, { borderTop: string; titleColor: string }> = {
  bronze: { borderTop: '#ba8748', titleColor: '#935a13' },
  silver: { borderTop: '#64748b', titleColor: '#475569' },
  gold: { borderTop: '#b4975a', titleColor: '#854d0e' },
  other: { borderTop: '#cbd5e1', titleColor: '#0f172a' },
};

function normalizeAwardLevel(raw?: string | null): AwardLevel {
  const v = String(raw || '').trim().toLowerCase();
  if (v === 'bronze' || v === 'silver' || v === 'gold') return v;
  return 'other';
}

const LEVELS = [
  { key: 'all', label: 'All Levels' },
  { key: 'bronze', label: 'Bronze' },
  { key: 'silver', label: 'Silver' },
  { key: 'gold', label: 'Gold' },
];

const TRANSPORTS = [
  { key: 'hillwalking', label: 'Hillwalking', icon: faPersonHiking },
  { key: 'biking', label: 'Biking', icon: faBicycle },
  { key: 'paddling', label: 'Paddling', icon: faWater },
];

export const LeaderTeamsTab: React.FC<LeaderTeamsTabProps> = ({ rootUrl, nonce }) => {
  const [level, setLevel] = useState<string>('all');
  const [transport, setTransport] = useState<string>('hillwalking');
  const [viewMode, setViewMode] = useState<'by_event' | 'matched'>('by_event');
  const [loading, setLoading] = useState<boolean>(true);
  const [error, setError] = useState<string | null>(null);
  const [data, setData] = useState<LeaderTeamsResponse | null>(null);
  const [availableScopes, setAvailableScopes] = useState<AvailableScopes | null>(null);

  const fetchTeams = useCallback(async () => {
    setLoading(true);
    setError(null);
    try {
      const params = new URLSearchParams({
        dofe_level: level,
        transport_mode: transport,
      });
      const res = await fetch(`${rootUrl}/leader-dashboard/teams?${params.toString()}`, {
        headers: { 'X-WP-Nonce': nonce },
      });
      const json = await res.json().catch(() => ({}));
      if (!res.ok || (json && json.code && json.message)) {
        throw new Error(json?.message || `Failed to load teams (HTTP ${res.status})`);
      }
      const typed = json as LeaderTeamsResponse;
      setData(typed);
      if (typed.available_scopes && typed.available_scopes.levels.length > 0) {
        setAvailableScopes(typed.available_scopes);
      }
    } catch (err) {
      setError(err instanceof Error ? err.message : 'Failed to load teams.');
    } finally {
      setLoading(false);
    }
  }, [rootUrl, nonce, level, transport]);

  useEffect(() => {
    void fetchTeams();
  }, [fetchTeams]);

  const scheduledLevels = availableScopes?.levels ?? [];
  const visibleLevels =
    scheduledLevels.length > 0
      ? [
          ...(scheduledLevels.length > 1 ? [{ key: 'all', label: 'All Levels' }] : []),
          ...LEVELS.filter((l) => l.key !== 'all' && scheduledLevels.includes(l.key)),
        ]
      : LEVELS;

  const scheduledTransportsForLevel =
    availableScopes && availableScopes.transports.length > 0
      ? level !== 'all' && availableScopes.by_level[level]?.length
        ? availableScopes.by_level[level]
        : availableScopes.transports
      : [];

  const visibleTransports =
    scheduledTransportsForLevel.length > 0
      ? TRANSPORTS.filter((t) => scheduledTransportsForLevel.includes(t.key))
      : TRANSPORTS;

  useEffect(() => {
    if (scheduledLevels.length === 1 && level === 'all') {
      setLevel(scheduledLevels[0]);
    } else if (level !== 'all' && scheduledLevels.length > 0 && !scheduledLevels.includes(level)) {
      setLevel(scheduledLevels.length > 1 ? 'all' : scheduledLevels[0]);
    }
  }, [scheduledLevels, level]);

  useEffect(() => {
    if (scheduledTransportsForLevel.length > 0 && !scheduledTransportsForLevel.includes(transport)) {
      setTransport(scheduledTransportsForLevel[0]);
    }
  }, [scheduledTransportsForLevel, transport]);

  const allPairs: LeaderTeamPair[] = useMemo(
    () => [...(data?.paired_rows || []), ...(data?.unpaired_qualifiers || [])],
    [data]
  );

  const plannedCodesByStage = useMemo(() => {
    const practice = new Set<string>();
    const qualifier = new Set<string>();
    for (const ev of data?.events_legend || []) {
      const code = String(ev.event_code || '').trim().toUpperCase();
      if (!code) continue;
      const st = String(ev.stage || '').toLowerCase();
      if (st === 'practice') practice.add(code);
      else qualifier.add(code);
    }
    return { practice, qualifier };
  }, [data?.events_legend]);

  const mapCardMember = useCallback(
    (m: LeaderTeamMember, stage: 'practice' | 'qualifier') => {
      const isUnavailable = Boolean(
        m.is_own_scope && (stage === 'practice' ? m.practice_unavailable : m.qualifier_unavailable)
      );
      const altCodes = stage === 'practice' ? m.practice_alt_codes : m.qualifier_alt_codes;
      let noPlannedEvent = false;
      if (isUnavailable && altCodes !== undefined) {
        const cleaned = altCodes.map((c) => String(c || '').trim().toUpperCase()).filter((c) => c !== '' && c !== 'NONE');
        const plannedSet = stage === 'practice' ? plannedCodesByStage.practice : plannedCodesByStage.qualifier;
        noPlannedEvent = plannedSet.size > 0 ? !cleaned.some((c) => plannedSet.has(c)) : cleaned.length === 0;
      }
      return {
        explorer_name: m.explorer_name,
        unit_name: m.unit_name,
        is_own_scope: m.is_own_scope,
        is_unavailable: isUnavailable,
        no_planned_event: noPlannedEvent,
      };
    },
    [plannedCodesByStage]
  );

  // Extract individual Practice & Qualifier team cards grouped by event for the default view.
  const eventGroups = useMemo(() => {
    const groupsMap = new Map<
      string,
      {
        event_code: string;
        event_title: string;
        date_label: string;
        start_date: string;
        stage: 'practice' | 'qualifier';
        dofe_level: AwardLevel;
        teams: TeamCardData[];
      }
    >();

    const addTeamCard = (header: LeaderTeamHeader, stage: 'practice' | 'qualifier', members: LeaderTeamMember[]) => {
      const stageMembers = members
        .filter((m) => (stage === 'practice' ? m.membership !== 'qualifier_only' : m.membership !== 'practice_only'))
        .map((m) => mapCardMember(m, stage));

      const groupLevel = normalizeAwardLevel(header.dofe_level);
      const groupKey = `${groupLevel}_${stage}_${header.expedition_code || header.team_post_id}`;
      let group = groupsMap.get(groupKey);
      if (!group) {
        group = {
          event_code: header.expedition_code,
          event_title: header.expedition_title || header.expedition_code,
          date_label: header.date_label,
          start_date: header.start_date || '',
          stage,
          dofe_level: groupLevel,
          teams: [],
        };
        groupsMap.set(groupKey, group);
      }
      group.teams.push({ header, members: stageMembers });
    };

    for (const pair of allPairs) {
      if (pair.practice) {
        addTeamCard(pair.practice, 'practice', pair.unified_members);
      }
      if (pair.qualifier) {
        addTeamCard(pair.qualifier, 'qualifier', pair.unified_members);
      }
    }

    const list = Array.from(groupsMap.values());
    list.sort((a, b) => {
      if (a.stage !== b.stage) return a.stage === 'practice' ? -1 : 1;
      const dateCmp = a.start_date.localeCompare(b.start_date);
      if (dateCmp !== 0) return dateCmp;
      return a.event_code.localeCompare(b.event_code);
    });
    for (const g of list) {
      g.teams.sort((a, b) => a.header.name.localeCompare(b.header.name));
    }
    return list;
  }, [allPairs]);

  const renderTeamCard = (card: TeamCardData) => {
    const isPractice = card.header.stage === 'practice';
    const cardLevel = normalizeAwardLevel(card.header.dofe_level);
    return (
      <div
        key={`${card.header.stage}_${card.header.team_post_id}_${card.header.name}`}
        style={{
          border: '1px solid #cbd5e1',
          borderRadius: '8px',
          background: '#ffffff',
          overflow: 'hidden',
          boxShadow: '0 1px 2px rgba(15, 23, 42, 0.04)',
        }}
      >
        <div
          style={{
            background: isPractice ? '#eff6ff' : '#f5f3ff',
            borderBottom: '1px solid #cbd5e1',
            padding: '10px 14px',
            display: 'flex',
            justifyContent: 'space-between',
            alignItems: 'center',
            gap: '8px',
            flexWrap: 'wrap',
          }}
        >
          <div style={{ display: 'flex', alignItems: 'center', gap: '8px', flexWrap: 'wrap' }}>
            <span
              style={{
                background: isPractice ? '#dbeafe' : '#ede9fe',
                color: isPractice ? '#1e40af' : '#5b21b6',
                padding: '2px 7px',
                borderRadius: '4px',
                fontSize: '11px',
                fontWeight: 700,
              }}
            >
              {isPractice ? 'Practice' : 'Qualifier'}
            </span>
            {cardLevel !== 'other' && (
              <span className={`ems-pill ems-pill--${cardLevel}`}>
                {AWARD_LEVEL_LABELS[cardLevel]}
              </span>
            )}
            <strong style={{ fontSize: '15px', color: '#0f172a' }}>{card.header.name}</strong>
            {card.header.date_label && (
              <span style={{ fontSize: '12px', color: '#475569' }}>({card.header.date_label})</span>
            )}
          </div>
          <span
            style={{
              fontSize: '12px',
              fontWeight: 600,
              color: '#475569',
            }}
          >
            {card.members.length} explorer{card.members.length === 1 ? '' : 's'}
          </span>
        </div>

        <ul style={{ listStyle: 'none', margin: 0, padding: '6px 0' }}>
          {card.members.map((m, idx) => (
            <li
              key={`${card.header.team_post_id}_m_${idx}`}
              style={{
                display: 'flex',
                justifyContent: 'space-between',
                alignItems: 'center',
                gap: '10px',
                padding: '8px 14px',
                borderBottom: idx < card.members.length - 1 ? '1px solid #f1f5f9' : 'none',
                background: m.is_unavailable
                  ? m.no_planned_event
                    ? '#f5f3ff'
                    : '#fffbeb'
                  : undefined,
              }}
            >
              <div style={{ minWidth: 0 }}>
                <div style={{ fontSize: '14.5px', fontWeight: 700, color: '#0f172a', lineHeight: 1.25 }}>
                  {m.explorer_name}
                </div>
                <div style={{ fontSize: '12px', color: '#64748b', marginTop: '1px' }}>
                  {m.unit_name}
                </div>
              </div>
              {m.is_unavailable && (
                <span
                  style={{
                    background: m.no_planned_event ? '#ede9fe' : '#fee2e2',
                    color: m.no_planned_event ? '#5b21b6' : '#991b1b',
                    border: m.no_planned_event ? '1px solid #c4b5fd' : '1px solid #fca5a5',
                    padding: '2px 8px',
                    borderRadius: '999px',
                    fontSize: '11px',
                    fontWeight: 600,
                    whiteSpace: 'nowrap',
                  }}
                >
                  {m.no_planned_event ? 'Unavailable all dates' : 'Unavailable this date'}
                </span>
              )}
            </li>
          ))}
        </ul>
      </div>
    );
  };

  return (
    <div className="ems-leader-teams-tab">
      {data && (
        <div
          style={{
            display: 'flex',
            justifyContent: 'space-between',
            alignItems: 'center',
            flexWrap: 'wrap',
            gap: '10px',
            padding: '10px 14px',
            marginBottom: '14px',
            background: '#f8fafc',
            border: '1px solid #cbd5e1',
            borderRadius: '6px',
            fontSize: '13px',
          }}
        >
          <div>
            <strong>Scope:</strong>{' '}
            {data.is_all_units
              ? 'All Units'
              : data.scope_labels && data.scope_labels.length > 0
                ? data.scope_labels.join(', ')
                : 'No assigned units'}
          </div>
          {data.is_admin && data.visibility === 'hidden' && (
            <span
              style={{
                background: '#ede9fe',
                color: '#5b21b6',
                border: '1px solid #c4b5fd',
                padding: '2px 8px',
                borderRadius: '4px',
                fontSize: '12px',
                fontWeight: 600,
              }}
            >
              Admin View — Teams are currently hidden from unit leaders (change in EMS Settings)
            </span>
          )}
          {data.visibility === 'review' && (
            <span
              style={{
                background: '#fef3c7',
                color: '#92400e',
                border: '1px solid #f59e0b',
                padding: '2px 8px',
                borderRadius: '4px',
                fontSize: '12px',
                fontWeight: 600,
              }}
            >
              Draft for Review — please email the expedition coordinator with any feedback
            </span>
          )}
        </div>
      )}

      <div
        className="ems-leader-dashboard__filters ems-explorers-toolbar ems-mb-20"
        style={{ display: 'flex', justifyContent: 'space-between', gap: '12px 16px', flexWrap: 'wrap', alignItems: 'center' }}
      >
        <div style={{ display: 'flex', gap: '16px', flexWrap: 'wrap', alignItems: 'center' }}>
          {visibleLevels.length > 1 && (
            <div className="ems-flex-center ems-gap-8" role="group" aria-label="Filter teams by DofE level">
              <span className="ems-toolbar__label">Level:</span>
              {visibleLevels.map((l) => (
                <button
                  key={l.key}
                  type="button"
                  aria-pressed={level === l.key}
                  className={`ems-teams-toggle-btn ${level === l.key ? 'ems-teams-toggle-btn--active' : ''}`}
                  onClick={() => setLevel(l.key)}
                >
                  {l.label}
                </button>
              ))}
            </div>
          )}

          {visibleTransports.length > 1 && (
            <div className="ems-flex-center ems-gap-8" role="group" aria-label="Filter teams by transport mode">
              <span className="ems-toolbar__label">Mode:</span>
              {visibleTransports.map((t) => (
                <button
                  key={t.key}
                  type="button"
                  aria-pressed={transport === t.key}
                  className={`ems-teams-toggle-btn ${transport === t.key ? 'ems-teams-toggle-btn--active' : ''}`}
                  onClick={() => setTransport(t.key)}
                >
                  <FontAwesomeIcon icon={t.icon} style={{ marginRight: '4px' }} />
                  {t.label}
                </button>
              ))}
            </div>
          )}
        </div>

        <div className="ems-flex-center ems-gap-8" role="group" aria-label="Team grouping view">
          <span className="ems-toolbar__label">View:</span>
          <button
            type="button"
            aria-pressed={viewMode === 'by_event'}
            className={`ems-teams-toggle-btn ${viewMode === 'by_event' ? 'ems-teams-toggle-btn--active' : ''}`}
            onClick={() => setViewMode('by_event')}
          >
            <FontAwesomeIcon icon={faCalendarDays} style={{ marginRight: '4px' }} />
            By Event
          </button>
          <button
            type="button"
            aria-pressed={viewMode === 'matched'}
            className={`ems-teams-toggle-btn ${viewMode === 'matched' ? 'ems-teams-toggle-btn--active' : ''}`}
            onClick={() => setViewMode('matched')}
          >
            <FontAwesomeIcon icon={faLink} style={{ marginRight: '4px' }} />
            Matched Teams
          </button>
        </div>
      </div>

      {error && <div className="ems-error-notice">{error}</div>}

      {loading ? (
        <p style={{ color: '#64748b' }}>Loading teams…</p>
      ) : data?.visibility === 'hidden' && !data?.is_admin ? (
        <div className="ems-panel" style={{ padding: '20px', color: '#475569' }}>
          Team allocations are not yet open for leader review.
        </div>
      ) : data?.visibility === 'unavailable' ? (
        <div className="ems-panel" style={{ padding: '20px', color: '#475569' }}>
          Team information is currently unavailable.
        </div>
      ) : allPairs.length === 0 ? (
        <div className="ems-panel" style={{ padding: '20px', color: '#475569' }}>
          No teams found matching your assigned unit(s) and selected filters.
        </div>
      ) : viewMode === 'by_event' ? (
        <div style={{ display: 'flex', flexDirection: 'column', gap: '24px' }}>
          {AWARD_LEVEL_ORDER.map((lvl) => {
            const levelGroups = eventGroups.filter((g) => g.dofe_level === lvl);
            if (levelGroups.length === 0) return null;
            const totalLevelTeams = levelGroups.reduce((sum, g) => sum + g.teams.length, 0);
            const totalLevelExplorers = levelGroups.reduce(
              (sum, g) => sum + g.teams.reduce((s, t) => s + t.members.length, 0),
              0
            );
            const lvlStyle = AWARD_LEVEL_STYLES[lvl];
            const pillClass = lvl !== 'other' ? `ems-pill ems-pill--${lvl}` : 'ems-pill';

            return (
              <section
                key={lvl}
                className="ems-panel ems-award-level-group"
                data-testid={`leader-award-level-group-${lvl}`}
                style={{
                  padding: '14px 16px',
                  borderTop: `3px solid ${lvlStyle.borderTop}`,
                  borderRadius: '8px',
                  background: '#ffffff',
                  display: 'flex',
                  flexDirection: 'column',
                  gap: '18px',
                }}
              >
                <div
                  style={{
                    display: 'flex',
                    alignItems: 'center',
                    justifyContent: 'space-between',
                    gap: '8px',
                    flexWrap: 'wrap',
                    paddingBottom: '8px',
                    borderBottom: '1px solid #e2e8f0',
                  }}
                >
                  <span style={{ display: 'inline-flex', alignItems: 'center', gap: '8px' }}>
                    <span className={pillClass}>{AWARD_LEVEL_LABELS[lvl]}</span>
                    <h2 style={{ margin: 0, fontSize: '16px', fontWeight: 700, color: lvlStyle.titleColor }}>
                      {AWARD_LEVEL_LABELS[lvl]} Award
                    </h2>
                  </span>
                  <span style={{ fontSize: '12px', fontWeight: 500, color: '#64748b' }}>
                    {totalLevelTeams} team{totalLevelTeams === 1 ? '' : 's'} · {totalLevelExplorers} explorer{totalLevelExplorers === 1 ? '' : 's'}
                  </span>
                </div>
                {levelGroups.map((group) => (
                  <section key={`${group.dofe_level}_${group.stage}_${group.event_code}`}>
                    <h3
                      style={{
                        margin: '0 0 10px 0',
                        paddingBottom: '6px',
                        borderBottom: '2px solid #e2e8f0',
                        fontSize: '15px',
                        color: '#0f172a',
                        display: 'flex',
                        alignItems: 'center',
                        gap: '8px',
                        flexWrap: 'wrap',
                      }}
                    >
                      <span
                        className={group.dofe_level !== 'other' ? `ems-pill ems-pill--${group.dofe_level}` : 'ems-pill'}
                        data-testid={`leader-event-level-badge-${group.event_code}`}
                      >
                        {AWARD_LEVEL_LABELS[group.dofe_level]}
                      </span>
                      <span
                        style={{
                          background: group.stage === 'practice' ? '#dbeafe' : '#ede9fe',
                          color: group.stage === 'practice' ? '#1e40af' : '#5b21b6',
                          padding: '2px 8px',
                          borderRadius: '4px',
                          fontSize: '11px',
                          fontWeight: 700,
                          textTransform: 'uppercase',
                        }}
                      >
                        {group.stage === 'practice' ? 'Practice' : 'Qualifier'}
                      </span>
                      <span>{group.event_code}</span>
                      {group.event_title && group.event_title !== group.event_code && (
                        <span style={{ fontWeight: 400, color: '#475569' }}>— {group.event_title}</span>
                      )}
                      {group.date_label && (
                        <span style={{ fontWeight: 500, color: '#64748b', fontSize: '13px' }}>
                          ({group.date_label})
                        </span>
                      )}
                    </h3>
                    <div
                      style={{
                        display: 'grid',
                        gridTemplateColumns: 'repeat(auto-fill, minmax(300px, 1fr))',
                        gap: '14px',
                      }}
                    >
                      {group.teams.map((card) => renderTeamCard(card))}
                    </div>
                  </section>
                ))}
              </section>
            );
          })}
        </div>
      ) : (
        <div style={{ display: 'flex', flexDirection: 'column', gap: '24px' }}>
          {AWARD_LEVEL_ORDER.map((lvl) => {
            const levelPairs = allPairs.filter(
              (p) => normalizeAwardLevel(p.practice?.dofe_level || p.qualifier?.dofe_level) === lvl
            );
            if (levelPairs.length === 0) return null;
            const lvlStyle = AWARD_LEVEL_STYLES[lvl];
            const pillClass = lvl !== 'other' ? `ems-pill ems-pill--${lvl}` : 'ems-pill';
            const totalLevelTeams = levelPairs.reduce(
              (sum, p) => sum + (p.practice ? 1 : 0) + (p.qualifier ? 1 : 0),
              0
            );

            return (
              <section
                key={lvl}
                className="ems-panel ems-award-level-group"
                data-testid={`leader-award-level-group-${lvl}`}
                style={{
                  padding: '14px 16px',
                  borderTop: `3px solid ${lvlStyle.borderTop}`,
                  borderRadius: '8px',
                  background: '#ffffff',
                  display: 'flex',
                  flexDirection: 'column',
                  gap: '14px',
                }}
              >
                <div
                  style={{
                    display: 'flex',
                    alignItems: 'center',
                    justifyContent: 'space-between',
                    gap: '8px',
                    flexWrap: 'wrap',
                    paddingBottom: '8px',
                    borderBottom: '1px solid #e2e8f0',
                  }}
                >
                  <span style={{ display: 'inline-flex', alignItems: 'center', gap: '8px' }}>
                    <span className={pillClass}>{AWARD_LEVEL_LABELS[lvl]}</span>
                    <h2 style={{ margin: 0, fontSize: '16px', fontWeight: 700, color: lvlStyle.titleColor }}>
                      {AWARD_LEVEL_LABELS[lvl]} Award
                    </h2>
                  </span>
                  <span style={{ fontSize: '12px', fontWeight: 500, color: '#64748b' }}>
                    {totalLevelTeams} team{totalLevelTeams === 1 ? '' : 's'}
                  </span>
                </div>
                {levelPairs.map((pair, idx) => {
                  const pracCard: TeamCardData | null = pair.practice
                    ? {
                        header: pair.practice,
                        members: pair.unified_members
                          .filter((m) => m.membership !== 'qualifier_only')
                          .map((m) => mapCardMember(m, 'practice')),
                      }
                    : null;

                  const qualCard: TeamCardData | null = pair.qualifier
                    ? {
                        header: pair.qualifier,
                        members: pair.unified_members
                          .filter((m) => m.membership !== 'practice_only')
                          .map((m) => mapCardMember(m, 'qualifier')),
                      }
                    : null;

                  return (
                    <div
                      key={`matched_${pair.practice?.team_post_id || 0}_${pair.qualifier?.team_post_id || 0}_${idx}`}
                      style={{
                        display: 'grid',
                        gridTemplateColumns: 'repeat(auto-fit, minmax(300px, 1fr))',
                        gap: '14px',
                        padding: '12px',
                        background: '#f8fafc',
                        border: '1px solid #cbd5e1',
                        borderRadius: '8px',
                      }}
                    >
                      {pracCard ? (
                        renderTeamCard(pracCard)
                      ) : (
                        <div style={{ padding: '16px', color: '#64748b', fontSize: '13px', border: '1px dashed #cbd5e1', borderRadius: '8px', background: '#ffffff' }}>
                          No linked Practice team
                        </div>
                      )}
                      {qualCard ? (
                        renderTeamCard(qualCard)
                      ) : (
                        <div style={{ padding: '16px', color: '#64748b', fontSize: '13px', border: '1px dashed #cbd5e1', borderRadius: '8px', background: '#ffffff' }}>
                          No linked Qualifier team yet
                        </div>
                      )}
                    </div>
                  );
                })}
              </section>
            );
          })}
        </div>
      )}
    </div>
  );
};
