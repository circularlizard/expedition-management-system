import React, { useMemo, useRef, useState } from 'react';
import {
  TeamEmailDispatchModal,
  DispatchModalRecipient,
  DispatchModalSampleEmail,
  DispatchModalResult,
} from '../../shared/TeamEmailDispatchModal';

export interface LeaderUnit {
  id: number;
  unitId: string;
  name: string;
  shortCode: string;
  district: string;
}

export interface LeaderAccessStatus {
  invited: boolean;
  invitedAt: string | null;
  loggedIn: boolean;
  lastLoginAt: string | null;
  userId: number | null;
}

export interface LeaderUserInfo {
  id: number;
  displayName: string;
  userLogin: string;
  hasLeaderRole: boolean;
  editUrl: string;
}

export interface LeaderRecord {
  email: string;
  isAllUnits: boolean;
  units: LeaderUnit[];
  districts: string[];
  accessStatus: LeaderAccessStatus;
  user: LeaderUserInfo | null;
}

export type LeaderFilterKey = 'all' | 'all_units' | 'unit_leaders' | 'never_logged_in' | 'not_invited';

export interface LeaderAccessAppProps {
  leaders: LeaderRecord[];
  restUrl: string;
  nonce: string;
  formAction: string;
  formNonce: string;
  onScopeSubmit?: (action: 'grant' | 'revoke', email: string) => void;
}

const EMAIL_RE = /^[^\s@]+@[^\s@]+\.[^\s@]+$/;

export function normalizeAndSortLeaders(rawLeaders: LeaderRecord[]): LeaderRecord[] {
  const byEmail = new Map<string, LeaderRecord>();

  for (const item of rawLeaders) {
    const email = (item.email || '').trim().toLowerCase();
    if (!email) continue;

    const existing = byEmail.get(email);
    if (!existing) {
      byEmail.set(email, {
        ...item,
        email,
        units: Array.isArray(item.units) ? [...item.units] : [],
        districts: Array.isArray(item.districts) ? [...item.districts] : [],
      });
    } else {
      const mergedUnits = [...existing.units];
      for (const unit of item.units || []) {
        const alreadyPresent = mergedUnits.some(
          (u) => (u.id > 0 && u.id === unit.id) || (u.name === unit.name && u.district === unit.district),
        );
        if (!alreadyPresent) {
          mergedUnits.push(unit);
        }
      }
      const mergedDistricts = Array.from(new Set([...existing.districts, ...(item.districts || [])].filter(Boolean)));

      byEmail.set(email, {
        email,
        isAllUnits: existing.isAllUnits || item.isAllUnits,
        units: mergedUnits,
        districts: mergedDistricts,
        accessStatus: {
          invited: existing.accessStatus.invited || item.accessStatus.invited,
          invitedAt: existing.accessStatus.invitedAt || item.accessStatus.invitedAt,
          loggedIn: existing.accessStatus.loggedIn || item.accessStatus.loggedIn,
          lastLoginAt: existing.accessStatus.lastLoginAt || item.accessStatus.lastLoginAt,
          userId: existing.accessStatus.userId ?? item.accessStatus.userId,
        },
        user: existing.user || item.user,
      });
    }
  }

  return Array.from(byEmail.values()).sort((a, b) => {
    if (a.isAllUnits !== b.isAllUnits) {
      return a.isAllUnits ? -1 : 1;
    }
    return a.email.localeCompare(b.email);
  });
}

export function formatUnitLabel(unit: LeaderUnit): string {
  const name = (unit.name || unit.shortCode || '').trim();
  const district = (unit.district || '').trim();
  if (!name) return district;
  return district ? `${name} · ${district}` : name;
}

export function formatLastLoginDate(lastLoginAt: string | null): string {
  if (!lastLoginAt) return '';
  const isoCandidate = lastLoginAt.includes('T') ? lastLoginAt : lastLoginAt.replace(' ', 'T');
  const parsed = new Date(isoCandidate);
  if (Number.isNaN(parsed.getTime())) {
    return lastLoginAt.slice(0, 10);
  }
  return parsed.toLocaleDateString('en-GB', {
    day: 'numeric',
    month: 'short',
    year: 'numeric',
  });
}

