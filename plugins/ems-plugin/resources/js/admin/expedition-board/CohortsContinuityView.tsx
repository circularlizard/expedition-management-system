import React, { useMemo, useState } from 'react';
import { FontAwesomeIcon } from '@fortawesome/react-fontawesome';
import {
  faCalendarDays,
  faCheck,
  faChevronDown,
  faChevronRight,
  faCopy,
  faLink,
  faPlus,
  faRightLeft,
  faTrash,
  faTriangleExclamation,
  faXmark,
} from '@fortawesome/free-solid-svg-icons';
import { BulkMoveTeamsModal } from './BulkMoveTeamsModal';
import { BulkCopyTeamsModal } from './BulkCopyTeamsModal';
import { getUnitDistrictMap, getUniqueDistricts, normalize } from '../signups-board/tableUtils';
import {
  ConfirmedTeammateEdge,
  MatrixEvent,
  MatrixExplorer,
  NotifyModalOptions,
  formatDateShort,
  fuzzyMatchExplorer,
  hasValidFirstAid,
  isWishlistMatch,
  parseWishlistTokens,
} from './cohortTypes';

export interface CohortsContinuityViewProps {
  level: string;
  transport: string;
  rootUrl: string;
  nonce: string;
  units: any[];
  cohorts: any[];
  trainingEvents?: MatrixEvent[];
  practiceEvents: MatrixEvent[];
  qualifierEvents: MatrixEvent[];
  trainingExplorers?: MatrixExplorer[];
  practiceExplorers: MatrixExplorer[];
  qualifierExplorers: MatrixExplorer[];
  onRefreshAll: () => Promise<void>;
  onFeedback: (msg: { ok: boolean; msg: string } | null) => void;
  onViewAsn?: (scoutId: number) => void;
  onOpenNotifyModal?: (opts: NotifyModalOptions) => void;
  onOpenEvent?: (eventId: number) => void;
  onInspectExplorer?: (target: { scoutId?: number; signupId?: number }) => void;
  onOpenConflictResolver?: (signupId?: number) => void;
}

interface HoveredExplorerInfo {
  expedition_signup_id: number;
  first_name: string;
  last_name: string;
  wishlist: string;
  practiceAvail: string[];
  qualifierAvail: string[];
}

function getOfferStatusBadge(member: any): { label: string; bg: string; color: string; border: string } {
  const offer = String(member.offer_status || 'pending').toLowerCase();
  const notif = String(member.notification_status || 'draft').toLowerCase();
  if (offer === 'accepted') return { label: 'Accepted', bg: '#dcfce7', color: '#166534', border: '#86efac' };
  if (offer === 'queried') return { label: 'Queried', bg: '#fef3c7', color: '#92400e', border: '#f59e0b' };
  if (offer === 'declined') return { label: 'Declined', bg: '#fee2e2', color: '#991b1b', border: '#fca5a5' };
  if (notif === 'notified') return { label: 'Offer Sent', bg: '#dbeafe', color: '#1e40af', border: '#93c5fd' };
  if (notif === 're_notify_needed') return { label: 'Re-notify', bg: '#fef3c7', color: '#92400e', border: '#f59e0b' };
  return { label: 'Draft', bg: '#f1f5f9', color: '#475569', border: '#cbd5e1' };
}

function extractWishlistFromPrefs(prefsJson: string | null): string {
  if (!prefsJson) return '';
  try {
    const parsed = JSON.parse(prefsJson);
    return typeof parsed?.exped_team_names === 'string' ? parsed.exped_team_names : '';
  } catch {
    return '';
  }
}

function extractAvailCodesFromPrefs(prefsJson: string | null, stage: 'practice' | 'qualifier'): string[] {
  if (!prefsJson) return [];
  try {
    const parsed = JSON.parse(prefsJson);
    const raw = stage === 'practice' ? parsed?.exped_practice_dates : parsed?.exped_qualifier_dates;
    if (!Array.isArray(raw)) return [];
    return raw.map((c: unknown) => String(c || '').trim().toUpperCase()).filter(Boolean);
  } catch {
    return [];
  }
}

const TEAM_VIEW_MODE_STORAGE_KEY = 'ems_team_builder_view_mode';

type AwardLevel = 'bronze' | 'silver' | 'gold' | 'other';

const AWARD_LEVEL_ORDER: AwardLevel[] = ['bronze', 'silver', 'gold', 'other'];

const AWARD_LEVEL_LABELS: Record<AwardLevel, string> = {
  bronze: 'Bronze',
  silver: 'Silver',
  gold: 'Gold',
  other: 'Other',
};

function normalizeAwardLevel(raw?: string | null): AwardLevel {
  const v = String(raw || '').trim().toLowerCase();
  if (v === 'bronze' || v === 'silver' || v === 'gold') return v;
  return 'other';
}

function readStoredViewMode(): 'by_event' | 'matched' {
  try {
    const stored = localStorage.getItem(TEAM_VIEW_MODE_STORAGE_KEY);
    if (stored === 'matched') return 'matched';
    return 'by_event';
  } catch {
    return 'by_event';
  }
}

