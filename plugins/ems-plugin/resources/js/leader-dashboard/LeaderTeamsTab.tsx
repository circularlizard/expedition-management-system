import React, { useCallback, useEffect, useState } from 'react';
import { FontAwesomeIcon } from '@fortawesome/react-fontawesome';
import { faPersonHiking, faBicycle, faWater } from '@fortawesome/free-solid-svg-icons';

export interface LeaderTeamMember {
  explorer_name: string;
  unit_name: string;
  membership: 'both' | 'practice_only' | 'qualifier_only' | string;
  is_own_scope: boolean;
  has_valid_first_aid?: boolean;
  has_asn?: boolean;
  asn_status?: string | null;
  practice_unavailable?: boolean;
  qualifier_unavailable?: boolean;
  practice_alt_codes?: string[];
  qualifier_alt_codes?: string[];
  other_stage_team_code?: string | null;
  offer_badge?: string;
}

export interface LeaderTeamHeader {
  team_post_id: number;
  name: string;
  expedition_code: string;
  date_label: string;
  stage: 'practice' | 'qualifier' | string;
  dofe_level: string;
  member_count: number;
  size_ok: boolean;
  fa_count: number;
  fa_ok: boolean;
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

  const allCards: LeaderTeamPair[] = [
    ...(data?.paired_rows || []),
    ...(data?.unpaired_qualifiers || []),
  ];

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
        className="ems-leader-dashboard__filters ems-mb-20"
        style={{ display: 'flex', gap: '16px', flexWrap: 'wrap', alignItems: 'center' }}
      >
        {visibleLevels.length > 1 && (
          <div className="ems-flex-center ems-gap-8" role="group" aria-label="Filter teams by DofE level">
            <span className="ems-toolbar__label">Level:</span>
            {visibleLevels.map((l) => (
              <button
                key={l.key}
                type="button"
                className={`button button-small ${level === l.key ? 'button-primary' : ''}`}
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
                className={`button button-small ${transport === t.key ? 'button-primary' : ''}`}
                onClick={() => setTransport(t.key)}
              >
                <FontAwesomeIcon icon={t.icon} style={{ marginRight: '4px' }} />
                {t.label}
              </button>
            ))}
          </div>
        )}
      </div>