export const LeaderAccessApp: React.FC<LeaderAccessAppProps> = ({
  leaders,
  restUrl,
  nonce,
  formAction,
  formNonce,
  onScopeSubmit,
}) => {
  const rootUrl = (restUrl || '/wp-json/ems/v1').replace(/\/+$/, '');
  const normalizedLeaders = useMemo(() => normalizeAndSortLeaders(leaders), [leaders]);

  const [activeFilter, setActiveFilter] = useState<LeaderFilterKey>('all');
  const [searchQuery, setSearchQuery] = useState('');
  const [newAllUnitsEmail, setNewAllUnitsEmail] = useState('');
  const [grantError, setGrantError] = useState<string | null>(null);

  // Dispatch modal state
  const [isOpen, setIsOpen] = useState(false);
  const [targetEmail, setTargetEmail] = useState<string>('');
  const [loadingPreview, setLoadingPreview] = useState(false);
  const [previewError, setPreviewError] = useState<string | null>(null);
  const [recipients, setRecipients] = useState<DispatchModalRecipient[]>([]);
  const [selectedIds, setSelectedIds] = useState<number[]>([]);
  const [sampleEmail, setSampleEmail] = useState<DispatchModalSampleEmail | null>(null);
  const [dispatching, setDispatching] = useState(false);
  const [dispatchError, setDispatchError] = useState<string | null>(null);
  const [dispatchResult, setDispatchResult] = useState<DispatchModalResult | null>(null);

  const scopeFormRef = useRef<HTMLFormElement | null>(null);
  const [pendingScope, setPendingScope] = useState<{ action: 'grant' | 'revoke'; email: string } | null>(null);

  const counts = useMemo(() => {
    let allUnits = 0;
    let unitLeaders = 0;
    let neverLoggedIn = 0;
    let notInvited = 0;

    for (const leader of normalizedLeaders) {
      if (leader.isAllUnits) {
        allUnits += 1;
      } else {
        unitLeaders += 1;
      }
      if (!leader.accessStatus.loggedIn) {
        if (leader.accessStatus.invited) {
          neverLoggedIn += 1;
        } else {
          notInvited += 1;
        }
      }
    }

    return {
      all: normalizedLeaders.length,
      allUnits,
      unitLeaders,
      neverLoggedIn,
      notInvited,
    };
  }, [normalizedLeaders]);

  const filteredLeaders = useMemo(() => {
    const q = searchQuery.trim().toLowerCase();
    return normalizedLeaders.filter((leader) => {
      if (activeFilter === 'all_units' && !leader.isAllUnits) return false;
      if (activeFilter === 'unit_leaders' && leader.isAllUnits) return false;
      if (activeFilter === 'never_logged_in' && !(leader.accessStatus.invited && !leader.accessStatus.loggedIn)) {
        return false;
      }
      if (activeFilter === 'not_invited' && (leader.accessStatus.invited || leader.accessStatus.loggedIn)) {
        return false;
      }

      if (!q) return true;

      if (leader.email.toLowerCase().includes(q)) return true;
      if (leader.user?.displayName.toLowerCase().includes(q)) return true;
      if (leader.user?.userLogin.toLowerCase().includes(q)) return true;
      if (leader.isAllUnits && 'all units'.includes(q)) return true;
      return leader.units.some(
        (u) =>
          u.name.toLowerCase().includes(q) ||
          u.shortCode.toLowerCase().includes(q) ||
          u.district.toLowerCase().includes(q),
      );
    });
  }, [normalizedLeaders, activeFilter, searchQuery]);

  const openModal = async (email: string) => {
    setTargetEmail(email);
    setIsOpen(true);
    setLoadingPreview(true);
    setPreviewError(null);
    setDispatchError(null);
    setDispatchResult(null);
    try {
      const res = await fetch(`${rootUrl}/notifications/leader-invite/preview`, {
        method: 'POST',
        headers: {
          'Content-Type': 'application/json',
          'X-WP-Nonce': nonce,
        },
        body: JSON.stringify({ leader_email: email }),
      });
      const data = await res.json();
      if (!res.ok) {
        throw new Error(data?.message || 'Failed to load leader invitation preview.');
      }
      const list: DispatchModalRecipient[] = Array.isArray(data?.recipients) ? data.recipients : [];
      setRecipients(list);
      setSelectedIds(list.map((r) => r.expedition_signup_id));
      setSampleEmail(data?.sample_email || null);
    } catch (err: unknown) {
      const message = err instanceof Error ? err.message : 'Failed to load leader invitation preview.';
      setPreviewError(message);
      setRecipients([]);
      setSelectedIds([]);
    } finally {
      setLoadingPreview(false);
    }
  };

  const handleToggleRecipient = (id: number) => {
    setSelectedIds((prev) => (prev.includes(id) ? prev.filter((x) => x !== id) : [...prev, id]));
  };

  const handleToggleSelectAll = () => {
    if (selectedIds.length === recipients.length) {
      setSelectedIds([]);
    } else {
      setSelectedIds(recipients.map((r) => r.expedition_signup_id));
    }
  };

  const handleDispatch = async () => {
    const selectedEmails = recipients
      .filter((r) => selectedIds.includes(r.expedition_signup_id))
      .map((r) => r.recipient_to || r.explorer_email)
      .filter(Boolean);

    if (selectedEmails.length === 0) return;

    setDispatching(true);
    setDispatchError(null);
    try {
      const res = await fetch(`${rootUrl}/notifications/leader-invite/dispatch`, {
        method: 'POST',
        headers: {
          'Content-Type': 'application/json',
          'X-WP-Nonce': nonce,
        },
        body: JSON.stringify({ emails: selectedEmails }),
      });
      const data = await res.json();
      if (!res.ok) {
        throw new Error(data?.message || 'Failed to dispatch leader invitations.');
      }
      setDispatchResult(data);
      setIsOpen(false);
    } catch (err: unknown) {
      const message = err instanceof Error ? err.message : 'Failed to dispatch leader invitations.';
      setDispatchError(message);
    } finally {
      setDispatching(false);
    }
  };

  const handleCloseModal = () => {
    const shouldReload = Boolean(dispatchResult && (dispatchResult.sent_count || 0) > 0);
    setIsOpen(false);
    if (shouldReload) {
      window.location.reload();
    }
  };

  const triggerScopeChange = (action: 'grant' | 'revoke', email: string) => {
    const clean = email.trim().toLowerCase();
    if (!EMAIL_RE.test(clean)) {
      setGrantError('Please enter a valid email address.');
      return;
    }
    setGrantError(null);
    if (onScopeSubmit) {
      onScopeSubmit(action, clean);
      return;
    }
    setPendingScope({ action, email: clean });
    window.setTimeout(() => {
      scopeFormRef.current?.submit();
    }, 0);
  };

  const handleGrantFormSubmit = (e: React.FormEvent<HTMLFormElement>) => {
    e.preventDefault();
    const clean = newAllUnitsEmail.trim().toLowerCase();
    if (!EMAIL_RE.test(clean)) {
      setGrantError('Please enter a valid email address.');
      return;
    }
    triggerScopeChange('grant', clean);
  };

  const filterPills: Array<{ key: LeaderFilterKey; label: string; count: number }> = [
    { key: 'all', label: 'All', count: counts.all },
    { key: 'all_units', label: 'All-Units', count: counts.allUnits },
    { key: 'unit_leaders', label: 'Unit Leaders', count: counts.unitLeaders },
    { key: 'never_logged_in', label: 'Never Logged In', count: counts.neverLoggedIn },
    { key: 'not_invited', label: 'Not Invited', count: counts.notInvited },
  ];

  return (
    <div className="ems-leader-access">
      {dispatchResult && (
        <div className="notice notice-success is-dismissible" role="status" style={{ marginTop: '12px' }}>
          <p>
            Sent <strong>{dispatchResult.sent_count ?? 0}</strong> leader invitation email(s).
            {(dispatchResult.failed_count ?? 0) > 0 ? ` Failed: ${dispatchResult.failed_count}.` : ''}
          </p>
        </div>
      )}

      {/* Hidden POST form for Grant / Revoke All-Units scope changes */}
      <form ref={scopeFormRef} method="post" action={formAction} style={{ display: 'none' }} aria-hidden="true">
        <input type="hidden" name="_wpnonce" value={formNonce} />
        {pendingScope?.action === 'grant' && (
          <>
            <input type="hidden" name="ems_all_units_leader_email" value={pendingScope.email} />
            <input type="hidden" name="ems_add_all_units_leader" value="1" />
          </>
        )}
        {pendingScope?.action === 'revoke' && (
          <input type="hidden" name="ems_remove_all_units_leader" value={pendingScope.email} />
        )}
      </form>

      {/* Compact Unified Toolbar */}
      <div className="ems-leader-access__toolbar">
        <div className="ems-leader-access__toolbar-row">
          <div className="ems-pill-group" role="tablist" aria-label="Filter leaders">
            {filterPills.map((pill) => {
              const isActive = activeFilter === pill.key;
              return (
                <button
                  key={pill.key}
                  type="button"
                  role="tab"
                  aria-selected={isActive}
                  className={`ems-filter-pill${isActive ? ' ems-filter-pill--active' : ''}`}
                  onClick={() => setActiveFilter(pill.key)}
                >
                  {pill.label}{' '}
                  <span className="ems-leader-access__pill-count">({pill.count})</span>
                </button>
              );
            })}
          </div>

          <div className="ems-leader-access__search-wrap">
            <input
              type="search"
              className="ems-leader-access__search-input"
              value={searchQuery}
              onChange={(e) => setSearchQuery(e.target.value)}
              placeholder="Search email, username, or unit…"
              aria-label="Search leaders"
            />
          </div>
        </div>

        <div className="ems-leader-access__toolbar-row ems-leader-access__toolbar-row--actions">
          <form onSubmit={handleGrantFormSubmit} className="ems-leader-access__grant-form" noValidate>
            <input
              type="email"
              className="ems-leader-access__grant-input"
              value={newAllUnitsEmail}
              onChange={(e) => {
                setNewAllUnitsEmail(e.target.value);
                if (grantError) setGrantError(null);
              }}
              placeholder="+ Grant All-Units Access (email)"
              aria-label="Grant All-Units Access email"
            />
            <button type="submit" className="button button-secondary">
              Add
            </button>
            {grantError && (
              <span className="ems-leader-access__grant-error" role="alert">
                {grantError}
              </span>
            )}
          </form>

          <button
            type="button"
            className="button button-primary"
            disabled={counts.notInvited === 0}
            onClick={() => void openModal('')}
          >
            Invite All Uninvited Leaders ({counts.notInvited})
          </button>
        </div>
      </div>

      {/* Unified Table */}
      {normalizedLeaders.length === 0 ? (
        <div className="card ems-leader-access__empty">
          <h3>No Leaders Found</h3>
          <p className="description">
            No unit leader email addresses are configured. Switch to &ldquo;Units &amp; Districts&rdquo; to assign
            leader emails to your units, or grant All-Units access above.
          </p>
        </div>
      ) : filteredLeaders.length === 0 ? (
        <div className="card ems-leader-access__empty">
          <p className="description">No leaders match the current filter or search query.</p>
          <button
            type="button"
            className="button button-secondary"
            onClick={() => {
              setActiveFilter('all');
              setSearchQuery('');
            }}
          >
            Reset filters
          </button>
        </div>
      ) : (
        <table className="wp-list-table widefat striped ems-leaders-table">
          <thead>
            <tr>
              <th className="ems-leaders-table__col-email">Leader Email</th>
              <th className="ems-leaders-table__col-account">WordPress Account</th>
              <th className="ems-leaders-table__col-units">Assigned Units</th>
              <th className="ems-leaders-table__col-status">Status</th>
              <th className="ems-leaders-table__col-actions">Actions</th>
            </tr>
          </thead>
          <tbody>
            {filteredLeaders.map((leader) => {
              const { accessStatus: status, user, isAllUnits } = leader;
              const isActive = status.loggedIn;
              const isInvitedPending = status.invited && !status.loggedIn;

              return (
                <tr key={leader.email} className={isAllUnits ? 'ems-leaders-table__row--all-units' : undefined}>
                  <td>
                    <strong className="ems-leader-access__email">{leader.email}</strong>
                  </td>

                  <td>
                    {user ? (
                      <>
                        <div>
                          <strong>{user.displayName || user.userLogin}</strong>{' '}
                          <span className="ems-leader-access__user-id">(ID: {user.id})</span>
                        </div>
                        {!user.hasLeaderRole && (
                          <div className="ems-leader-access__role-warn">
                            <span
                              className="ems-status-badge ems-status-badge--failed"
                              title="This WordPress user does not currently have the EMS Leader role."
                            >
                              Missing EMS Leader Role
                            </span>
                          </div>
                        )}
                        {user.editUrl && (
                          <div className="ems-leader-access__edit-link">
                            <a href={user.editUrl} target="_blank" rel="noopener noreferrer">
                              Edit User &rarr;
                            </a>
                          </div>
                        )}
                      </>
                    ) : (
                      <span className="ems-leader-access__no-account">No WP account yet</span>
                    )}
                  </td>

                  <td>
                    <div className="ems-leader-access__units">
                      {isAllUnits && (
                        <span
                          className="ems-leader-access__all-units-badge"
                          title="Read access to all units and teams on the Leader Dashboard"
                        >
                          All Units
                        </span>
                      )}
                      {leader.units.map((unit, idx) => (
                        <span
                          key={`${unit.id}-${unit.name}-${idx}`}
                          className="ems-leader-access__unit-tag"
                          title={unit.unitId ? `Unit ID: ${unit.unitId}` : undefined}
                        >
                          {formatUnitLabel(unit)}
                        </span>
                      ))}
                      {!isAllUnits && leader.units.length === 0 && (
                        <span className="ems-leader-access__muted">&mdash;</span>
                      )}
                    </div>
                  </td>

                  <td>
                    {isActive ? (
                      <div className="ems-leader-access__status-cell">
                        <span
                          className="ems-status-badge ems-status-badge--active"
                          title={status.lastLoginAt ? `Last login: ${status.lastLoginAt}` : 'Active'}
                        >
                          Active
                        </span>
                        {status.lastLoginAt && (
                          <span className="ems-leader-access__status-meta">
                            {formatLastLoginDate(status.lastLoginAt)}
                          </span>
                        )}
                      </div>
                    ) : isInvitedPending ? (
                      <span
                        className="ems-status-badge ems-status-badge--pending"
                        title={status.invitedAt ? `Invited: ${status.invitedAt}` : 'Invited'}
                      >
                        Invited · Never logged in
                      </span>
                    ) : (
                      <span className="ems-status-badge ems-status-badge--archived">Not Invited</span>
                    )}
                  </td>

                  <td className="ems-leader-access__actions-cell">
                    <div className="ems-leader-access__row-actions">
                      <button
                        type="button"
                        className="button button-small"
                        onClick={() => void openModal(leader.email)}
                      >
                        {status.invited || status.loggedIn ? 'Resend Invite' : 'Send Invite'}
                      </button>
                      {isAllUnits ? (
                        <button
                          type="button"
                          className="button button-small ems-leader-access__revoke-btn"
                          onClick={() => triggerScopeChange('revoke', leader.email)}
                        >
                          Revoke All-Units
                        </button>
                      ) : (
                        <button
                          type="button"
                          className="button button-small"
                          onClick={() => triggerScopeChange('grant', leader.email)}
                        >
                          Grant All-Units
                        </button>
                      )}
                    </div>
                  </td>
                </tr>
              );
            })}
          </tbody>
        </table>
      )}

      <TeamEmailDispatchModal
        isOpen={isOpen}
        onClose={handleCloseModal}
        mode="leader_invite"
        title={targetEmail ? `Send Leader Invitation — ${targetEmail}` : 'Invite All Uninvited Leaders'}
        subtitle="Uses the Unit Leader Invitation template & addressing policy"
        recipients={recipients}
        loadingPreview={loadingPreview}
        previewError={previewError}
        sampleEmail={sampleEmail}
        selectedIds={selectedIds}
        onToggleRecipient={handleToggleRecipient}
        onToggleSelectAll={handleToggleSelectAll}
        dispatching={dispatching}
        dispatchError={dispatchError}
        dispatchResult={dispatchResult}
        onDispatch={handleDispatch}
        emptyMessage="All leaders with valid emails have already been invited or logged in."
      />
    </div>
  );
};