export default function CohortsContinuityView({
  level,
  transport,
  rootUrl,
  nonce,
  units,
  cohorts: teams,
  trainingEvents = [],
  practiceEvents,
  qualifierEvents,
  trainingExplorers = [],
  practiceExplorers,
  qualifierExplorers,
  onRefreshAll,
  onFeedback,
  onViewAsn,
  onOpenNotifyModal,
  onOpenEvent,
  onInspectExplorer,
  onOpenConflictResolver,
}: CohortsContinuityViewProps) {
  const unitDistrictMap = useMemo(() => getUnitDistrictMap(units), [units]);

  // ── Left Pool Filters ──────────────────────────────────────────────────────
  const [searchQuery, setSearchQuery] = useState('');
  const [districtFilter, setDistrictFilter] = useState('all');
  const [unitFilter, setUnitFilter] = useState('all');
  const [asnFilter, setAsnFilter] = useState('all');
  const [stageFilter, setStageFilter] = useState<'all' | 'training' | 'practice' | 'qualifier'>('all');
  const [teamSearchQuery, setTeamSearchQuery] = useState('');
  const [eventFilter, setEventFilter] = useState<string>('all');
  const [statusFilter, setStatusFilter] = useState<'all' | 'draft' | 'notified' | 'attention'>('all');
  const [eventSectionOverrides, setEventSectionOverrides] = useState<Record<string, boolean>>({});
  const [collapsedTeamIds, setCollapsedTeamIds] = useState<Record<number, boolean>>({});
  const [selectedTeamIds, setSelectedTeamIds] = useState<number[]>([]);
  const [bulkMoveModalOpen, setBulkMoveModalOpen] = useState<boolean>(false);
  const [bulkCopyModalOpen, setBulkCopyModalOpen] = useState<boolean>(false);
  const [groupByUnit, setGroupByUnit] = useState(false);
  const [hideAllocated, setHideAllocated] = useState(true);
  const [viewMode, setViewModeState] = useState<'by_event' | 'matched'>(readStoredViewMode);
  const setViewMode = (next: 'by_event' | 'matched') => {
    setViewModeState(next);
    try {
      localStorage.setItem(TEAM_VIEW_MODE_STORAGE_KEY, next);
    } catch {
      // Ignore if localStorage is unavailable
    }
  };
  const [poolCollapsed, setPoolCollapsed] = useState<boolean>(false);
  const [poolManualToggle, setPoolManualToggle] = useState<boolean>(false);

  // ── Selection & Team Actions ───────────────────────────────────────────────
  const [selectedSignupIds, setSelectedSignupIds] = useState<number[]>([]);
  const [hoveredExplorer, setHoveredExplorer] = useState<HoveredExplorerInfo | null>(null);
  const [newTeamExpId, setNewTeamExpId] = useState<string>('');
  const [newTeamCode, setNewTeamCode] = useState<string>('');
  const [copyingTeamId, setCopyingTeamId] = useState<number | null>(null);
  const [copyTargetExpId, setCopyTargetExpId] = useState<string>('');
  const [movingTeamId, setMovingTeamId] = useState<number | null>(null);
  const [moveTeamTargetExpId, setMoveTeamTargetExpId] = useState<string>('');
  const [movingMember, setMovingMember] = useState<{
    teamId: number;
    signupId: number;
    scoutId: number;
    name: string;
    stage: 'training' | 'practice' | 'qualifier';
  } | null>(null);
  const [moveTargetTeamId, setMoveTargetTeamId] = useState<string>('');
  const [draggedMember, setDraggedMember] = useState<{
    fromTeamId: number;
    signupId: number;
    scoutId: number;
    name: string;
    stage: 'training' | 'practice' | 'qualifier';
  } | null>(null);
  const [dropTargetTeamId, setDropTargetTeamId] = useState<number | null>(null);
  const [busy, setBusy] = useState<boolean>(false);

  const allEvents = useMemo(
    () => [
      ...trainingEvents.map((e) => ({ ...e, stage: 'training' as const })),
      ...practiceEvents.map((e) => ({ ...e, stage: 'practice' as const })),
      ...qualifierEvents.map((e) => ({ ...e, stage: 'qualifier' as const })),
    ],
    [trainingEvents, practiceEvents, qualifierEvents]
  );

  // Merge training, practice & qualifier explorers keyed by expedition_signup_id
  const mergedExplorers = useMemo(() => {
    const map = new Map<
      number,
      {
        expedition_signup_id: number;
        scout_id: number;
        first_name: string;
        last_name: string;
        unit_name: string;
        district: string;
        team_preferences: string;
        trainingAvail: string[];
        practiceAvail: string[];
        qualifierAvail: string[];
        has_asn: boolean;
        additional_support_needs: string;
        asn_validated: number | null;
        first_aid_status: string;
        first_aid_expiry: string | null;
        confirmed_preferences: ConfirmedTeammateEdge[];
      }
    >();

    const extractEdges = (exp: MatrixExplorer): ConfirmedTeammateEdge[] => {
      const raw = exp.confirmed_preferences ?? exp.teammate_preferences ?? [];
      return Array.isArray(raw) ? raw : [];
    };

    for (const exp of practiceExplorers) {
      const id = exp.expedition_signup_id;
      if (!id) continue;
      map.set(id, {
        expedition_signup_id: id,
        scout_id: exp.scout_id,
        first_name: exp.first_name,
        last_name: exp.last_name,
        unit_name: exp.unit_name || 'Unassigned',
        district: exp.district || '',
        team_preferences: exp.team_preferences || '',
        trainingAvail: [],
        practiceAvail: exp.available_events || [],
        qualifierAvail: [],
        has_asn: exp.has_asn,
        additional_support_needs: exp.additional_support_needs || '',
        asn_validated: exp.asn_validated ?? null,
        first_aid_status: exp.first_aid_status || 'none',
        first_aid_expiry: exp.first_aid_expiry ?? null,
        confirmed_preferences: extractEdges(exp),
      });
    }

    for (const exp of qualifierExplorers) {
      const id = exp.expedition_signup_id;
      if (!id) continue;
      const existing = map.get(id);
      if (existing) {
        existing.qualifierAvail = exp.available_events || [];
        if (existing.confirmed_preferences.length === 0) {
          existing.confirmed_preferences = extractEdges(exp);
        }
      } else {
        map.set(id, {
          expedition_signup_id: id,
          scout_id: exp.scout_id,
          first_name: exp.first_name,
          last_name: exp.last_name,
          unit_name: exp.unit_name || 'Unassigned',
          district: exp.district || '',
          team_preferences: exp.team_preferences || '',
          trainingAvail: [],
          practiceAvail: [],
          qualifierAvail: exp.available_events || [],
          has_asn: exp.has_asn,
          additional_support_needs: exp.additional_support_needs || '',
          asn_validated: exp.asn_validated ?? null,
          first_aid_status: exp.first_aid_status || 'none',
          first_aid_expiry: exp.first_aid_expiry ?? null,
          confirmed_preferences: extractEdges(exp),
        });
      }
    }

    for (const exp of trainingExplorers) {
      const id = exp.expedition_signup_id;
      if (!id) continue;
      const existing = map.get(id);
      if (existing) {
        existing.trainingAvail = exp.available_events || [];
        if (existing.confirmed_preferences.length === 0) {
          existing.confirmed_preferences = extractEdges(exp);
        }
      } else {
        map.set(id, {
          expedition_signup_id: id,
          scout_id: exp.scout_id,
          first_name: exp.first_name,
          last_name: exp.last_name,
          unit_name: exp.unit_name || 'Unassigned',
          district: exp.district || '',
          team_preferences: exp.team_preferences || '',
          trainingAvail: exp.available_events || [],
          practiceAvail: [],
          qualifierAvail: [],
          has_asn: exp.has_asn,
          additional_support_needs: exp.additional_support_needs || '',
          asn_validated: exp.asn_validated ?? null,
          first_aid_status: exp.first_aid_status || 'none',
          first_aid_expiry: exp.first_aid_expiry ?? null,
          confirmed_preferences: extractEdges(exp),
        });
      }
    }

    return Array.from(map.values());
  }, [trainingExplorers, practiceExplorers, qualifierExplorers]);

  const assignmentMaps = useMemo(() => {
    const train = new Map<number, string>();
    const prac = new Map<number, string>();
    const qual = new Map<number, string>();
    for (const t of teams) {
      for (const m of t.members || []) {
        const sid = Number(m.expedition_signup_id || 0);
        if (sid <= 0) continue;
        if (t.stage === 'training') train.set(sid, t.name);
        else if (t.stage === 'practice') prac.set(sid, t.name);
        else qual.set(sid, t.name);
      }
    }
    return { train, prac, qual };
  }, [teams]);

  const uniqueDistricts = useMemo(
    () => getUniqueDistricts(units, mergedExplorers, unitDistrictMap),
    [units, mergedExplorers, unitDistrictMap]
  );

  const poolUnits = useMemo(() => {
    const set = new Set<string>();
    mergedExplorers.forEach((e) => {
      if (e.unit_name) set.add(e.unit_name);
    });
    return Array.from(set).sort((a, b) => a.localeCompare(b));
  }, [mergedExplorers]);

  const explorerLookupList = useMemo(
    () =>
      mergedExplorers.map((e) => ({
        id: e.expedition_signup_id,
        name: `${e.first_name} ${e.last_name}`.trim(),
      })),
    [mergedExplorers]
  );

  const matchedIdsBySignup = useMemo(() => {
    const map = new Map<number, number[]>();
    const addEdge = (fromId: number, toId: number) => {
      if (fromId === toId) return;
      const list = map.get(fromId) || [];
      if (!list.includes(toId)) list.push(toId);
      map.set(fromId, list);
    };

    for (const exp of mergedExplorers) {
      const avoided = new Set<number>();
      for (const edge of exp.confirmed_preferences) {
        if (!edge.target_signup_id) continue;
        const status = (edge.match_status || 'confirmed').toLowerCase();
        if (status !== 'confirmed' && status !== 'auto_matched') continue;
        if (edge.preference_type === 'avoid') {
          avoided.add(edge.target_signup_id);
        } else {
          addEdge(exp.expedition_signup_id, edge.target_signup_id);
          addEdge(edge.target_signup_id, exp.expedition_signup_id);
        }
      }

      // Fallback to free-text wishlist token matching when no explicit avoid edge blocks it
      for (const token of parseWishlistTokens(exp.team_preferences)) {
        const hit = fuzzyMatchExplorer(token, explorerLookupList, exp.expedition_signup_id);
        if (hit && !avoided.has(hit.id)) {
          addEdge(exp.expedition_signup_id, hit.id);
        }
      }
      for (const other of mergedExplorers) {
        if (other.expedition_signup_id === exp.expedition_signup_id) continue;
        if (avoided.has(other.expedition_signup_id)) continue;
        if (
          isWishlistMatch(
            exp.first_name,
            exp.last_name,
            exp.team_preferences,
            other.first_name,
            other.last_name,
            other.team_preferences
          )
        ) {
          addEdge(exp.expedition_signup_id, other.expedition_signup_id);
        }
      }
    }
    return map;
  }, [mergedExplorers, explorerLookupList]);

  const selectExplorerAndMatches = (signupId: number) => {
    const matches = matchedIdsBySignup.get(signupId) || [];
    setSelectedSignupIds((prev) => Array.from(new Set([...prev, signupId, ...matches])));
  };

  const filteredPool = useMemo(() => {
    return mergedExplorers
      .filter((exp) => {
        const inTrain = assignmentMaps.train.has(exp.expedition_signup_id);
        const inPrac = assignmentMaps.prac.has(exp.expedition_signup_id);
        const inQual = assignmentMaps.qual.has(exp.expedition_signup_id);
        if (hideAllocated) {
          if (stageFilter === 'training' && inTrain) return false;
          if (stageFilter === 'practice' && inPrac) return false;
          if (stageFilter === 'qualifier' && inQual) return false;
          if (stageFilter === 'all' && inPrac && inQual) return false;
        }
        if (districtFilter !== 'all') {
          const itemDistrict = (exp.district || unitDistrictMap[exp.unit_name] || '').trim() || 'Unassigned';
          if (normalize(itemDistrict) !== normalize(districtFilter)) return false;
        }
        if (unitFilter !== 'all' && exp.unit_name !== unitFilter) return false;
        if (asnFilter !== 'all') {
          const hasNeeds = Boolean(exp.additional_support_needs && exp.additional_support_needs.trim() !== '');
          if (asnFilter === 'has_asn' && !hasNeeds) return false;
          if (asnFilter === 'action_needed' && (!hasNeeds || exp.asn_validated !== 1)) return false;
          if (asnFilter === 'no_action' && (!hasNeeds || exp.asn_validated !== 0)) return false;
          if (asnFilter === 'unreviewed' && (!hasNeeds || (exp.asn_validated !== null && exp.asn_validated !== undefined))) {
            return false;
          }
        }
        if (searchQuery.trim()) {
          const q = searchQuery.toLowerCase().trim();
          const full = `${exp.first_name} ${exp.last_name}`.toLowerCase();
          const wish = exp.team_preferences.toLowerCase();
          const unit = exp.unit_name.toLowerCase();
          if (!full.includes(q) && !wish.includes(q) && !unit.includes(q)) return false;
        }
        return true;
      })
      .sort((a, b) => `${a.first_name} ${a.last_name}`.localeCompare(`${b.first_name} ${b.last_name}`));
  }, [mergedExplorers, assignmentMaps, hideAllocated, stageFilter, districtFilter, unitFilter, asnFilter, searchQuery, unitDistrictMap]);

  const groupedPool = useMemo(() => {
    if (!groupByUnit) {
      return [['', filteredPool]] as Array<[string, typeof filteredPool]>;
    }
    const groups = new Map<string, typeof filteredPool>();
    for (const exp of filteredPool) {
      const key = exp.unit_name || 'Unassigned Unit';
      const list = groups.get(key) || [];
      list.push(exp);
      groups.set(key, list);
    }
    return Array.from(groups.entries()).sort((a, b) => a[0].localeCompare(b[0]));
  }, [filteredPool, groupByUnit]);

  const checkCompatibility = (
    firstName: string,
    lastName: string,
    wishlist: string,
    pracAvail: string[],
    qualAvail: string[],
    signupId: number
  ) => {
    if (!hoveredExplorer || hoveredExplorer.expedition_signup_id === signupId) {
      return { isMatch: false, compatibleDates: false };
    }
    const confirmedMatch = (matchedIdsBySignup.get(hoveredExplorer.expedition_signup_id) || []).includes(signupId);
    const match =
      confirmedMatch ||
      isWishlistMatch(
        hoveredExplorer.first_name,
        hoveredExplorer.last_name,
        hoveredExplorer.wishlist,
        firstName,
        lastName,
        wishlist
      );
    if (!match) return { isMatch: false, compatibleDates: false };
    const sharedPrac = hoveredExplorer.practiceAvail.some((c) => pracAvail.includes(c));
    const sharedQual = hoveredExplorer.qualifierAvail.some((c) => qualAvail.includes(c));
    return { isMatch: true, compatibleDates: sharedPrac || sharedQual };
  };

  const visibleTeams = useMemo(() => {
    const q = teamSearchQuery.trim().toLowerCase();
    return teams.filter((t) => {
      if (stageFilter !== 'all' && t.stage !== stageFilter) return false;
      if (eventFilter !== 'all') {
        const expIdStr = String(t.expedition_id || '');
        const expCodeStr = String(t.expedition_code || '');
        if (expIdStr !== eventFilter && expCodeStr !== eventFilter) return false;
      }
      const members = t.members || [];
      if (statusFilter === 'draft') {
        const hasDraft =
          members.length === 0 ||
          members.some((m: any) => String(m.notification_status || 'draft').toLowerCase() === 'draft');
        if (!hasDraft) return false;
      } else if (statusFilter === 'notified') {
        const hasNotified = members.some(
          (m: any) => String(m.notification_status || '').toLowerCase() === 'notified'
        );
        if (!hasNotified) return false;
      } else if (statusFilter === 'attention') {
        const faCount = members.filter((m: any) =>
          hasValidFirstAid(m.first_aid_level, m.first_aid_status, m.first_aid_expiry)
        ).length;
        const hasStatusFlag = members.some((m: any) =>
          ['re_notify_needed', 'queried', 'declined'].includes(String(m.offer_status || '').toLowerCase()) ||
          String(m.notification_status || '').toLowerCase() === 're_notify_needed'
        );
        const needsAttention = members.length < 4 || members.length > 7 || faCount === 0 || hasStatusFlag;
        if (!needsAttention) return false;
      }
      if (q) {
        const teamText = `${t.name || ''} ${t.team_code || ''} ${t.expedition_code || ''} ${t.expedition_title || ''}`.toLowerCase();
        const memberMatch = members.some((m: any) =>
          `${m.first_name || ''} ${m.last_name || ''} ${m.unit_name || ''}`.toLowerCase().includes(q)
        );
        if (!teamText.includes(q) && !memberMatch) return false;
      }
      return true;
    });
  }, [teams, stageFilter, eventFilter, statusFilter, teamSearchQuery]);

  const selectedTeams = useMemo(() => {
    const idSet = new Set(selectedTeamIds);
    return teams.filter((t) => idSet.has(Number(t.team_post_id || t.id)));
  }, [teams, selectedTeamIds]);

  const toggleTeamSelection = (teamId: number) => {
    setSelectedTeamIds((prev) =>
      prev.includes(teamId) ? prev.filter((id) => id !== teamId) : [...prev, teamId]
    );
  };

  const toggleTeamCollapsed = (teamId: number) => {
    setCollapsedTeamIds((prev) => ({ ...prev, [teamId]: !prev[teamId] }));
  };

  const { eventLookup, eventByCode } = useMemo(() => {
    const byId = new Map<number, MatrixEvent & { stage: 'training' | 'practice' | 'qualifier' }>();
    const byCode = new Map<string, MatrixEvent & { stage: 'training' | 'practice' | 'qualifier' }>();
    for (const ev of allEvents) {
      byId.set(ev.id, ev);
      if (ev.event_code) {
        byCode.set(`${ev.stage}_${ev.event_code}`, ev);
      }
    }
    return { eventLookup: byId, eventByCode: byCode };
  }, [allEvents]);

  const defaultSingleLevel = useMemo<AwardLevel>(() => {
    const parts = String(level || '')
      .split(',')
      .map((s) => s.trim().toLowerCase())
      .filter(Boolean);
    return parts.length === 1 ? normalizeAwardLevel(parts[0]) : 'other';
  }, [level]);

  const resolveTeamLevel = useMemo(
    () => (t: any): AwardLevel => {
      const tStage: 'training' | 'practice' | 'qualifier' =
        t.stage === 'training' ? 'training' : t.stage === 'qualifier' ? 'qualifier' : 'practice';
      const expId = Number(t.expedition_id || 0);
      const evMeta =
        (expId > 0 ? eventLookup.get(expId) : undefined) ||
        (t.expedition_code ? eventByCode.get(`${tStage}_${t.expedition_code}`) : undefined);
      const candidates = [t.dofe_level, t.level, evMeta?.level, t.members?.[0]?.dofe_level];
      for (const c of candidates) {
        const norm = normalizeAwardLevel(c);
        if (norm !== 'other') return norm;
      }
      return defaultSingleLevel;
    },
    [eventLookup, eventByCode, defaultSingleLevel]
  );

  const resolveEventLevel = useMemo(
    () => (ev: MatrixEvent): AwardLevel => {
      const norm = normalizeAwardLevel(ev.level);
      return norm !== 'other' ? norm : defaultSingleLevel;
    },
    [defaultSingleLevel]
  );

  const activeLevelEntries = useMemo(() => {
    const teamsByLevel = new Map<AwardLevel, any[]>();
    const trainingEventsByLevel = new Map<AwardLevel, MatrixEvent[]>();
    for (const lvl of AWARD_LEVEL_ORDER) {
      teamsByLevel.set(lvl, []);
      trainingEventsByLevel.set(lvl, []);
    }
    for (const team of visibleTeams) {
      const lvl = resolveTeamLevel(team);
      teamsByLevel.get(lvl)!.push(team);
    }
    if (stageFilter === 'training' || stageFilter === 'all') {
      const q = teamSearchQuery.trim().toLowerCase();
      for (const ev of trainingEvents) {
        if (eventFilter !== 'all' && String(ev.id) !== eventFilter && String(ev.event_code) !== eventFilter) {
          continue;
        }
        if (statusFilter === 'notified') continue;
        if (q) {
          const evText = `${ev.event_code || ''} ${ev.title || ''}`.toLowerCase();
          const hasMatchingTeam = visibleTeams.some((t) => Number(t.expedition_id || 0) === Number(ev.id));
          if (!evText.includes(q) && !hasMatchingTeam) continue;
        }
        const lvl = resolveEventLevel(ev);
        trainingEventsByLevel.get(lvl)!.push(ev);
      }
    }

    return AWARD_LEVEL_ORDER.map((lvl) => ({
      lvl,
      teamsInLevel: teamsByLevel.get(lvl) || [],
      trainingEventsInLevel: trainingEventsByLevel.get(lvl) || [],
    })).filter(({ teamsInLevel, trainingEventsInLevel }) => teamsInLevel.length > 0 || trainingEventsInLevel.length > 0);
  }, [visibleTeams, resolveTeamLevel, stageFilter, trainingEvents, eventFilter, statusFilter, teamSearchQuery, resolveEventLevel]);

  const levelEventGroups = useMemo(() => {
    const stageOrder = { training: 0, practice: 1, qualifier: 2 } as const;
    return activeLevelEntries.map(({ lvl, teamsInLevel, trainingEventsInLevel }) => {
      const eventGroupsMap = new Map<
        string,
        {
          key: string;
          expedition_id: number;
          event_code: string;
          event_title: string;
          start_date: string;
          end_date: string;
          stage: 'training' | 'practice' | 'qualifier';
          level: AwardLevel;
          teams: any[];
        }
      >();

      for (const ev of trainingEventsInLevel) {
        const expId = Number(ev.id || 0);
        const eventCode = ev.event_code || 'Unassigned Event';
        const groupKey = `training_${expId || eventCode}`;
        if (!eventGroupsMap.has(groupKey)) {
          eventGroupsMap.set(groupKey, {
            key: groupKey,
            expedition_id: expId,
            event_code: eventCode,
            event_title: ev.title || eventCode,
            start_date: ev.start_date || '',
            end_date: ev.end_date || '',
            stage: 'training',
            level: lvl,
            teams: [],
          });
        }
      }

      for (const team of teamsInLevel) {
        const stageVal: 'training' | 'practice' | 'qualifier' =
          team.stage === 'training' ? 'training' : team.stage === 'qualifier' ? 'qualifier' : 'practice';
        const expId = Number(team.expedition_id || 0);
        const evMeta =
          (expId > 0 ? eventLookup.get(expId) : undefined) ||
          (team.expedition_code ? eventByCode.get(`${stageVal}_${team.expedition_code}`) : undefined);
        const eventCode = team.expedition_code || evMeta?.event_code || 'Unassigned Event';
        const groupKey = `${stageVal}_${expId || eventCode}`;
        let group = eventGroupsMap.get(groupKey);
        if (!group) {
          group = {
            key: groupKey,
            expedition_id: expId || evMeta?.id || 0,
            event_code: eventCode,
            event_title: team.expedition_title || evMeta?.title || eventCode,
            start_date: team.start_date || evMeta?.start_date || '',
            end_date: team.end_date || evMeta?.end_date || '',
            stage: stageVal,
            level: lvl,
            teams: [],
          };
          eventGroupsMap.set(groupKey, group);
        }
        group.teams.push(team);
      }

      const eventGroups = Array.from(eventGroupsMap.values()).sort((a, b) => {
        if (a.stage !== b.stage) return stageOrder[a.stage] - stageOrder[b.stage];
        const dateCmp = a.start_date.localeCompare(b.start_date);
        if (dateCmp !== 0) return dateCmp;
        return a.event_code.localeCompare(b.event_code);
      });

      for (const g of eventGroups) {
        g.teams.sort((a, b) => String(a.name || '').localeCompare(String(b.name || '')));
      }

      return { lvl, teamsInLevel, eventGroups };
    });
  }, [activeLevelEntries, eventLookup, eventByCode]);

  const allVisibleEventGroups = useMemo(
    () => levelEventGroups.flatMap((entry) => entry.eventGroups),
    [levelEventGroups]
  );

  const totalVisibleEventGroups = allVisibleEventGroups.length;
  const defaultSectionExpanded = totalVisibleEventGroups <= 2;

  const isGroupExpanded = (groupKey: string): boolean =>
    groupKey in eventSectionOverrides ? Boolean(eventSectionOverrides[groupKey]) : defaultSectionExpanded;

  const areAllSectionsExpanded =
    allVisibleEventGroups.length > 0 && allVisibleEventGroups.every((g) => isGroupExpanded(g.key));

  const handleToggleAllSections = () => {
    const nextExpanded = !areAllSectionsExpanded;
    setEventSectionOverrides((prev) => {
      const next = { ...prev };
      for (const g of allVisibleEventGroups) {
        next[g.key] = nextExpanded;
      }
      return next;
    });
  };

  const visibleTeamIds = useMemo(
    () => visibleTeams.map((t) => Number(t.team_post_id || t.id)),
    [visibleTeams]
  );

  const allVisibleTeamsSelected =
    visibleTeamIds.length > 0 && visibleTeamIds.every((id) => selectedTeamIds.includes(id));

  const handleToggleSelectAllVisible = () => {
    if (allVisibleTeamsSelected) {
      const visibleSet = new Set(visibleTeamIds);
      setSelectedTeamIds((prev) => prev.filter((id) => !visibleSet.has(id)));
    } else {
      setSelectedTeamIds((prev) => Array.from(new Set([...prev, ...visibleTeamIds])));
    }
  };

  const transportLabel =
    transport === 'biking' ? 'Biking' : transport === 'paddling' ? 'Paddling' : 'Hillwalking';

  const selectedExplorers = useMemo(
    () => mergedExplorers.filter((ex) => selectedSignupIds.includes(ex.expedition_signup_id)),
    [mergedExplorers, selectedSignupIds]
  );

  const scoreEventForExplorers = (
    eventCode: string,
    stage: 'training' | 'practice' | 'qualifier',
    explorersList: Array<{ first_name: string; last_name: string; trainingAvail: string[]; practiceAvail: string[]; qualifierAvail: string[] }>
  ) => {
    const unavailableNames: string[] = [];
    let availableCount = 0;
    for (const ex of explorersList) {
      const avail = stage === 'training' ? ex.trainingAvail : stage === 'practice' ? ex.practiceAvail : ex.qualifierAvail;
      if (avail.includes(eventCode)) {
        availableCount += 1;
      } else {
        unavailableNames.push(`${ex.first_name} ${ex.last_name}`.trim());
      }
    }
    return {
      availableCount,
      total: explorersList.length,
      unavailableNames,
    };
  };

  const otherTeamsByMemberKey = useMemo(() => {
    const map = new Map<string, Array<{ team_post_id: number; name: string; stage: string }>>();
    for (const t of teams) {
      const tid = Number(t.team_post_id || t.id);
      for (const m of t.members || []) {
        const key = m.expedition_signup_id ? `s:${m.expedition_signup_id}` : m.scout_id ? `sc:${m.scout_id}` : '';
        if (!key) continue;
        const list = map.get(key) || [];
        list.push({ team_post_id: tid, name: t.name, stage: t.stage });
        map.set(key, list);
      }
    }
    return map;
  }, [teams]);

  const createTeamForExpedition = async (expeditionId: number, teamCode = '') => {
    if (!expeditionId) return false;
    setBusy(true);
    onFeedback(null);
    try {
      const res = await fetch(`${rootUrl}/teams`, {
        method: 'POST',
        headers: { 'Content-Type': 'application/json', 'X-WP-Nonce': nonce },
        body: JSON.stringify({ expedition_id: expeditionId, team_code: teamCode.trim() }),
      });
      const data = await res.json();
      if (!res.ok) throw new Error(data?.message || 'Failed to create team.');
      onFeedback({ ok: true, msg: `Created team "${data.name}".` });
      await onRefreshAll();
      return true;
    } catch (err: any) {
      onFeedback({ ok: false, msg: err?.message || 'Failed to create team.' });
      return false;
    } finally {
      setBusy(false);
    }
  };

  const handleCreateTeam = async () => {
    if (!newTeamExpId) return;
    const ok = await createTeamForExpedition(Number(newTeamExpId), newTeamCode);
    if (ok) {
      setNewTeamCode('');
    }
  };

  const handleAddSelected = async (teamPostId: number, teamName: string) => {
    if (selectedSignupIds.length === 0) return;
    setBusy(true);
    onFeedback(null);
    try {
      const res = await fetch(`${rootUrl}/teams/${teamPostId}/members`, {
        method: 'POST',
        headers: { 'Content-Type': 'application/json', 'X-WP-Nonce': nonce },
        body: JSON.stringify({ expedition_signup_ids: selectedSignupIds }),
      });
      const data = await res.json();
      if (!res.ok) throw new Error(data?.message || 'Failed to add members.');
      setSelectedSignupIds([]);
      onFeedback({ ok: true, msg: `Added ${data.added ?? 0} explorer(s) to ${teamName}.` });
      await onRefreshAll();
    } catch (err: any) {
      onFeedback({ ok: false, msg: err?.message || 'Failed to add members.' });
    } finally {
      setBusy(false);
    }
  };

  const handleRemoveMember = async (teamPostId: number, signupOrScoutId: number, name: string) => {
    setBusy(true);
    onFeedback(null);
    try {
      const res = await fetch(`${rootUrl}/teams/${teamPostId}/members/${signupOrScoutId}`, {
        method: 'DELETE',
        headers: { 'X-WP-Nonce': nonce },
      });
      if (!res.ok) throw new Error('Failed to remove member.');
      onFeedback({ ok: true, msg: `Removed ${name} from team.` });
      await onRefreshAll();
    } catch (err: any) {
      onFeedback({ ok: false, msg: err?.message || 'Failed to remove member.' });
    } finally {
      setBusy(false);
    }
  };

  const handleMoveMember = async (
    fromTeamId: number,
    toTeamId: number,
    member: { signupId: number; scoutId: number; name: string },
    toTeamName?: string
  ) => {
    if (!toTeamId || fromTeamId === toTeamId) return;
    setBusy(true);
    onFeedback(null);
    try {
      const res = await fetch(`${rootUrl}/teams/${fromTeamId}/members/move`, {
        method: 'POST',
        headers: { 'Content-Type': 'application/json', 'X-WP-Nonce': nonce },
        body: JSON.stringify({
          target_team_id: toTeamId,
          expedition_signup_id: member.signupId,
          scout_id: member.scoutId,
        }),
      });
      const data = await res.json().catch(() => ({}));
      if (!res.ok) throw new Error(data?.message || 'Failed to move member.');
      setMovingMember(null);
      setMoveTargetTeamId('');
      setDraggedMember(null);
      setDropTargetTeamId(null);
      const targetLabel = toTeamName || teams.find((t) => Number(t.team_post_id || t.id) === toTeamId)?.name || `Team #${toTeamId}`;
      const reNotifyNote = data?.notification_status === 're_notify_needed' ? ' (marked for re-notification)' : '';
      onFeedback({ ok: true, msg: `Moved ${member.name} to ${targetLabel}${reNotifyNote}.` });
      await onRefreshAll();
    } catch (err: any) {
      onFeedback({ ok: false, msg: err?.message || 'Failed to move member.' });
    } finally {
      setBusy(false);
    }
  };

  const handleDeleteTeam = async (teamPostId: number, name: string) => {
    if (!window.confirm(`Delete team "${name}"? Members will return to the unassigned pool.`)) return;
    setBusy(true);
    onFeedback(null);
    try {
      const res = await fetch(`${rootUrl}/teams/${teamPostId}`, {
        method: 'DELETE',
        headers: { 'X-WP-Nonce': nonce },
      });
      if (!res.ok) {
        const errBody = await res.json().catch(() => ({}));
        throw new Error(errBody?.message || 'Failed to delete team.');
      }
      onFeedback({ ok: true, msg: `Deleted team "${name}".` });
      await onRefreshAll();
    } catch (err: any) {
      onFeedback({ ok: false, msg: err?.message || 'Failed to delete team.' });
    } finally {
      setBusy(false);
    }
  };

  const handleCopyToEvent = async (teamPostId: number) => {
    if (!copyTargetExpId) return;
    setBusy(true);
    onFeedback(null);
    try {
      const res = await fetch(`${rootUrl}/teams/${teamPostId}/copy-to-event`, {
        method: 'POST',
        headers: { 'Content-Type': 'application/json', 'X-WP-Nonce': nonce },
        body: JSON.stringify({ target_expedition_id: Number(copyTargetExpId) }),
      });
      const data = await res.json();
      if (!res.ok) throw new Error(data?.message || 'Failed to copy team.');
      const targetEv = allEvents.find((ev) => String(ev.id) === String(copyTargetExpId));
      const stageLabel =
        targetEv?.stage === 'training' ? 'Training' : targetEv?.stage === 'practice' ? 'Practice' : 'Qualifier';
      setCopyingTeamId(null);
      setCopyTargetExpId('');
      onFeedback({
        ok: true,
        msg: `Copied ${data.copied_count} member(s) into ${stageLabel} team "${data.name}".`,
      });
      await onRefreshAll();
    } catch (err: any) {
      onFeedback({ ok: false, msg: err?.message || 'Failed to copy team.' });
    } finally {
      setBusy(false);
    }
  };

  const handleMoveTeamToEvent = async (teamPostId: number, currentName: string) => {
    if (!moveTeamTargetExpId) return;
    setBusy(true);
    onFeedback(null);
    try {
      const targetId = Number(moveTeamTargetExpId);
      const res = await fetch(`${rootUrl}/teams/${teamPostId}/move`, {
        method: 'POST',
        headers: { 'Content-Type': 'application/json', 'X-WP-Nonce': nonce },
        body: JSON.stringify({ target_event_id: targetId }),
      });
      const data = await res.json();
      if (!res.ok) throw new Error(data?.message || 'Failed to move team.');
      const targetEv = allEvents.find((ev) => Number(ev.id) === targetId);
      const targetLabel = targetEv ? targetEv.event_code : `Event #${targetId}`;
      const reNotifyNote =
        data?.re_notify_count > 0
          ? ` (${data.re_notify_count} member(s) marked for re-notification)`
          : '';
      setMovingTeamId(null);
      setMoveTeamTargetExpId('');
      onFeedback({
        ok: true,
        msg: `Moved team "${currentName}" to ${targetLabel} as "${data.name}"${reNotifyNote}.`,
      });
      await onRefreshAll();
    } catch (err: any) {
      onFeedback({ ok: false, msg: err?.message || 'Failed to move team.' });
    } finally {
      setBusy(false);
    }
  };

  const isPoolAutoCollapsed = hideAllocated && filteredPool.length === 0 && !poolManualToggle;
  const effectivePoolCollapsed = poolCollapsed || isPoolAutoCollapsed;

  return (
    <div className={`ems-team-builder-layout ${effectivePoolCollapsed ? 'ems-team-builder-layout--collapsed' : ''}`}>
      {/* Left: Collapsible Explorers Pool */}
      {effectivePoolCollapsed ? (
        <div
          className="ems-panel ems-pool-collapsed-bar"
          role="button"
          tabIndex={0}
          aria-label="Expand Explorers Pool"
          title="Expand Explorers Pool"
          onClick={() => {
            setPoolManualToggle(true);
            setPoolCollapsed(false);
          }}
          onKeyDown={(e) => {
            if (e.key === 'Enter' || e.key === ' ') {
              e.preventDefault();
              setPoolManualToggle(true);
              setPoolCollapsed(false);
            }
          }}
        >
          <button
            type="button"
            className="button button-small"
            aria-label="Expand Pool"
            onClick={(e) => {
              e.stopPropagation();
              setPoolManualToggle(true);
              setPoolCollapsed(false);
            }}
          >
            »
          </button>
          <span className="ems-pool-collapsed-bar__label">Pool ({filteredPool.length})</span>
        </div>
      ) : (
        <div className="ems-panel ems-p-16">
          <div className="ems-flex-between ems-mb-8">
            <h3 className="ems-m-0">Explorers Pool ({filteredPool.length})</h3>
            <div className="ems-flex-center ems-gap-6">
              {selectedSignupIds.length > 0 && (
                <button type="button" className="button button-small" onClick={() => setSelectedSignupIds([])}>
                  Clear ({selectedSignupIds.length})
                </button>
              )}
              <button
                type="button"
                className="button button-small"
                aria-label="Collapse Pool"
                title="Collapse Explorers Pool"
                onClick={() => {
                  setPoolManualToggle(true);
                  setPoolCollapsed(true);
                }}
              >
                «
              </button>
            </div>
          </div>

        <input
          type="search"
          className="regular-text ems-w-full ems-mb-8"
          placeholder="Search name, unit, or wishlist…"
          value={searchQuery}
          onChange={(e) => setSearchQuery(e.target.value)}
        />

        <div style={{ display: 'grid', gridTemplateColumns: '1fr 1fr', gap: '6px', marginBottom: '8px' }}>
          <select className="ems-select ems-select-sm" value={districtFilter} onChange={(e) => setDistrictFilter(e.target.value)}>
            <option value="all">All Districts</option>
            {uniqueDistricts.map((d) => (
              <option key={d} value={d}>{d}</option>
            ))}
          </select>
          <select className="ems-select ems-select-sm" value={unitFilter} onChange={(e) => setUnitFilter(e.target.value)}>
            <option value="all">All Units</option>
            {poolUnits.map((u) => (
              <option key={u} value={u}>{u}</option>
            ))}
          </select>
          <select className="ems-select ems-select-sm" value={asnFilter} onChange={(e) => setAsnFilter(e.target.value)}>
            <option value="all">All ASN</option>
            <option value="has_asn">Has ASN</option>
            <option value="action_needed">Action Needed</option>
            <option value="unreviewed">Unreviewed</option>
          </select>
          <label style={{ display: 'flex', alignItems: 'center', gap: '4px', fontSize: '12px' }}>
            <input type="checkbox" checked={groupByUnit} onChange={(e) => setGroupByUnit(e.target.checked)} />
            Group by Unit
          </label>
        </div>

        <label style={{ display: 'flex', alignItems: 'center', gap: '6px', fontSize: '12px', marginBottom: '10px' }}>
          <input type="checkbox" checked={hideAllocated} onChange={(e) => setHideAllocated(e.target.checked)} />
          Hide already allocated
        </label>

        <div style={{ display: 'flex', flexDirection: 'column', gap: '6px', maxHeight: '62vh', overflowY: 'auto' }}>
          {filteredPool.length === 0 ? (
            <p className="ems-meta-text">No explorers match the current pool filters.</p>
          ) : (
            groupedPool.map(([groupName, groupItems]) => (
              <div key={groupName || 'all'}>
                {groupName && (
                  <div style={{ fontSize: '11px', fontWeight: 700, textTransform: 'uppercase', color: '#475569', padding: '4px 2px' }}>
                    {groupName} ({groupItems.length})
                  </div>
                )}
                {groupItems.map((ex) => {
                  const sid = ex.expedition_signup_id;
                  const checked = selectedSignupIds.includes(sid);
                  const isFA = hasValidFirstAid(null, ex.first_aid_status, ex.first_aid_expiry);
                  const matches = matchedIdsBySignup.get(sid) || [];
                  const compat = checkCompatibility(
                    ex.first_name,
                    ex.last_name,
                    ex.team_preferences,
                    ex.practiceAvail,
                    ex.qualifierAvail,
                    sid
                  );
                  const pracTeam = assignmentMaps.prac.get(sid);
                  const qualTeam = assignmentMaps.qual.get(sid);

                  return (
                    <div
                      key={sid}
                      onMouseEnter={() =>
                        setHoveredExplorer({
                          expedition_signup_id: sid,
                          first_name: ex.first_name,
                          last_name: ex.last_name,
                          wishlist: ex.team_preferences,
                          practiceAvail: ex.practiceAvail,
                          qualifierAvail: ex.qualifierAvail,
                        })
                      }
                      onMouseLeave={() => setHoveredExplorer(null)}
                      style={{
                        display: 'flex',
                        alignItems: 'flex-start',
                        gap: '8px',
                        padding: '7px 8px',
                        marginBottom: '4px',
                        border: '1px solid #e2e8f0',
                        borderRadius: '4px',
                        background: compat.isMatch ? '#eff6ff' : checked ? '#f0fdf4' : '#fff',
                        boxShadow: compat.isMatch
                          ? `inset 3px 0 0 ${compat.compatibleDates ? '#2563eb' : '#f59e0b'}`
                          : undefined,
                      }}
                    >
                      <input
                        type="checkbox"
                        aria-label={`Select ${ex.first_name} ${ex.last_name}`.trim()}
                        checked={checked}
                        onChange={(e) =>
                          setSelectedSignupIds((prev) =>
                            e.target.checked ? [...prev, sid] : prev.filter((id) => id !== sid)
                          )
                        }
                        style={{ marginTop: '3px' }}
                      />
                      <div style={{ flex: 1, minWidth: 0 }}>
                        <div style={{ display: 'flex', alignItems: 'center', flexWrap: 'wrap', gap: '4px', fontSize: '13px' }}>
                          {onInspectExplorer ? (
                            <button
                              type="button"
                              className="button-link"
                              style={{ fontWeight: 600, fontSize: '13px', padding: 0, textAlign: 'left' }}
                              title="Open Explorer 360° drawer"
                              onClick={(e) => {
                                e.preventDefault();
                                e.stopPropagation();
                                onInspectExplorer({
                                  scoutId: ex.scout_id > 0 ? ex.scout_id : undefined,
                                  signupId: sid > 0 ? sid : undefined,
                                });
                              }}
                            >
                              {ex.first_name} {ex.last_name}
                            </button>
                          ) : (
                            <strong>{ex.first_name} {ex.last_name}</strong>
                          )}
                          {isFA && <span className="ems-matrix-tag ems-matrix-tag--fa">FA</span>}
                          {ex.has_asn && onViewAsn && (
                            <button
                              type="button"
                              className="button-link"
                              style={{ fontSize: '11px', color: '#b45309' }}
                              onClick={() => onViewAsn(ex.scout_id)}
                            >
                              ASN
                            </button>
                          )}
                          {matches.length > 0 && (
                            <button
                              type="button"
                              className="button-link"
                              style={{ fontSize: '11px' }}
                              title="Select explorer and wishlist matches"
                              onClick={() => selectExplorerAndMatches(sid)}
                            >
                              <FontAwesomeIcon icon={faLink} /> +{matches.length}
                            </button>
                          )}
                        </div>
                        <div className="ems-meta-text" style={{ fontSize: '11px' }}>
                          {ex.unit_name} &middot;{' '}
                          {pracTeam
                            ? `Prac: ${pracTeam} (avail: ${ex.practiceAvail.join(', ') || 'None'})`
                            : `Prac avail: ${ex.practiceAvail.join(', ') || 'None'}`}{' '}
                          &middot;{' '}
                          {qualTeam
                            ? `Qual: ${qualTeam} (avail: ${ex.qualifierAvail.join(', ') || 'None'})`
                            : `Qual avail: ${ex.qualifierAvail.join(', ') || 'None'}`}
                        </div>
                        {ex.team_preferences && (
                          <div style={{ fontSize: '11px', color: '#475569', marginTop: '2px' }}>
                            Wishlist: <em>{ex.team_preferences}</em>
                          </div>
                        )}
                      </div>
                    </div>
                  );
                })}
              </div>
            ))
          )}
        </div>
      </div>
      )}

      {/* Right: Event Teams */}
      <div style={{ display: 'flex', flexDirection: 'column', gap: '12px' }}>
        <div className="ems-panel ems-p-12 ems-teams-toolbar ems-teams-toolbar--sticky">
          <div className="ems-flex-between ems-wrap ems-gap-8">
            <div className="ems-flex-center ems-gap-8 ems-wrap">
              <select
                aria-label="Select event for new team"
                className="ems-select"
                value={newTeamExpId}
                onChange={(e) => setNewTeamExpId(e.target.value)}
              >
                <option value="">Select event…</option>
                {allEvents.map((ev) => {
                  const score =
                    selectedExplorers.length > 0 && ev.stage !== 'training'
                      ? scoreEventForExplorers(ev.event_code, ev.stage, selectedExplorers)
                      : null;
                  const stageTag = ev.stage === 'training' ? 'Training' : ev.stage === 'practice' ? 'Practice' : 'Qualifier';
                  return (
                    <option key={ev.id} value={String(ev.id)}>
                      [{stageTag}] {ev.event_code} — {ev.title} ({formatDateShort(ev.start_date)})
                      {score ? ` · ${score.availableCount}/${score.total} avail` : ''}
                    </option>
                  );
                })}
              </select>
              <input
                type="text"
                placeholder="Optional team code…"
                value={newTeamCode}
                onChange={(e) => setNewTeamCode(e.target.value)}
                style={{ width: '150px' }}
              />
              <button
                type="button"
                className="button button-primary"
                disabled={busy || !newTeamExpId}
                onClick={handleCreateTeam}
              >
                <FontAwesomeIcon icon={faPlus} /> Create Team
              </button>
            </div>

            <div className="ems-flex-center ems-gap-8 ems-wrap">
              <div className="ems-btn-group" role="group" aria-label="Team grouping view">
                <button
                  type="button"
                  className={`button button-small ${viewMode === 'by_event' ? 'button-primary' : ''}`}
                  aria-pressed={viewMode === 'by_event'}
                  onClick={() => setViewMode('by_event')}
                >
                  <FontAwesomeIcon icon={faCalendarDays} style={{ marginRight: '4px' }} />
                  By Event
                </button>
                <button
                  type="button"
                  className={`button button-small ${viewMode === 'matched' ? 'button-primary' : ''}`}
                  aria-pressed={viewMode === 'matched'}
                  onClick={() => {
                    setViewMode('matched');
                    if (stageFilter !== 'all') setStageFilter('all');
                  }}
                >
                  <FontAwesomeIcon icon={faLink} style={{ marginRight: '4px' }} />
                  Matched Teams
                </button>
              </div>

              <div className="ems-btn-group" role="group" aria-label="Stage Filter">
                {(['all', 'training', 'practice', 'qualifier'] as const).map((st) => (
                  <button
                    key={st}
                    type="button"
                    className={`button button-small ${stageFilter === st ? 'button-primary' : ''}`}
                    onClick={() => {
                      setStageFilter(st);
                      if (st !== 'all' && viewMode === 'matched') {
                        setViewMode('by_event');
                      }
                    }}
                  >
                    {st === 'all' ? 'All Stages' : st === 'training' ? 'Training' : st === 'practice' ? 'Practice' : 'Qualifier'}
                  </button>
                ))}
              </div>
            </div>
          </div>

          <div className="ems-teams-toolbar__filters">
            <div className="ems-flex-center ems-gap-8 ems-wrap">
              <input
                type="search"
                aria-label="Search teams or members"
                placeholder="Search teams, events, or members…"
                value={teamSearchQuery}
                onChange={(e) => setTeamSearchQuery(e.target.value)}
                style={{ width: '220px' }}
              />
              <select
                aria-label="Filter by event"
                className="ems-select ems-select-sm"
                value={eventFilter}
                onChange={(e) => setEventFilter(e.target.value)}
              >
                <option value="all">All Events</option>
                {allEvents.map((ev) => (
                  <option key={`${ev.stage}_${ev.id}`} value={String(ev.id)}>
                    {ev.event_code} — {ev.title} ({formatDateShort(ev.start_date)})
                  </option>
                ))}
              </select>
              <select
                aria-label="Filter by status"
                className="ems-select ems-select-sm"
                value={statusFilter}
                onChange={(e) => setStatusFilter(e.target.value as 'all' | 'draft' | 'notified' | 'attention')}
              >
                <option value="all">All Statuses</option>
                <option value="draft">Has Draft</option>
                <option value="notified">Has Notified</option>
                <option value="attention">Needs Attention</option>
              </select>
            </div>

            <div className="ems-flex-center ems-gap-8 ems-wrap">
              {visibleTeamIds.length > 0 && (
                <label className="ems-select-all-label">
                  <input
                    type="checkbox"
                    checked={allVisibleTeamsSelected}
                    onChange={handleToggleSelectAllVisible}
                    aria-label="Select all visible teams"
                  />
                  <span>Select all ({visibleTeamIds.length})</span>
                </label>
              )}
              {viewMode === 'by_event' && allVisibleEventGroups.length > 0 && (
                <button
                  type="button"
                  className="button button-small"
                  onClick={handleToggleAllSections}
                >
                  {areAllSectionsExpanded ? 'Collapse All' : 'Expand All'}
                </button>
              )}
            </div>
          </div>
        </div>

        {selectedTeams.length > 0 && (
          <div
            className="ems-bulk-actions-bar"
            role="region"
            aria-label="Bulk team actions"
            data-testid="bulk-actions-bar"
          >
            <div className="ems-flex-center ems-gap-8 ems-wrap">
              <strong className="ems-bulk-actions-bar__count">
                {selectedTeams.length} selected
              </strong>
              <button
                type="button"
                className="button button-small"
                onClick={() => setSelectedTeamIds([])}
              >
                Clear
              </button>
            </div>
            <div className="ems-flex-center ems-gap-8 ems-wrap">
              <button
                type="button"
                className="button button-small"
                disabled={busy}
                onClick={() => setBulkMoveModalOpen(true)}
              >
                <FontAwesomeIcon icon={faRightLeft} /> Bulk Move…
              </button>
              <button
                type="button"
                className="button button-small button-primary"
                disabled={busy}
                onClick={() => setBulkCopyModalOpen(true)}
              >
                <FontAwesomeIcon icon={faCopy} /> Bulk Copy…
              </button>
            </div>
          </div>
        )}

        {selectedExplorers.length > 0 && allEvents.length > 0 && (
          <div className="ems-panel ems-p-12" style={{ background: '#f8fafc' }}>
            <div style={{ fontSize: '12px', fontWeight: 600, color: '#334155', marginBottom: '6px' }}>
              Event Availability for {selectedExplorers.length} Selected:
            </div>
            <div style={{ display: 'flex', flexWrap: 'wrap', gap: '6px' }}>
              {allEvents.map((ev) => {
                const score = scoreEventForExplorers(ev.event_code, ev.stage, selectedExplorers);
                const allOk = score.availableCount === score.total;
                const noneOk = score.availableCount === 0;
                return (
                  <span
                    key={`fit_${ev.id}`}
                    className="ems-badge"
                    title={
                      score.unavailableNames.length > 0
                        ? `Unavailable: ${score.unavailableNames.join(', ')}`
                        : 'All selected explorers available'
                    }
                    style={{
                      background: allOk ? '#dcfce7' : noneOk ? '#fee2e2' : '#fef3c7',
                      color: allOk ? '#166534' : noneOk ? '#991b1b' : '#92400e',
                      border: `1px solid ${allOk ? '#86efac' : noneOk ? '#fca5a5' : '#f59e0b'}`,
                    }}
                  >
                    {ev.event_code} ({formatDateShort(ev.start_date)}): {score.availableCount}/{score.total}
                  </span>
                );
              })}
            </div>
          </div>
        )}

        {(() => {
          const getMemberAvailability = (m: any, poolMatch: any) => {
            const pracAvail =
              poolMatch?.practiceAvail && poolMatch.practiceAvail.length > 0
                ? poolMatch.practiceAvail.map((c: string) => String(c || '').trim().toUpperCase()).filter(Boolean)
                : extractAvailCodesFromPrefs(m.expedition_preferences, 'practice');
            const qualAvail =
              poolMatch?.qualifierAvail && poolMatch.qualifierAvail.length > 0
                ? poolMatch.qualifierAvail.map((c: string) => String(c || '').trim().toUpperCase()).filter(Boolean)
                : extractAvailCodesFromPrefs(m.expedition_preferences, 'qualifier');
            return { pracAvail, qualAvail };
          };

          const renderMemberMetaBadges = (
            team: any,
            m: any,
            teamStage: 'training' | 'practice' | 'qualifier',
            poolMatch: any,
            partnerMemberIds?: Set<number>
          ) => {
            const isFA = hasValidFirstAid(m.first_aid_level, m.first_aid_status, m.first_aid_expiry);
            const expCode = String(team.expedition_code || '').trim().toUpperCase();
            const { pracAvail, qualAvail } = getMemberAvailability(m, poolMatch);
            const trainAvail = (poolMatch?.trainingAvail || [])
              .map((c: string) => String(c || '').trim().toUpperCase())
              .filter(Boolean);
            const availCodes =
              teamStage === 'training' ? trainAvail : teamStage === 'practice' ? pracAvail : qualAvail;
            const isUnavailable = Boolean(expCode && availCodes.length > 0 && !availCodes.includes(expCode));
            const isSplitFromPair = Boolean(
              partnerMemberIds && m.expedition_signup_id && !partnerMemberIds.has(Number(m.expedition_signup_id))
            );
            const availTooltip =
              teamStage === 'training'
                ? `Training avail: ${trainAvail.join(', ') || 'Any'}`
                : `Practice avail: ${pracAvail.join(', ') || 'None'} | Qualifier avail: ${qualAvail.join(', ') || 'None'}`;
            const unavailableLabel =
              teamStage === 'training'
                ? 'Unavailable: Training'
                : teamStage === 'practice'
                  ? 'Unavailable: Practice'
                  : 'Unavailable: Qualifier';

            return (
              <>
                {isFA && <span className="ems-matrix-tag ems-matrix-tag--fa">FA</span>}
                {availCodes.length > 0 && (
                  <span className="ems-member-avail-chips" title={availTooltip}>
                    {availCodes.map((code: string) => (
                      <span
                        key={code}
                        className={`ems-member-avail-chip ${code === expCode ? 'ems-member-avail-chip--current' : ''}`}
                      >
                        {code}
                      </span>
                    ))}
                  </span>
                )}
                {isUnavailable && (
                  <button
                    type="button"
                    onClick={
                      onOpenConflictResolver
                        ? () => onOpenConflictResolver(Number(m.expedition_signup_id || 0) || undefined)
                        : undefined
                    }
                    title={`This explorer did not list ${expCode} as available on their sign-up. ${availTooltip}${onOpenConflictResolver ? ' Click to view suggested moves/swaps.' : ''}`}
                    style={{
                      display: 'inline-block',
                      marginLeft: '4px',
                      padding: '0 6px',
                      borderRadius: '999px',
                      fontSize: '10px',
                      fontWeight: 600,
                      background: '#fef3c7',
                      color: '#92400e',
                      border: '1px solid #fcd34d',
                      cursor: onOpenConflictResolver ? 'pointer' : 'default',
                    }}
                  >
                    {unavailableLabel}
                  </button>
                )}
                {isSplitFromPair && (
                  <button
                    type="button"
                    onClick={
                      onOpenConflictResolver
                        ? () => onOpenConflictResolver(Number(m.expedition_signup_id || 0) || undefined)
                        : undefined
                    }
                    title={`This explorer is not in the paired partner stage team.${onOpenConflictResolver ? ' Click to view suggested moves/swaps.' : ''}`}
                    style={{
                      display: 'inline-block',
                      marginLeft: '4px',
                      padding: '0 6px',
                      borderRadius: '999px',
                      fontSize: '10px',
                      fontWeight: 600,
                      background: '#ffedd5',
                      color: '#9a3412',
                      border: '1px solid #fdba74',
                      cursor: onOpenConflictResolver ? 'pointer' : 'default',
                    }}
                  >
                    Split date
                  </button>
                )}
              </>
            );
          };

          const renderTeamCard = (team: any, partnerMemberIds?: Set<number>) => {
            const teamId = Number(team.team_post_id || team.id);
            const isSelected = selectedTeamIds.includes(teamId);
            const isTeamCollapsed = Boolean(collapsedTeamIds[teamId]);
            const members: any[] = [...(team.members || [])].sort((a, b) =>
              `${a.first_name || ''} ${a.last_name || ''}`.trim().localeCompare(
                `${b.first_name || ''} ${b.last_name || ''}`.trim()
              )
            );
            const sizeOk = members.length >= 4 && members.length <= 7;
            const faCount = members.filter((m) =>
              hasValidFirstAid(m.first_aid_level, m.first_aid_status, m.first_aid_expiry)
            ).length;
            const faOk = faCount >= 2;
            const teamLevel = resolveTeamLevel(team);
            const isTraining = team.stage === 'training';
            const isPractice = team.stage === 'practice';
            const teamStage: 'training' | 'practice' | 'qualifier' = isTraining ? 'training' : isPractice ? 'practice' : 'qualifier';
            const stageEventsPool = isTraining ? trainingEvents : isPractice ? practiceEvents : qualifierEvents;
            const moveTargetEvents = stageEventsPool.filter((ev) => {
              if (Number(ev.id) === Number(team.expedition_id)) return false;
              const evLevel = String(ev.level || '').toLowerCase();
              const tLevel = String(teamLevel || '').toLowerCase();
              if (tLevel && evLevel && evLevel !== 'multiple' && tLevel !== 'multiple' && evLevel !== tLevel) {
                return false;
              }
              return true;
            });
            const copyTargetEvents = [
              ...(isPractice ? qualifierEvents.map((ev) => ({ ...ev, stage: 'qualifier' as const })) : []),
              ...trainingEvents
                .filter((ev) => Number(ev.id) !== Number(team.expedition_id))
                .map((ev) => ({ ...ev, stage: 'training' as const })),
            ];
            const canAcceptDrop =
              draggedMember !== null &&
              draggedMember.fromTeamId !== teamId &&
              draggedMember.stage === teamStage;

            return (
              <div
                key={teamId}
                className={`ems-panel ${isSelected ? 'ems-team-card--selected' : ''} ${
                  canAcceptDrop && dropTargetTeamId === teamId ? 'ems-team-card--drop-target' : ''
                }`}
                style={{ padding: '12px' }}
                onDragOver={(e) => {
                  if (!canAcceptDrop) return;
                  e.preventDefault();
                  e.dataTransfer.dropEffect = 'move';
                  if (dropTargetTeamId !== teamId) setDropTargetTeamId(teamId);
                }}
                onDragLeave={(e) => {
                  if (dropTargetTeamId === teamId && !e.currentTarget.contains(e.relatedTarget as Node)) {
                    setDropTargetTeamId(null);
                  }
                }}
                onDrop={(e) => {
                  if (!canAcceptDrop || !draggedMember) return;
                  e.preventDefault();
                  void handleMoveMember(
                    draggedMember.fromTeamId,
                    teamId,
                    {
                      signupId: draggedMember.signupId,
                      scoutId: draggedMember.scoutId,
                      name: draggedMember.name,
                    },
                    team.name
                  );
                }}
              >
                <div style={{ display: 'flex', flexDirection: 'column', gap: '6px', marginBottom: isTeamCollapsed ? '0' : '8px' }}>
                  <div className="ems-flex-center ems-wrap ems-gap-6">
                    <input
                      type="checkbox"
                      checked={isSelected}
                      onChange={() => toggleTeamSelection(teamId)}
                      aria-label={`Select team ${team.name}`}
                      style={{ margin: 0 }}
                    />
                    <button
                      type="button"
                      className="button-link ems-team-collapse-btn"
                      aria-expanded={!isTeamCollapsed}
                      aria-label={`${isTeamCollapsed ? 'Expand' : 'Collapse'} ${team.name} roster`}
                      onClick={() => toggleTeamCollapsed(teamId)}
                      title={isTeamCollapsed ? 'Expand roster' : 'Collapse roster'}
                    >
                      <FontAwesomeIcon icon={isTeamCollapsed ? faChevronRight : faChevronDown} />
                    </button>
                    <h3 className="ems-m-0" style={{ fontSize: '14px' }}>
                      {team.name}
                    </h3>
                    <span
                      className="ems-badge"
                      style={{
                        background: isTraining ? '#dcfce7' : isPractice ? '#dbeafe' : '#ede9fe',
                        color: isTraining ? '#166534' : isPractice ? '#1e40af' : '#5b21b6',
                      }}
                    >
                      {isTraining ? 'Training' : isPractice ? 'Practice' : 'Qualifier'}
                    </span>
                    {teamLevel !== 'other' && (
                      <span className={`ems-pill ems-pill--${teamLevel}`}>
                        {AWARD_LEVEL_LABELS[teamLevel]}
                      </span>
                    )}
                    <span className="ems-meta-text" style={{ fontSize: '11.5px' }}>
                      {onOpenEvent && team.expedition_id ? (
                        <button
                          type="button"
                          className="button-link"
                          style={{ fontWeight: 600, padding: 0 }}
                          onClick={() => onOpenEvent(Number(team.expedition_id))}
                          title="Open event details"
                        >
                          {team.expedition_code}
                        </button>
                      ) : (
                        team.expedition_code
                      )}{' '}
                      ({formatDateShort(team.start_date)})
                    </span>
                    <span
                      className="ems-badge"
                      style={{
                        background: sizeOk ? '#ecfdf5' : '#fef3c7',
                        color: sizeOk ? '#065f46' : '#92400e',
                      }}
                    >
                      {members.length}/7
                    </span>
                    <span
                      className="ems-badge"
                      style={{
                        background: faOk ? '#ecfdf5' : '#fef3c7',
                        color: faOk ? '#065f46' : '#92400e',
                      }}
                    >
                      <FontAwesomeIcon icon={faOk ? faCheck : faTriangleExclamation} /> {faCount} FA
                    </span>
                  </div>

                  <div className="ems-flex-center ems-gap-6 ems-wrap">
                    {selectedExplorers.length > 0 && (() => {
                      const cardScore = scoreEventForExplorers(
                        team.expedition_code,
                        teamStage,
                        selectedExplorers
                      );
                      const allOk = cardScore.availableCount === cardScore.total;
                      return (
                        <span
                          className="ems-badge"
                          title={
                            cardScore.unavailableNames.length > 0
                              ? `Unavailable: ${cardScore.unavailableNames.join(', ')}`
                              : 'All selected explorers available'
                          }
                          style={{
                            background: allOk ? '#dcfce7' : '#fef3c7',
                            color: allOk ? '#166534' : '#92400e',
                            border: `1px solid ${allOk ? '#86efac' : '#f59e0b'}`,
                          }}
                        >
                          {cardScore.availableCount}/{cardScore.total} avail
                        </span>
                      );
                    })()}
                    {selectedSignupIds.length > 0 && (
                      <button
                        type="button"
                        className="button button-small button-primary"
                        disabled={busy}
                        onClick={() => handleAddSelected(team.team_post_id || team.id, team.name)}
                      >
                        <FontAwesomeIcon icon={faPlus} /> Add {selectedSignupIds.length} Selected
                      </button>
                    )}
                    {onOpenNotifyModal && (
                      <button
                        type="button"
                        className="button button-small"
                        disabled={busy}
                        onClick={() =>
                          onOpenNotifyModal({
                            scope: 'cohort',
                            cohortId: team.team_post_id || team.id,
                            cohortName: team.name,
                            level,
                            transport,
                          })
                        }
                      >
                        Send Offer Emails
                      </button>
                    )}
                    {moveTargetEvents.length > 0 && (
                      <button
                        type="button"
                        className="button button-small"
                        disabled={busy}
                        onClick={() => {
                          const nextOpen = movingTeamId === teamId ? null : teamId;
                          setMovingTeamId(nextOpen);
                          setMoveTeamTargetExpId(String(moveTargetEvents[0]?.id || ''));
                          if (nextOpen !== null) {
                            setCopyingTeamId(null);
                          }
                        }}
                      >
                        <FontAwesomeIcon icon={faRightLeft} /> Move to Event…
                      </button>
                    )}
                    {copyTargetEvents.length > 0 && (
                      <button
                        type="button"
                        className="button button-small"
                        disabled={busy}
                        onClick={() => {
                          const nextOpen = copyingTeamId === teamId ? null : teamId;
                          setCopyingTeamId(nextOpen);
                          setCopyTargetExpId(String(copyTargetEvents[0]?.id || ''));
                          if (nextOpen !== null) {
                            setMovingTeamId(null);
                          }
                        }}
                      >
                        <FontAwesomeIcon icon={faCopy} /> Copy to Event…
                      </button>
                    )}
                    <button
                      type="button"
                      className="button button-small button-link-delete"
                      disabled={busy}
                      onClick={() => handleDeleteTeam(team.team_post_id || team.id, team.name)}
                      title="Delete team"
                      aria-label={`Delete team ${team.name}`}
                    >
                      <FontAwesomeIcon icon={faTrash} />
                    </button>
                  </div>
                </div>

                {movingTeamId === teamId && (() => {
                  const teamPoolMembers = members
                    .map((m) => mergedExplorers.find((ex) => ex.expedition_signup_id === m.expedition_signup_id))
                    .filter((x): x is NonNullable<typeof x> => Boolean(x));
                  const selectedTarget = moveTargetEvents.find((ev) => String(ev.id) === moveTeamTargetExpId);
                  const selectedScore =
                    selectedTarget && teamPoolMembers.length > 0
                      ? scoreEventForExplorers(selectedTarget.event_code, teamStage, teamPoolMembers)
                      : null;
                  const hasNotifiedMembers = members.some((m) => m.notification_status === 'notified');

                  return (
                    <div className="ems-mb-12" style={{ padding: '8px', background: '#f8fafc', borderRadius: '6px' }}>
                      <div className="ems-flex-center ems-gap-8 ems-wrap">
                        <span style={{ fontSize: '12px', fontWeight: 600 }}>Move team to event:</span>
                        <select
                          className="ems-select ems-select-sm"
                          aria-label={`Target event for moving ${team.name}`}
                          value={moveTeamTargetExpId}
                          onChange={(e) => setMoveTeamTargetExpId(e.target.value)}
                        >
                          {moveTargetEvents.map((ev) => {
                            const score =
                              teamPoolMembers.length > 0
                                ? scoreEventForExplorers(ev.event_code, teamStage, teamPoolMembers)
                                : null;
                            return (
                              <option key={ev.id} value={String(ev.id)}>
                                {ev.event_code} — {ev.title} ({formatDateShort(ev.start_date)})
                                {score ? ` · ${score.availableCount}/${score.total} avail` : ''}
                              </option>
                            );
                          })}
                        </select>
                        <button
                          type="button"
                          className="button button-small button-primary"
                          disabled={busy || !moveTeamTargetExpId}
                          onClick={() => handleMoveTeamToEvent(teamId, team.name)}
                        >
                          Move Team
                        </button>
                        <button type="button" className="button button-small" onClick={() => setMovingTeamId(null)}>
                          Cancel
                        </button>
                      </div>
                      {selectedScore && selectedScore.unavailableNames.length > 0 && (
                        <div style={{ fontSize: '11.5px', color: '#92400e', marginTop: '6px' }}>
                          Unavailable for {selectedTarget?.event_code}: {selectedScore.unavailableNames.join(', ')}
                        </div>
                      )}
                      {hasNotifiedMembers && (
                        <div style={{ fontSize: '11.5px', color: '#475569', marginTop: '4px' }}>
                          Notified members will be marked for re-notification.
                        </div>
                      )}
                    </div>
                  );
                })()}

                {copyingTeamId === teamId && (() => {
                  const teamPoolMembers = members
                    .map((m) => mergedExplorers.find((ex) => ex.expedition_signup_id === m.expedition_signup_id))
                    .filter((x): x is NonNullable<typeof x> => Boolean(x));
                  const selectedTarget = copyTargetEvents.find((ev) => String(ev.id) === copyTargetExpId);
                  const selectedScore =
                    selectedTarget && selectedTarget.stage !== 'training' && teamPoolMembers.length > 0
                      ? scoreEventForExplorers(selectedTarget.event_code, selectedTarget.stage, teamPoolMembers)
                      : null;

                  return (
                    <div className="ems-mb-12" style={{ padding: '8px', background: '#f8fafc', borderRadius: '6px' }}>
                      <div className="ems-flex-center ems-gap-8 ems-wrap">
                        <span style={{ fontSize: '12px', fontWeight: 600 }}>Copy members to event:</span>
                        <select
                          aria-label={`Target event for copying ${team.name}`}
                          className="ems-select ems-select-sm"
                          value={copyTargetExpId}
                          onChange={(e) => setCopyTargetExpId(e.target.value)}
                        >
                          {copyTargetEvents.map((ev) => {
                            const score =
                              ev.stage !== 'training' && teamPoolMembers.length > 0
                                ? scoreEventForExplorers(ev.event_code, ev.stage, teamPoolMembers)
                                : null;
                            const stageTag = ev.stage === 'training' ? 'Training' : 'Qualifier';
                            return (
                              <option key={`${ev.stage}_${ev.id}`} value={String(ev.id)}>
                                [{stageTag}] {ev.event_code} — {ev.title} ({formatDateShort(ev.start_date)})
                                {score ? ` · ${score.availableCount}/${score.total} avail` : ''}
                              </option>
                            );
                          })}
                        </select>
                        <button
                          type="button"
                          className="button button-small button-primary"
                          disabled={busy || !copyTargetExpId}
                          onClick={() => handleCopyToEvent(teamId)}
                        >
                          Copy Team
                        </button>
                        <button type="button" className="button button-small" onClick={() => setCopyingTeamId(null)}>
                          Cancel
                        </button>
                      </div>
                      {selectedScore && selectedScore.unavailableNames.length > 0 && (
                        <div style={{ fontSize: '11.5px', color: '#92400e', marginTop: '6px' }}>
                          Unavailable for {selectedTarget?.event_code}: {selectedScore.unavailableNames.join(', ')}
                        </div>
                      )}
                    </div>
                  );
                })()}

                {!isTeamCollapsed && (members.length === 0 ? (
                  <p className="ems-meta-text ems-m-0">No members in this team yet.</p>
                ) : (
                  <div className="ems-compact-member-list">
                    {members.map((m) => {
                      const badge = getOfferStatusBadge(m);
                      const wishlist = extractWishlistFromPrefs(m.expedition_preferences);
                      const poolMatch = mergedExplorers.find((ex) => ex.expedition_signup_id === m.expedition_signup_id);
                      const { pracAvail, qualAvail } = getMemberAvailability(m, poolMatch);
                      const stageAvail = isPractice ? pracAvail : qualAvail;
                      const compat = checkCompatibility(
                        m.first_name,
                        m.last_name,
                        wishlist,
                        pracAvail,
                        qualAvail,
                        m.expedition_signup_id
                      );
                      const memberSignupId = Number(m.expedition_signup_id || 0);
                      const memberScoutId = Number(m.scout_id || 0);
                      const fullName = `${m.first_name} ${m.last_name}`.trim();
                      const isMovingThis =
                        movingMember !== null &&
                        movingMember.teamId === teamId &&
                        ((memberSignupId > 0 && movingMember.signupId === memberSignupId) ||
                          (memberSignupId === 0 && movingMember.scoutId === memberScoutId));
                      const sameStageTargetTeams = teams
                        .filter((t) => Number(t.team_post_id || t.id) !== teamId && t.stage === teamStage)
                        .map((t) => {
                          const tCode = String(t.expedition_code || '').trim().toUpperCase();
                          const isAvail = stageAvail.length === 0 || (tCode !== '' && stageAvail.includes(tCode));
                          return { team: t, isAvail };
                        })
                        .sort((a, b) => {
                          if (a.isAvail !== b.isAvail) return a.isAvail ? -1 : 1;
                          return String(a.team.name || '').localeCompare(String(b.team.name || ''));
                        });

                      return (
                        <React.Fragment key={`${teamId}_${memberSignupId || memberScoutId}`}>
                          <div
                            className="ems-compact-member-row"
                            draggable={!busy}
                            onDragStart={(e) => {
                              e.dataTransfer.effectAllowed = 'move';
                              e.dataTransfer.setData('text/plain', String(memberSignupId || memberScoutId));
                              setDraggedMember({
                                fromTeamId: teamId,
                                signupId: memberSignupId,
                                scoutId: memberScoutId,
                                name: fullName,
                                stage: teamStage,
                              });
                            }}
                            onDragEnd={() => {
                              setDraggedMember(null);
                              setDropTargetTeamId(null);
                            }}
                            onMouseEnter={() =>
                              setHoveredExplorer({
                                expedition_signup_id: m.expedition_signup_id,
                                first_name: m.first_name,
                                last_name: m.last_name,
                                wishlist,
                                practiceAvail: pracAvail,
                                qualifierAvail: qualAvail,
                              })
                            }
                            onMouseLeave={() => setHoveredExplorer(null)}
                            style={
                              compat.isMatch
                                ? {
                                    background: '#eff6ff',
                                    boxShadow: `inset 3px 0 0 ${compat.compatibleDates ? '#2563eb' : '#f59e0b'}`,
                                  }
                                : undefined
                            }
                          >
                            <div className="ems-compact-member-row__left">
                              {onInspectExplorer ? (
                                <button
                                  type="button"
                                  className="button-link"
                                  style={{ fontWeight: 600, padding: 0, textAlign: 'left', fontSize: '12px' }}
                                  title="Open Explorer 360° drawer"
                                  onClick={() =>
                                    onInspectExplorer({
                                      scoutId: memberScoutId > 0 ? memberScoutId : undefined,
                                      signupId: memberSignupId > 0 ? memberSignupId : undefined,
                                    })
                                  }
                                >
                                  {m.first_name} {m.last_name}
                                </button>
                              ) : (
                                <strong>{m.first_name} {m.last_name}</strong>
                              )}
                              <span style={{ color: '#64748b', fontSize: '11px' }}>
                                ({m.unit_name || 'Unassigned'})
                              </span>
                              {renderMemberMetaBadges(team, m, teamStage, poolMatch, partnerMemberIds)}
                            </div>
                            <div className="ems-compact-member-row__right">
                              <span
                                className="ems-matrix-tag"
                                style={{
                                  background: badge.bg,
                                  color: badge.color,
                                  border: `1px solid ${badge.border}`,
                                  fontSize: '10px',
                                  textTransform: 'uppercase',
                                }}
                              >
                                {badge.label}
                              </span>
                              {sameStageTargetTeams.length > 0 && (
                                <button
                                  type="button"
                                  className="button button-link"
                                  disabled={busy}
                                  onClick={() => {
                                    if (isMovingThis) {
                                      setMovingMember(null);
                                      setMoveTargetTeamId('');
                                    } else {
                                      setMovingMember({
                                        teamId,
                                        signupId: memberSignupId,
                                        scoutId: memberScoutId,
                                        name: fullName,
                                        stage: teamStage,
                                      });
                                      const defaultTarget = sameStageTargetTeams[0]?.team;
                                      setMoveTargetTeamId(defaultTarget ? String(defaultTarget.team_post_id || defaultTarget.id) : '');
                                    }
                                  }}
                                  aria-label={`Move ${fullName}`}
                                  title={`Move ${fullName} to another ${isTraining ? 'Training' : isPractice ? 'Practice' : 'Qualifier'} team`}
                                  style={{
                                    color: isMovingThis ? '#2563eb' : '#64748b',
                                    padding: '0 4px',
                                    minHeight: 'auto',
                                    textDecoration: 'none',
                                  }}
                                >
                                  <FontAwesomeIcon icon={faRightLeft} />
                                </button>
                              )}
                              <button
                                type="button"
                                className="button button-link"
                                disabled={busy}
                                onClick={() =>
                                  handleRemoveMember(
                                    teamId,
                                    memberSignupId || memberScoutId,
                                    fullName
                                  )
                                }
                                aria-label={`Remove ${m.first_name} ${m.last_name}`}
                                title={`Remove ${m.first_name} ${m.last_name}`}
                                style={{ color: '#64748b', padding: '0 4px', minHeight: 'auto', textDecoration: 'none' }}
                              >
                                <FontAwesomeIcon icon={faXmark} />
                              </button>
                            </div>
                          </div>
                          {isMovingThis && (
                            <div className="ems-inline-move-bar">
                              <div className="ems-meta-text" style={{ fontSize: '11px', marginBottom: '6px' }}>
                                <strong>{fullName}</strong> &middot; Practice avail:{' '}
                                <strong>{pracAvail.join(', ') || 'None'}</strong> &middot; Qualifier avail:{' '}
                                <strong>{qualAvail.join(', ') || 'None'}</strong>
                              </div>
                              <div className="ems-flex-center ems-gap-6 ems-wrap">
                                <select
                                  aria-label={`Target team for ${fullName}`}
                                  className="ems-select ems-select-sm"
                                  value={moveTargetTeamId}
                                  onChange={(e) => setMoveTargetTeamId(e.target.value)}
                                >
                                  {sameStageTargetTeams.map(({ team: targetT, isAvail }) => {
                                    const tid = Number(targetT.team_post_id || targetT.id);
                                    const memberLen = (targetT.members || []).length;
                                    return (
                                      <option key={tid} value={String(tid)}>
                                        {targetT.name} ({targetT.expedition_code} · {formatDateShort(targetT.start_date)} · {memberLen}/7) — {isAvail ? '✓ Available' : '⚠ Unavailable'}
                                      </option>
                                    );
                                  })}
                                </select>
                                <button
                                  type="button"
                                  className="button button-small button-primary"
                                  disabled={busy || !moveTargetTeamId}
                                  onClick={() =>
                                    handleMoveMember(teamId, Number(moveTargetTeamId), {
                                      signupId: memberSignupId,
                                      scoutId: memberScoutId,
                                      name: fullName,
                                    })
                                  }
                                >
                                  Move
                                </button>
                                <button
                                  type="button"
                                  className="button button-small"
                                  onClick={() => {
                                    setMovingMember(null);
                                    setMoveTargetTeamId('');
                                  }}
                                >
                                  Cancel
                                </button>
                              </div>
                            </div>
                          )}
                        </React.Fragment>
                      );
                    })}
                  </div>
                ))}
              </div>
            );
          };

          if (activeLevelEntries.length === 0) {
            return (
              <div className="ems-panel ems-p-16">
                <p className="ems-meta-text ems-m-0">No event teams found for this level/transport yet. Create one above or in Date Grid.</p>
              </div>
            );
          }

          const renderAwardLevelContainer = (
            lvl: AwardLevel,
            teamsInLevel: any[],
            children: React.ReactNode
          ) => {
            const totalLevelExplorers = teamsInLevel.reduce((sum, t) => sum + (t.members?.length || 0), 0);
            const cardBorderClass = lvl !== 'other' ? `ems-dashboard-level-card--${lvl}` : '';
            const titleColorClass = lvl !== 'other' ? `ems-dashboard-level-title--${lvl}` : '';
            const pillClass = lvl !== 'other' ? `ems-pill ems-pill--${lvl}` : 'ems-pill';

            return (
              <section
                key={lvl}
                className={`ems-panel ems-award-level-group ${cardBorderClass}`}
                data-testid={`award-level-group-${lvl}`}
                style={{ padding: '14px 16px', display: 'flex', flexDirection: 'column', gap: '14px' }}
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
                    <h2
                      className={`ems-m-0 ${titleColorClass}`}
                      style={{ fontSize: '15px', fontWeight: 700 }}
                    >
                      {AWARD_LEVEL_LABELS[lvl]} Award
                    </h2>
                  </span>
                  <span style={{ fontSize: '12px', fontWeight: 500, color: '#64748b' }}>
                    {teamsInLevel.length} team{teamsInLevel.length === 1 ? '' : 's'} · {totalLevelExplorers} explorer{totalLevelExplorers === 1 ? '' : 's'}
                  </span>
                </div>
                {children}
              </section>
            );
          };

          if (stageFilter === 'all' && viewMode === 'matched') {
            return (
              <div className="ems-teams-paired-list" style={{ display: 'flex', flexDirection: 'column', gap: '20px' }}>
                {activeLevelEntries.map(({ lvl, teamsInLevel }) => {
                  const trainingList = teamsInLevel.filter((t) => t.stage === 'training');
                  const practiceList = teamsInLevel.filter((t) => t.stage === 'practice');
                  const qualifierList = teamsInLevel.filter((t) => t.stage === 'qualifier');
                  const usedQualIds = new Set<number>();
                  const pairedRows: Array<{ practice: any; qualifier: any | null }> = [];

                  for (const pTeam of practiceList) {
                    const pIds = new Set<number>(
                      (pTeam.members || []).map((m: any) => Number(m.expedition_signup_id || 0)).filter(Boolean)
                    );
                    let bestQ: any | null = null;
                    let bestOverlap = 0;

                    for (const qTeam of qualifierList) {
                      const qKey = Number(qTeam.team_post_id || qTeam.id);
                      if (usedQualIds.has(qKey)) continue;
                      const overlap = (qTeam.members || []).filter((m: any) =>
                        pIds.has(Number(m.expedition_signup_id || 0))
                      ).length;
                      if (overlap > bestOverlap) {
                        bestOverlap = overlap;
                        bestQ = qTeam;
                      }
                    }

                    if (bestQ && bestOverlap > 0) {
                      usedQualIds.add(Number(bestQ.team_post_id || bestQ.id));
                      pairedRows.push({ practice: pTeam, qualifier: bestQ });
                    } else {
                      pairedRows.push({ practice: pTeam, qualifier: null });
                    }
                  }

                  const unpairedQuals = qualifierList.filter(
                    (q) => !usedQualIds.has(Number(q.team_post_id || q.id))
                  );

                  return renderAwardLevelContainer(
                    lvl,
                    teamsInLevel,
                    <div style={{ display: 'flex', flexDirection: 'column', gap: '12px' }}>
                      {pairedRows.map(({ practice, qualifier }) => {
                        const pIds = new Set<number>(
                          (practice.members || []).map((m: any) => Number(m.expedition_signup_id || 0)).filter(Boolean)
                        );
                        const qIds = qualifier
                          ? new Set<number>(
                              (qualifier.members || []).map((m: any) => Number(m.expedition_signup_id || 0)).filter(Boolean)
                            )
                          : undefined;
                        const splitCount = qualifier
                          ? Array.from(pIds).filter((id) => !qIds!.has(id)).length +
                            Array.from(qIds!).filter((id) => !pIds.has(id)).length
                          : 0;

                        return (
                          <div key={`pair_${practice.team_post_id || practice.id}`} className="ems-paired-card">
                            <div className="ems-paired-card__header">
                              <span>
                                Paired Stage Teams: <strong>{practice.name}</strong> ↔{' '}
                                <strong>{qualifier ? qualifier.name : 'No linked Qualifier'}</strong>
                              </span>
                              {splitCount > 0 && (
                                <span style={{ color: '#9a3412', fontSize: '11px' }}>
                                  {splitCount} split-date member{splitCount === 1 ? '' : 's'}
                                </span>
                              )}
                            </div>
                            <div className="ems-paired-card__grid">
                              {renderTeamCard(practice, qIds)}
                              {qualifier ? (
                                renderTeamCard(qualifier, pIds)
                              ) : (
                                <div className="ems-panel ems-p-16" style={{ color: '#64748b', fontSize: '12px' }}>
                                  No matching Qualifier team linked yet. Use <strong>Copy to Qualifier…</strong> to create one.
                                </div>
                              )}
                            </div>
                          </div>
                        );
                      })}
                      {unpairedQuals.length > 0 && (
                        <div className="ems-teams-compact-grid">
                          {unpairedQuals.map((q) => renderTeamCard(q))}
                        </div>
                      )}
                      {trainingList.length > 0 && (
                        <div className="ems-paired-card">
                          <div className="ems-paired-card__header">
                            <span>
                              <strong>Training Events</strong> (no paired qualifier required)
                            </span>
                          </div>
                          <div className="ems-teams-compact-grid">
                            {trainingList.map((t) => renderTeamCard(t))}
                          </div>
                        </div>
                      )}
                    </div>
                  );
                })}
              </div>
            );
          }

          return (
            <div className="ems-teams-by-event-list" style={{ display: 'flex', flexDirection: 'column', gap: '20px' }}>
              {levelEventGroups.map(({ lvl, teamsInLevel, eventGroups }) => {
                return renderAwardLevelContainer(
                  lvl,
                  teamsInLevel,
                  <div style={{ display: 'flex', flexDirection: 'column', gap: '16px' }}>
                    {eventGroups.map((group) => {
                      const isTraining = group.stage === 'training';
                      const isPractice = group.stage === 'practice';
                      const expanded = isGroupExpanded(group.key);
                      const totalExplorers = group.teams.reduce((sum, t) => sum + (t.members?.length || 0), 0);
                      const draftMemberCount = group.teams.reduce(
                        (sum, t) =>
                          sum +
                          (t.members || []).filter(
                            (m: any) => String(m.notification_status || 'draft').toLowerCase() === 'draft'
                          ).length,
                        0
                      );
                      const teamsMissingFaCount = group.teams.filter((t) => {
                        const ms = t.members || [];
                        return (
                          ms.length > 0 &&
                          ms.filter((m: any) =>
                            hasValidFirstAid(m.first_aid_level, m.first_aid_status, m.first_aid_expiry)
                          ).length === 0
                        );
                      }).length;
                      const groupTeamIds = group.teams.map((t) => Number(t.team_post_id || t.id));
                      const allGroupSelected =
                        groupTeamIds.length > 0 && groupTeamIds.every((id) => selectedTeamIds.includes(id));

                      const dateLabel = group.start_date
                        ? group.end_date && group.end_date !== group.start_date
                          ? `${formatDateShort(group.start_date)} – ${formatDateShort(group.end_date)}`
                          : formatDateShort(group.start_date)
                        : '';
                      const eventLevelPillClass =
                        group.level !== 'other' ? `ems-pill ems-pill--${group.level}` : 'ems-pill';

                      return (
                        <section
                          key={group.key}
                          className={`ems-event-team-group ${expanded ? '' : 'ems-event-team-group--collapsed'}`}
                          data-testid={`event-group-${group.event_code}`}
                        >
                          <div className="ems-event-group-header">
                            <div className="ems-event-group-header__left">
                              <button
                                type="button"
                                className="button-link ems-event-group-toggle"
                                aria-expanded={expanded}
                                aria-label={`${expanded ? 'Collapse' : 'Expand'} ${group.event_code}`}
                                onClick={() =>
                                  setEventSectionOverrides((prev) => ({
                                    ...prev,
                                    [group.key]: !expanded,
                                  }))
                                }
                              >
                                <FontAwesomeIcon icon={expanded ? faChevronDown : faChevronRight} />
                              </button>
                              {group.teams.length > 0 && (
                                <input
                                  type="checkbox"
                                  checked={allGroupSelected}
                                  aria-label={`Select all teams in ${group.event_code}`}
                                  onChange={() => {
                                    if (allGroupSelected) {
                                      const gSet = new Set(groupTeamIds);
                                      setSelectedTeamIds((prev) => prev.filter((id) => !gSet.has(id)));
                                    } else {
                                      setSelectedTeamIds((prev) =>
                                        Array.from(new Set([...prev, ...groupTeamIds]))
                                      );
                                    }
                                  }}
                                  style={{ margin: 0 }}
                                />
                              )}
                              <span
                                className={eventLevelPillClass}
                                data-testid={`event-level-badge-${group.event_code}`}
                              >
                                {AWARD_LEVEL_LABELS[group.level]}
                              </span>
                              <span className="ems-badge" style={{ background: '#f1f5f9', color: '#334155' }}>
                                {transportLabel}
                              </span>
                              <span
                                style={{
                                  background: isTraining ? '#dcfce7' : isPractice ? '#dbeafe' : '#ede9fe',
                                  color: isTraining ? '#166534' : isPractice ? '#1e40af' : '#5b21b6',
                                  padding: '2px 8px',
                                  borderRadius: '4px',
                                  fontSize: '11px',
                                  fontWeight: 700,
                                  textTransform: 'uppercase',
                                }}
                              >
                                {isTraining ? 'Training' : isPractice ? 'Practice' : 'Qualifier'}
                              </span>
                              {onOpenEvent && group.expedition_id > 0 ? (
                                <button
                                  type="button"
                                  className="button-link"
                                  style={{ fontWeight: 700, fontSize: '14.5px', padding: 0, textDecoration: 'none' }}
                                  onClick={() => onOpenEvent(group.expedition_id)}
                                >
                                  {group.event_code}
                                </button>
                              ) : (
                                <span style={{ fontWeight: 700 }}>{group.event_code}</span>
                              )}
                              {group.event_title && group.event_title !== group.event_code && (
                                <span style={{ fontWeight: 400, color: '#475569' }}>— {group.event_title}</span>
                              )}
                              {dateLabel && (
                                <span style={{ fontWeight: 500, color: '#64748b', fontSize: '12.5px' }}>
                                  ({dateLabel})
                                </span>
                              )}
                            </div>

                            <div className="ems-event-group-header__right">
                              <span style={{ fontSize: '12px', fontWeight: 500, color: '#64748b' }}>
                                {group.teams.length} team{group.teams.length === 1 ? '' : 's'} · {totalExplorers}{' '}
                                explorer{totalExplorers === 1 ? '' : 's'}
                              </span>
                              {draftMemberCount > 0 && (
                                <span
                                  className="ems-badge"
                                  style={{ background: '#f1f5f9', color: '#475569', border: '1px solid #cbd5e1' }}
                                >
                                  {draftMemberCount} draft
                                </span>
                              )}
                              {teamsMissingFaCount > 0 && (
                                <span
                                  className="ems-badge"
                                  style={{ background: '#fef3c7', color: '#92400e', border: '1px solid #f59e0b' }}
                                >
                                  <FontAwesomeIcon icon={faTriangleExclamation} /> {teamsMissingFaCount} no FA
                                </span>
                              )}
                              {isTraining && group.expedition_id > 0 && (
                                <button
                                  type="button"
                                  className="button button-small button-primary"
                                  aria-label={`Create team for ${group.event_code}`}
                                  disabled={busy}
                                  onClick={() => void createTeamForExpedition(group.expedition_id, '')}
                                >
                                  <FontAwesomeIcon icon={faPlus} /> Create Team
                                </button>
                              )}
                            </div>
                          </div>

                          {expanded && (
                            group.teams.length === 0 ? (
                              <p className="ems-meta-text ems-m-0" style={{ fontSize: '12.5px' }}>
                                No teams created for this training event yet.
                              </p>
                            ) : (
                              <div className="ems-teams-compact-grid">
                                {group.teams.map((team) => renderTeamCard(team))}
                              </div>
                            )
                          )}
                        </section>
                      );
                    })}
                  </div>
                );
              })}
            </div>
          );
        })()}
      </div>

      {bulkMoveModalOpen && selectedTeams.length > 0 && (
        <BulkMoveTeamsModal
          isOpen={true}
          onClose={() => setBulkMoveModalOpen(false)}
          selectedTeams={selectedTeams}
          allEvents={allEvents}
          allTeams={teams}
          mergedExplorers={mergedExplorers}
          scoreEventForExplorers={scoreEventForExplorers}
          rootUrl={rootUrl}
          nonce={nonce}
          onSuccess={async (msg) => {
            setSelectedTeamIds([]);
            onFeedback({ ok: true, msg });
            await onRefreshAll();
          }}
        />
      )}

      {bulkCopyModalOpen && selectedTeams.length > 0 && (
        <BulkCopyTeamsModal
          isOpen={true}
          onClose={() => setBulkCopyModalOpen(false)}
          selectedTeams={selectedTeams}
          allEvents={allEvents}
          mergedExplorers={mergedExplorers}
          scoreEventForExplorers={scoreEventForExplorers}
          rootUrl={rootUrl}
          nonce={nonce}
          onSuccess={async (msg) => {
            setSelectedTeamIds([]);
            onFeedback({ ok: true, msg });
            await onRefreshAll();
          }}
        />
      )}
    </div>
  );
}