      {data?.events_legend && data.events_legend.length > 0 && (
        <div
          style={{
            padding: '8px 12px',
            marginBottom: '14px',
            background: '#f1f5f9',
            border: '1px solid #cbd5e1',
            borderRadius: '6px',
            fontSize: '12px',
            display: 'flex',
            flexWrap: 'wrap',
            gap: '12px',
          }}
        >
          <strong>Event Dates Key:</strong>
          {data.events_legend.map((ev) => (
            <span key={ev.event_code}>
              <strong>{ev.event_code}</strong> ({ev.stage === 'practice' ? 'Prac' : 'Qual'}
              {ev.date_label ? `: ${ev.date_label}` : ''})
            </span>
          ))}
        </div>
      )}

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
      ) : allCards.length === 0 ? (
        <div className="ems-panel" style={{ padding: '20px', color: '#475569' }}>
          No teams found matching your assigned unit(s) and selected filters.
        </div>
      ) : (
        <div style={{ display: 'flex', flexDirection: 'column', gap: '14px' }}>
          {allCards.map((pair, idx) => {
            const p = pair.practice;
            const q = pair.qualifier;
            const key = `${p?.team_post_id || 0}_${q?.team_post_id || 0}_${idx}`;
            return (
              <div
                key={key}
                style={{
                  border: '1px solid #cbd5e1',
                  borderRadius: '6px',
                  background: '#ffffff',
                  overflow: 'hidden',
                }}
              >
                <div
                  style={{
                    background: '#eff6ff',
                    borderBottom: '1px solid #cbd5e1',
                    padding: '10px 14px',
                    display: 'flex',
                    justifyContent: 'space-between',
                    alignItems: 'center',
                    flexWrap: 'wrap',
                    gap: '10px',
                  }}
                >
                  <div style={{ display: 'flex', flexWrap: 'wrap', gap: '16px', alignItems: 'center' }}>
                    {p ? (
                      <span>
                        <span style={{ background: '#dbeafe', color: '#1e40af', padding: '2px 6px', borderRadius: '3px', fontSize: '11px', fontWeight: 700, marginRight: '6px' }}>
                          Practice
                        </span>
                        <strong>{p.name}</strong>{' '}
                        {p.date_label && <span style={{ color: '#475569', fontSize: '12px' }}>({p.date_label})</span>}
                        <span style={{ marginLeft: '6px', fontSize: '11px', color: p.size_ok ? '#166534' : '#92400e', fontWeight: 600 }}>
                          {p.member_count}/7
                        </span>
                      </span>
                    ) : (
                      <span style={{ color: '#64748b', fontSize: '12px' }}>Practice: None linked</span>
                    )}

                    {q ? (
                      <span>
                        <span style={{ background: '#ede9fe', color: '#5b21b6', padding: '2px 6px', borderRadius: '3px', fontSize: '11px', fontWeight: 700, marginRight: '6px' }}>
                          Qualifier
                        </span>
                        <strong>{q.name}</strong>{' '}
                        {q.date_label && <span style={{ color: '#475569', fontSize: '12px' }}>({q.date_label})</span>}
                        <span style={{ marginLeft: '6px', fontSize: '11px', color: q.size_ok ? '#166534' : '#92400e', fontWeight: 600 }}>
                          {q.member_count}/7
                        </span>
                      </span>
                    ) : (
                      <span style={{ color: '#64748b', fontSize: '12px' }}>Qualifier: Not yet linked</span>
                    )}
                  </div>

                  {pair.split_count > 0 && (
                    <span style={{ background: '#ffedd5', color: '#9a3412', padding: '2px 8px', borderRadius: '999px', fontSize: '11px', fontWeight: 600 }}>
                      {pair.split_count} split-date
                    </span>
                  )}
                </div>

                <table className="widefat striped" style={{ border: 'none', margin: 0 }}>
                  <thead>
                    <tr>
                      <th style={{ width: '4%' }}>#</th>
                      <th style={{ width: '28%' }}>Explorer</th>
                      <th style={{ width: '22%' }}>Unit</th>
                      <th style={{ width: '22%' }}>Flags</th>
                      <th style={{ width: '24%' }}>Alt. Dates Available</th>
                    </tr>
                  </thead>
                  <tbody>
                    {pair.unified_members.map((m, mIdx) => {
                      const isSplit = Boolean(p && q && m.membership !== 'both');
                      return (
                        <tr
                          key={`${key}_m_${mIdx}`}
                          style={!m.is_own_scope ? { opacity: 0.78 } : undefined}
                        >
                          <td style={{ color: '#94a3b8' }}>{mIdx + 1}</td>
                          <td>
                            <strong style={{ fontSize: '13.5px', color: '#0f172a' }}>{m.explorer_name}</strong>
                          </td>
                          <td style={{ color: '#334155' }}>{m.unit_name}</td>
                          <td>
                            {!m.is_own_scope ? (
                              <span style={{ fontSize: '11px', color: '#64748b' }}>Other unit teammate</span>
                            ) : (
                              <div style={{ display: 'flex', flexWrap: 'wrap', gap: '4px' }}>
                                {m.has_valid_first_aid && (
                                  <span style={{ background: '#dcfce7', color: '#166534', padding: '1px 5px', borderRadius: '3px', fontSize: '11px', fontWeight: 600 }}>
                                    FA
                                  </span>
                                )}
                                {m.has_asn && (
                                  <span style={{ background: '#fef9c3', color: '#854d0e', padding: '1px 5px', borderRadius: '3px', fontSize: '11px', fontWeight: 600 }}>
                                    ASN: {m.asn_status === 'validated' ? 'Validated' : 'Unreviewed'}
                                  </span>
                                )}
                                {m.practice_unavailable && (
                                  <span style={{ background: '#fee2e2', color: '#991b1b', padding: '1px 5px', borderRadius: '3px', fontSize: '11px', fontWeight: 600 }}>
                                    Unavail: Prac
                                  </span>
                                )}
                                {m.qualifier_unavailable && (
                                  <span style={{ background: '#fee2e2', color: '#991b1b', padding: '1px 5px', borderRadius: '3px', fontSize: '11px', fontWeight: 600 }}>
                                    Unavail: Qual
                                  </span>
                                )}
                                {isSplit && (
                                  <span style={{ background: '#ffedd5', color: '#9a3412', padding: '1px 5px', borderRadius: '3px', fontSize: '11px', fontWeight: 600 }}>
                                    {m.membership === 'practice_only'
                                      ? m.other_stage_team_code
                                        ? `Prac only (Qual: ${m.other_stage_team_code})`
                                        : 'Prac only'
                                      : m.other_stage_team_code
                                        ? `Qual only (Prac: ${m.other_stage_team_code})`
                                        : 'Qual only'}
                                  </span>
                                )}
                              </div>
                            )}
                          </td>
                          <td style={{ fontSize: '12px', color: '#64748b' }}>
                            {!m.is_own_scope ? (
                              <span>—</span>
                            ) : (
                              <div>
                                {p && m.membership !== 'qualifier_only' && (
                                  <div>
                                    <strong>P:</strong>{' '}
                                    {m.practice_alt_codes && m.practice_alt_codes.length > 0
                                      ? m.practice_alt_codes.join(', ')
                                      : 'Only assigned'}
                                  </div>
                                )}
                                {q && m.membership !== 'practice_only' && (
                                  <div>
                                    <strong>Q:</strong>{' '}
                                    {m.qualifier_alt_codes && m.qualifier_alt_codes.length > 0
                                      ? m.qualifier_alt_codes.join(', ')
                                      : 'Only assigned'}
                                  </div>
                                )}
                              </div>
                            )}
                          </td>
                        </tr>
                      );
                    })}
                  </tbody>
                </table>
              </div>
            );
          })}
        </div>
      )}
    </div>
  );
};
