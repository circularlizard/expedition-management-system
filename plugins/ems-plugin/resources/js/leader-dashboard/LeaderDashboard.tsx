import React, { useState, useEffect, useMemo } from 'react';
import { ModuleErrorBoundary } from '../shared/ModuleErrorBoundary';
import { LeaderTeamsTab } from './LeaderTeamsTab';
import {
    groupSignupsByExplorerIdentity,
    computeExpeditionDistrictUnitMatrix,
    normalizeExpeditionType,
} from '../admin/signups-board/dashboardMetrics';
import {
    normalize,
    getUnitDistrictMap,
    getUniqueUnits,
    getUniqueDistricts,
    getSignupsSortValue,
    partitionGroupedRows,
    paginateGroupedRows
} from '../admin/signups-board/tableUtils';

declare const __EMS_BUILD_ID__: string | undefined;

declare global {
    interface Window {
        emsLeaderDashboard?: {
            root_url: string;
            nonce: string;
            plugin_url?: string;
            login_url: string;
            logout_url: string;
            user_data: {
                logged_in: boolean;
                display_name: string;
                can_access: boolean;
                is_admin?: boolean;
                is_all_units?: boolean;
                scope_labels?: string[];
                teams_visibility?: 'hidden' | 'review' | 'confirmed' | string;
            };
            units?: any[];
            build_info?: {
                plugin_version?: string;
                server_build?: string;
                manifest_url?: string;
                bundle_build?: string;
            };
        };
    }
}

const formatBuildTimestamp = (iso?: string): string => {
    if (!iso) return '';
    const d = new Date(iso);
    if (Number.isNaN(d.getTime())) return iso;
    const months = ['Jan', 'Feb', 'Mar', 'Apr', 'May', 'Jun', 'Jul', 'Aug', 'Sep', 'Oct', 'Nov', 'Dec'];
    const day = d.getUTCDate();
    const month = months[d.getUTCMonth()];
    const year = d.getUTCFullYear();
    const hh = String(d.getUTCHours()).padStart(2, '0');
    const mm = String(d.getUTCMinutes()).padStart(2, '0');
    return `${day} ${month} ${year} ${hh}:${mm} UTC`;
};

export const LeaderDashboard: React.FC = () => {
    const config = window.emsLeaderDashboard || {
        root_url: '',
        nonce: '',
        plugin_url: '/wp-content/plugins/ems-plugin/',
        login_url: '/wp-login.php',
        logout_url: '/wp-login.php?action=logout',
        user_data: {
            logged_in: false,
            display_name: '',
            can_access: false,
        },
    };

    const [signups, setSignups] = useState<any[]>([]);
    const [loading, setLoading] = useState<boolean>(true);
    const [error, setError] = useState<string>('');
    const [liveBuildId, setLiveBuildId] = useState<string | null>(null);

    const buildInfo = config.build_info;
    const bundleBuildId =
        buildInfo?.bundle_build !== undefined
            ? buildInfo.bundle_build
            : typeof __EMS_BUILD_ID__ !== 'undefined'
            ? __EMS_BUILD_ID__
            : '';

    useEffect(() => {
        const manifestUrl = buildInfo?.manifest_url;
        if (!manifestUrl) return;

        let cancelled = false;
        const checkLatestBuild = async () => {
            try {
                const separator = manifestUrl.includes('?') ? '&' : '?';
                const res = await fetch(`${manifestUrl}${separator}_=${Date.now()}`, {
                    cache: 'no-store',
                });
                if (!res.ok) return;
                const data = await res.json();
                if (!cancelled && data && typeof data.built_at === 'string' && data.built_at) {
                    setLiveBuildId(data.built_at);
                }
            } catch {
                // Non-critical diagnostic check; ignore network errors
            }
        };

        checkLatestBuild();
        return () => {
            cancelled = true;
        };
    }, [buildInfo?.manifest_url]);

    const [activeTab, setActiveTab] = useState<'explorers' | 'summary' | 'teams'>('explorers');
    const showTeamsTab =
        Boolean(config.user_data.is_admin) ||
        (config.user_data.teams_visibility !== undefined && config.user_data.teams_visibility !== 'hidden');
    const [summaryDistrictFilter, setSummaryDistrictFilter] = useState<string>('all');
    const [summarySearchQuery, setSummarySearchQuery] = useState<string>('');
    const [summaryTypeFilter, setSummaryTypeFilter] = useState<'all' | 'expedition' | 'participant'>('all');
    const [collapsedDistricts, setCollapsedDistricts] = useState<Set<string>>(() => new Set());
    const [drilldownBanner, setDrilldownBanner] = useState<{
        unit?: string;
        district?: string;
        level?: string;
        expedType?: string;
        formLabel?: string;
        count?: number;
    } | null>(null);

    const [grouping, setGrouping] = useState<'none' | 'level' | 'expedition' | 'esu'>('esu');
    const [levelFilter, setLevelFilter] = useState<string>('all');
    const [expeditionTypeFilter, setExpeditionTypeFilter] = useState<string>('all');
    const [unitFilter, setUnitFilter] = useState<string>('all');
    const [districtFilter, setDistrictFilter] = useState<string>('all');
    const [searchQuery, setSearchQuery] = useState<string>('');
    const [sortKey, setSortKey] = useState<string>('explorer_first_name');
    const [sortOrder, setSortOrder] = useState<'asc' | 'desc'>('asc');
    const [currentPage, setCurrentPage] = useState<number>(1);
    const [itemsPerPage, setItemsPerPage] = useState<number>(25);

    useEffect(() => {
        setCurrentPage(1);
    }, [grouping, levelFilter, expeditionTypeFilter, unitFilter, districtFilter, searchQuery, sortKey, sortOrder]);

    const availableUnits: any[] = (window.emsLeaderDashboard?.units || (config as any).units || []);

    const unitDistrictMap = useMemo(() => {
        return getUnitDistrictMap(availableUnits);
    }, [availableUnits]);

    const uniqueDistricts = useMemo(() => {
        return getUniqueDistricts(availableUnits, signups, unitDistrictMap);
    }, [availableUnits, signups, unitDistrictMap]);

    const matrixData = useMemo(() => {
        return computeExpeditionDistrictUnitMatrix(signups, unitDistrictMap);
    }, [signups, unitDistrictMap]);

    const filteredMatrixGroups = useMemo(() => {
        let groups = matrixData.groups;
        if (summaryDistrictFilter !== 'all') {
            groups = groups.filter((g) => g.district.toLowerCase() === summaryDistrictFilter.toLowerCase());
        }
        if (summarySearchQuery.trim()) {
            const q = summarySearchQuery.trim().toLowerCase();
            groups = groups
                .map((g) => ({
                    ...g,
                    units: g.units.filter((u) => u.unit.toLowerCase().includes(q) || g.district.toLowerCase().includes(q)),
                }))
                .filter((g) => g.units.length > 0);
        }
        return groups;
    }, [matrixData.groups, summaryDistrictFilter, summarySearchQuery]);

    const availableSummaryDistricts = useMemo(() => {
        return matrixData.groups.map((g) => g.district);
    }, [matrixData.groups]);

    const handleDrilldown = (options: {
        level?: string;
        expedType?: string;
        unit?: string;
        district?: string;
        formLabel?: string;
        count?: number;
    }) => {
        const nextLevel = options.level !== undefined ? options.level : 'all';
        const nextExpedType = options.expedType !== undefined ? options.expedType : 'all';
        const nextUnit = options.unit !== undefined ? options.unit : 'all';
        const nextDistrict = options.district !== undefined ? options.district : 'all';

        setLevelFilter(nextLevel);
        setExpeditionTypeFilter(nextExpedType);
        setUnitFilter(nextUnit);
        setDistrictFilter(nextDistrict);
        setSearchQuery('');
        setCurrentPage(1);
        setDrilldownBanner({
            unit: nextUnit !== 'all' ? nextUnit : undefined,
            district: nextDistrict !== 'all' ? nextDistrict : undefined,
            level: nextLevel !== 'all' ? nextLevel : undefined,
            expedType: nextExpedType !== 'all' ? nextExpedType : undefined,
            formLabel: options.formLabel,
            count: options.count,
        });
        setActiveTab('explorers');
    };

    const handleClearFilters = () => {
        setLevelFilter('all');
        setExpeditionTypeFilter('all');
        setUnitFilter('all');
        setDistrictFilter('all');
        setSearchQuery('');
        setDrilldownBanner(null);
        setCurrentPage(1);
    };

    const toggleDistrictCollapsed = (district: string) => {
        setCollapsedDistricts((prev) => {
            const next = new Set(prev);
            if (next.has(district)) {
                next.delete(district);
            } else {
                next.add(district);
            }
            return next;
        });
    };

    const allDistrictsCollapsed =
        filteredMatrixGroups.length > 0 &&
        filteredMatrixGroups.every((g) => collapsedDistricts.has(g.district));

    const handleToggleAllDistricts = () => {
        if (allDistrictsCollapsed) {
            setCollapsedDistricts(new Set());
        } else {
            setCollapsedDistricts(new Set(filteredMatrixGroups.map((g) => g.district)));
        }
    };

    useEffect(() => {
        if (!config.user_data.logged_in || !config.user_data.can_access) {
            setLoading(false);
            return;
        }

        const fetchSignups = async () => {
            setLoading(true);
            try {
                const res = await fetch(`${config.root_url}/leader-dashboard/signups`, {
                    headers: { 'X-WP-Nonce': config.nonce },
                });
                const data = await res.json();
                if (!res.ok || (data && data.code && data.message)) {
                    throw new Error(data.message || 'Failed to load explorer signups.');
                }
                setSignups(Array.isArray(data) ? data : []);
            } catch (err: any) {
                setError(err.message || 'Failed to load explorer signups.');
            } finally {
                setLoading(false);
            }
        };

        fetchSignups();
    }, []);

    const filteredSignups = useMemo(() => {
        return signups.filter((s) => {
            if (levelFilter !== 'all' && normalize(s.dofe_level) !== normalize(levelFilter)) {
                return false;
            }
            if (unitFilter !== 'all' && (s.unit_name || 'Unassigned') !== unitFilter) {
                return false;
            }
            if (districtFilter !== 'all') {
                const itemDistrict = (s.district || unitDistrictMap[s.unit_name] || unitDistrictMap[String(s.unit_id)] || '').trim() || 'Unassigned';
                if (normalize(itemDistrict) !== normalize(districtFilter)) {
                    return false;
                }
            }
            if (searchQuery.trim() !== '') {
                const q = normalize(searchQuery);
                const first = normalize(s.explorer_first_name);
                const last = normalize(s.explorer_last_name);
                const full = `${first} ${last}`.trim();
                const rev = `${last} ${first}`.trim();
                if (!first.includes(q) && !last.includes(q) && !full.includes(q) && !rev.includes(q)) {
                    return false;
                }
            }
            return true;
        });
    }, [signups, levelFilter, unitFilter, districtFilter, searchQuery, unitDistrictMap]);

    const explorerRows = useMemo(() => {
        const buckets = groupSignupsByExplorerIdentity(filteredSignups);
        const rows: any[] = [];

        buckets.forEach((bucket, idx) => {
            const rawLevels = Array.from(
                new Set(bucket.items.map((i: any) => (i.dofe_level || '').trim().toLowerCase()))
            ).filter(Boolean);
            const levels = rawLevels.length > 0 ? rawLevels : [''];

            levels.forEach((lvl) => {
                const participantEntries = bucket.items.filter(
                    (i: any) => i.type === 'participant' && (lvl === '' || (i.dofe_level || '').trim().toLowerCase() === lvl)
                );
                const expeditionEntries = bucket.items.filter(
                    (i: any) => i.type === 'expedition' && (lvl === '' || (i.dofe_level || '').trim().toLowerCase() === lvl)
                );
                const entries = [...participantEntries, ...expeditionEntries];
                if (entries.length === 0) return;

                const primary = entries[0] || bucket.items[0];
                const expedWithPrefs = expeditionEntries.find((e: any) => e.expedition_preferences?.exped_type);
                const isSyncedOsm = !entries.some((e: any) => e.is_synced_osm === false || e.is_synced_osm === 0);

                const baseKey = bucket.scoutId !== 0 ? `scout_${bucket.scoutId}` : `explorer_${primary.type}_${primary.id}_${idx}`;
                rows.push({
                    rowKey: `${baseKey}_lvl_${lvl || 'none'}_p${participantEntries.length}_e${expeditionEntries.length}`,
                    scout_id: bucket.scoutId,
                    is_synced_osm: isSyncedOsm,
                    explorer_first_name: primary.explorer_first_name || '',
                    explorer_last_name: primary.explorer_last_name || '',
                    unit_name: entries.find((e: any) => e.unit_name && e.unit_name !== 'Unassigned')?.unit_name || primary.unit_name || 'Unassigned',
                    dofe_level: lvl || (primary.dofe_level || '').toLowerCase(),
                    expedition_preferences: expedWithPrefs ? expedWithPrefs.expedition_preferences : null,
                    participantEntries,
                    expeditionEntries,
                });
            });
        });

        if (expeditionTypeFilter !== 'all') {
            const targetFilter = normalize(expeditionTypeFilter);
            return rows.filter((row) =>
                row.expeditionEntries.some((entry: any) => {
                    const rawExpedType = normalize(entry.expedition_preferences?.exped_type || '');
                    const canonicalExpedType = normalizeExpeditionType(entry.expedition_preferences?.exped_type);
                    return canonicalExpedType === targetFilter || rawExpedType === targetFilter;
                })
            );
        }

        return rows;
    }, [filteredSignups, expeditionTypeFilter]);

    const uniqueUnits = useMemo(() => getUniqueUnits(signups), [signups]);

    const sortedRows = useMemo(() => {
        return [...explorerRows].sort((a, b) => {
            const valA = getSignupsSortValue(a, sortKey);
            const valB = getSignupsSortValue(b, sortKey);
            if (valA < valB) return sortOrder === 'asc' ? -1 : 1;
            if (valA > valB) return sortOrder === 'asc' ? 1 : -1;
            return 0;
        });
    }, [explorerRows, sortKey, sortOrder]);

    const groupedRows = useMemo(() => {
        return partitionGroupedRows(sortedRows, grouping);
    }, [grouping, sortedRows]);

    const totalItems = sortedRows.length;
    const totalPages = Math.max(1, Math.ceil(totalItems / itemsPerPage));

    const paginatedGroupedRows = useMemo(() => {
        return paginateGroupedRows(groupedRows, currentPage, itemsPerPage);
    }, [groupedRows, currentPage, itemsPerPage]);

    const handleSort = (key: string) => {
        if (sortKey === key) {
            setSortOrder(sortOrder === 'asc' ? 'desc' : 'asc');
        } else {
            setSortKey(key);
            setSortOrder('asc');
        }
    };

    const renderHeader = (label: string, key: string) => (
        <th onClick={() => handleSort(key)} className="ems-cursor-pointer">
            <div className="ems-flex-center ems-gap-4">
                <span>{label}</span>
                {sortKey === key && (
                    <span className="ems-small-text">{sortOrder === 'asc' ? '▲' : '▼'}</span>
                )}
            </div>
        </th>
    );

    if (!config.user_data.logged_in) {
        return (
            <div className="ems-leader-dashboard ems-leader-dashboard-root">
                <div>
                    <h2>Unit Leader Signups Dashboard</h2>
                    <p className="ems-mb-20">Please log in with your Unit Leader account to view explorer DofE signups.</p>
                    <a href={config.login_url} className="button">
                        Log In
                    </a>
                </div>
            </div>
        );
    }

    if (!config.user_data.can_access) {
        return (
            <div className="ems-leader-dashboard ems-leader-dashboard-root">
                <div>
                    <h2>Access Restricted</h2>
                    <p className="ems-mb-20">Your account does not have Unit Leader permissions to view this dashboard.</p>
                    <a href={config.logout_url} className="button">
                        Log Out &amp; Switch Accounts
                    </a>
                </div>
            </div>
        );
    }

    if (loading) {
        return (
            <div className="ems-leader-dashboard ems-leader-dashboard-root">
                <p>Loading explorer signups...</p>
            </div>
        );
    }

    const showUnitColumn = grouping !== 'esu';
    const visibleColumnCount = showUnitColumn ? 7 : 6;

    const hasActiveFilters =
        levelFilter !== 'all' ||
        expeditionTypeFilter !== 'all' ||
        unitFilter !== 'all' ||
        districtFilter !== 'all' ||
        searchQuery.trim() !== '';

    const formatTitleCase = (val?: string): string => {
        if (!val) return '';
        return val.charAt(0).toUpperCase() + val.slice(1);
    };

    const renderSubmissionStatus = (count: number, label: string) => {
        if (count > 1) {
            return (
                <span
                    className="ems-status-pill ems-status-pill--warning"
                    title={`Multiple ${label} submissions (${count})`}
                >
                    Duplicate ({count})
                </span>
            );
        }
        if (count === 1) {
            return (
                <span title={`${label} submitted`} className="ems-status-check">
                    ✓
                </span>
            );
        }
        return null;
    };

    const renderOsmSyncStatus = (row: any) => {
        if (row.scout_id !== 0) {
            if (row.is_synced_osm === false || row.is_synced_osm === 0) {
                return (
                    <span
                        className="ems-status-pill ems-status-pill--pending"
                        title="Linked to OSM, sync pending"
                    >
                        Pending
                    </span>
                );
            }
            return (
                <span
                    className="ems-status-pill ems-status-pill--synced"
                    title="Synced with OSM"
                >
                    Synced
                </span>
            );
        }
        return null;
    };

    const renderCountBtn = (
        count: number,
        drilldown: { level?: string; expedType?: string; district?: string; unit?: string; formLabel?: string },
        _testid?: string,
        isBold = false,
        missingExpedCount = 0
    ) => {
        const missingNote =
            missingExpedCount > 0
                ? ` (${missingExpedCount} missing Exped form)`
                : '';

        if (count <= 0) {
            return (
                <span
                    className="ems-matrix-muted-zero"
                    title={missingExpedCount > 0 ? `${missingExpedCount} missing Exped form` : undefined}
                >
                    0
                    {missingExpedCount > 0 && (
                        <span
                            className="ems-matrix-missing-dot"
                            aria-label={`${missingExpedCount} missing Exped form`}
                        />
                    )}
                </span>
            );
        }

        const levelPart = drilldown.level && drilldown.level !== 'all' ? `${formatTitleCase(drilldown.level)} ` : '';
        const modePart = drilldown.expedType && drilldown.expedType !== 'all' ? `${formatTitleCase(drilldown.expedType)} ` : '';
        const formPart = drilldown.formLabel ? `${drilldown.formLabel} ` : '';
        const targetPart =
            drilldown.unit && drilldown.unit !== 'all'
                ? ` in ${drilldown.unit}`
                : drilldown.district && drilldown.district !== 'all'
                ? ` in ${drilldown.district}`
                : '';
        const tooltip = `View ${count} ${levelPart}${modePart}${formPart}sign-ups${targetPart}${missingNote}`.replace(/\s+/g, ' ').trim();

        return (
            <button
                type="button"
                className={`ems-matrix-btn-cell ${isBold ? 'ems-matrix-btn-cell--total' : ''}`}
                title={tooltip}
                onClick={(e) => {
                    e.stopPropagation();
                    handleDrilldown({ ...drilldown, count });
                }}
            >
                <span className="ems-matrix-btn-cell__num">{count}</span>
                {missingExpedCount > 0 && (
                    <span
                        className="ems-matrix-missing-dot"
                        aria-label={`${missingExpedCount} missing Exped form`}
                    />
                )}
            </button>
        );
    };

    return (
        <div className="ems-leader-dashboard ems-leader-dashboard-root">
            {error && <div className="ems-error-notice">{error}</div>}

            <nav className="nav-tab-wrapper ems-nav-tab-wrapper ems-mb-20" aria-label="Dashboard sections">
                <button
                    type="button"
                    className={`nav-tab ${activeTab === 'explorers' ? 'nav-tab-active' : ''}`}
                    onClick={() => setActiveTab('explorers')}
                >
                    Explorer Signups ({totalItems})
                </button>
                <button
                    type="button"
                    className={`nav-tab ${activeTab === 'summary' ? 'nav-tab-active' : ''}`}
                    onClick={() => setActiveTab('summary')}
                >
                    Unit Summary
                </button>
                {showTeamsTab && (
                    <button
                        type="button"
                        className={`nav-tab ${activeTab === 'teams' ? 'nav-tab-active' : ''}`}
                        onClick={() => setActiveTab('teams')}
                    >
                        Teams
                    </button>
                )}
            </nav>

            {activeTab === 'teams' && showTeamsTab ? (
                <ModuleErrorBoundary moduleName="Leader Dashboard Teams">
                    <LeaderTeamsTab rootUrl={config.root_url} nonce={config.nonce} />
                </ModuleErrorBoundary>
            ) : activeTab === 'summary' ? (
                <ModuleErrorBoundary moduleName="Leader Dashboard Summary">
                    <div className="ems-summary-panel">
                    <div className="ems-leader-dashboard__filters ems-summary-toolbar ems-mb-20">
                        <div className="ems-flex-center ems-gap-8">
                            <span className="ems-toolbar__label">View:</span>
                            <label className={`ems-filter-pill ${summaryTypeFilter === 'all' ? 'ems-filter-pill--active' : ''}`}>
                                <input
                                    type="radio"
                                    name="leaderSummaryTypeFilter"
                                    value="all"
                                    checked={summaryTypeFilter === 'all'}
                                    onChange={() => setSummaryTypeFilter('all')}
                                />
                                All Signups
                            </label>
                            <label className={`ems-filter-pill ${summaryTypeFilter === 'expedition' ? 'ems-filter-pill--active' : ''}`}>
                                <input
                                    type="radio"
                                    name="leaderSummaryTypeFilter"
                                    value="expedition"
                                    checked={summaryTypeFilter === 'expedition'}
                                    onChange={() => setSummaryTypeFilter('expedition')}
                                />
                                Expedition Preferences
                            </label>
                            <label className={`ems-filter-pill ${summaryTypeFilter === 'participant' ? 'ems-filter-pill--active' : ''}`}>
                                <input
                                    type="radio"
                                    name="leaderSummaryTypeFilter"
                                    value="participant"
                                    checked={summaryTypeFilter === 'participant'}
                                    onChange={() => setSummaryTypeFilter('participant')}
                                />
                                Participant Places
                            </label>
                        </div>

                        {availableSummaryDistricts.length > 1 && (
                            <div className="ems-flex-center ems-gap-8">
                                <label htmlFor="summary-district-filter">Filter District:</label>
                                <select
                                    id="summary-district-filter"
                                    value={summaryDistrictFilter}
                                    onChange={(e) => setSummaryDistrictFilter(e.target.value)}
                                >
                                    <option value="all">All Districts</option>
                                    {availableSummaryDistricts.map((d) => (
                                        <option key={d} value={d}>{d}</option>
                                    ))}
                                </select>
                            </div>
                        )}

                        <div className="ems-flex-center ems-gap-8">
                            <label htmlFor="summary-unit-search">Search Unit:</label>
                            <div className="ems-search-input-wrap">
                                <input
                                    type="text"
                                    id="summary-unit-search"
                                    value={summarySearchQuery}
                                    onChange={(e) => setSummarySearchQuery(e.target.value)}
                                    placeholder="Search unit..."
                                    className="ems-input"
                                />
                                {summarySearchQuery && (
                                    <button
                                        type="button"
                                        className="ems-search-clear-btn"
                                        aria-label="Clear unit search"
                                        title="Clear search"
                                        onClick={() => setSummarySearchQuery('')}
                                    >
                                        ×
                                    </button>
                                )}
                            </div>
                        </div>

                        {filteredMatrixGroups.length > 0 && (
                            <button
                                type="button"
                                className="ems-summary-expand-btn"
                                onClick={handleToggleAllDistricts}
                            >
                                {allDistrictsCollapsed ? 'Expand All' : 'Collapse All'}
                            </button>
                        )}
                    </div>

                    {(summaryTypeFilter === 'expedition'
                        ? matrixData.totalExpeditions === 0
                        : summaryTypeFilter === 'participant'
                        ? matrixData.totalParticipant === 0
                        : matrixData.totalSignups === 0) ? (
                        <p className="ems-table-cell--center ems-italic ems-mt-16">
                            No signups found.
                        </p>
                    ) : (
                        <div className="ems-matrix-table-wrap">
                            <table
                                className="ems-matrix-table"
                                data-testid="leader-expedition-matrix"
                                aria-label="Expedition signups by district and unit"
                            >
                                <thead>
                                    {summaryTypeFilter === 'expedition' ? (
                                        <>
                                            <tr>
                                                <th rowSpan={2} scope="col" className="ems-matrix-th-unit">District / Unit</th>
                                                <th colSpan={3} scope="colgroup" className="ems-matrix-th-level ems-matrix-th-bronze">
                                                    Bronze
                                                </th>
                                                <th colSpan={3} scope="colgroup" className="ems-matrix-th-level ems-matrix-th-silver">
                                                    Silver
                                                </th>
                                                <th colSpan={3} scope="colgroup" className="ems-matrix-th-level ems-matrix-th-gold">
                                                    Gold
                                                </th>
                                                <th rowSpan={2} scope="col" className="ems-matrix-th-level ems-matrix-th-total">Total</th>
                                            </tr>
                                            <tr>
                                                <th scope="col" className="ems-matrix-th-sub">HW</th>
                                                <th scope="col" className="ems-matrix-th-sub">Bike</th>
                                                <th scope="col" className="ems-matrix-th-sub">Paddle</th>

                                                <th scope="col" className="ems-matrix-th-sub">HW</th>
                                                <th scope="col" className="ems-matrix-th-sub">Bike</th>
                                                <th scope="col" className="ems-matrix-th-sub">Paddle</th>

                                                <th scope="col" className="ems-matrix-th-sub">HW</th>
                                                <th scope="col" className="ems-matrix-th-sub">Bike</th>
                                                <th scope="col" className="ems-matrix-th-sub">Paddle</th>
                                            </tr>
                                        </>
                                    ) : summaryTypeFilter === 'participant' ? (
                                        <tr>
                                            <th scope="col" className="ems-matrix-th-unit">District / Unit</th>
                                            <th scope="col" className="ems-matrix-th-level ems-matrix-th-bronze">Bronze</th>
                                            <th scope="col" className="ems-matrix-th-level ems-matrix-th-silver">Silver</th>
                                            <th scope="col" className="ems-matrix-th-level ems-matrix-th-gold">Gold</th>
                                            <th scope="col" className="ems-matrix-th-level ems-matrix-th-total">Total</th>
                                        </tr>
                                    ) : (
                                        <>
                                            <tr>
                                                <th rowSpan={2} scope="col" className="ems-matrix-th-unit">District / Unit</th>
                                                <th colSpan={2} scope="colgroup" className="ems-matrix-th-level ems-matrix-th-bronze">
                                                    Bronze
                                                </th>
                                                <th colSpan={2} scope="colgroup" className="ems-matrix-th-level ems-matrix-th-silver">
                                                    Silver
                                                </th>
                                                <th colSpan={2} scope="colgroup" className="ems-matrix-th-level ems-matrix-th-gold">
                                                    Gold
                                                </th>
                                                <th rowSpan={2} scope="col" className="ems-matrix-th-level ems-matrix-th-total">Total</th>
                                            </tr>
                                            <tr>
                                                <th scope="col" className="ems-matrix-th-sub">Places</th>
                                                <th scope="col" className="ems-matrix-th-sub">Exped</th>
                                                <th scope="col" className="ems-matrix-th-sub">Places</th>
                                                <th scope="col" className="ems-matrix-th-sub">Exped</th>
                                                <th scope="col" className="ems-matrix-th-sub">Places</th>
                                                <th scope="col" className="ems-matrix-th-sub">Exped</th>
                                            </tr>
                                        </>
                                    )}
                                </thead>
                                <tbody>
                                    {filteredMatrixGroups.map((group) => {
                                        const isCollapsed = collapsedDistricts.has(group.district);
                                        return (
                                        <React.Fragment key={group.district}>
                                            {/* Collapsible District Group Header & Subtotal */}
                                            <tr
                                                key={`subtotal_${group.district}`}
                                                className={`ems-matrix-row-subtotal ems-table-group-header ${isCollapsed ? 'ems-matrix-row-subtotal--collapsed' : ''}`}
                                                data-testid={`matrix-subtotal-${group.district}`}
                                                onClick={() => toggleDistrictCollapsed(group.district)}
                                            >
                                                <td className="ems-matrix-col-subtotal-label">
                                                    <button
                                                        type="button"
                                                        className="ems-matrix-district-toggle"
                                                        aria-expanded={!isCollapsed}
                                                        onClick={(e) => {
                                                            e.stopPropagation();
                                                            toggleDistrictCollapsed(group.district);
                                                        }}
                                                    >
                                                        <span className="ems-matrix-district-chevron" aria-hidden="true">
                                                            {isCollapsed ? '▸' : '▾'}
                                                        </span>
                                                        <span className="ems-table-group-header__title">{group.district}</span>
                                                        <span className="ems-table-group-header__sep" aria-hidden="true">·</span>
                                                        <span className="ems-table-group-header__badge">
                                                            {group.units.length} {group.units.length === 1 ? 'unit' : 'units'}
                                                        </span>
                                                    </button>
                                                </td>
                                                {summaryTypeFilter === 'expedition' ? (
                                                    <>
                                                        <td className="ems-matrix-cell-number" data-testid="subtotal-bronze-hillwalking">
                                                            {renderCountBtn(group.subtotal.counts.bronze.hillwalking, { level: 'bronze', expedType: 'hillwalking', district: group.district, unit: 'all', formLabel: 'Expedition' })}
                                                        </td>
                                                        <td className="ems-matrix-cell-number" data-testid="subtotal-bronze-biking">
                                                            {renderCountBtn(group.subtotal.counts.bronze.biking, { level: 'bronze', expedType: 'biking', district: group.district, unit: 'all', formLabel: 'Expedition' })}
                                                        </td>
                                                        <td className="ems-matrix-cell-number" data-testid="subtotal-bronze-paddling">
                                                            {renderCountBtn(group.subtotal.counts.bronze.paddling, { level: 'bronze', expedType: 'paddling', district: group.district, unit: 'all', formLabel: 'Expedition' })}
                                                        </td>

                                                        <td className="ems-matrix-cell-number" data-testid="subtotal-silver-hillwalking">
                                                            {renderCountBtn(group.subtotal.counts.silver.hillwalking, { level: 'silver', expedType: 'hillwalking', district: group.district, unit: 'all', formLabel: 'Expedition' })}
                                                        </td>
                                                        <td className="ems-matrix-cell-number" data-testid="subtotal-silver-biking">
                                                            {renderCountBtn(group.subtotal.counts.silver.biking, { level: 'silver', expedType: 'biking', district: group.district, unit: 'all', formLabel: 'Expedition' })}
                                                        </td>
                                                        <td className="ems-matrix-cell-number" data-testid="subtotal-silver-paddling">
                                                            {renderCountBtn(group.subtotal.counts.silver.paddling, { level: 'silver', expedType: 'paddling', district: group.district, unit: 'all', formLabel: 'Expedition' })}
                                                        </td>

                                                        <td className="ems-matrix-cell-number" data-testid="subtotal-gold-hillwalking">
                                                            {renderCountBtn(group.subtotal.counts.gold.hillwalking, { level: 'gold', expedType: 'hillwalking', district: group.district, unit: 'all', formLabel: 'Expedition' })}
                                                        </td>
                                                        <td className="ems-matrix-cell-number" data-testid="subtotal-gold-biking">
                                                            {renderCountBtn(group.subtotal.counts.gold.biking, { level: 'gold', expedType: 'biking', district: group.district, unit: 'all', formLabel: 'Expedition' })}
                                                        </td>
                                                        <td className="ems-matrix-cell-number" data-testid="subtotal-gold-paddling">
                                                            {renderCountBtn(group.subtotal.counts.gold.paddling, { level: 'gold', expedType: 'paddling', district: group.district, unit: 'all', formLabel: 'Expedition' })}
                                                        </td>

                                                        <td className="ems-matrix-cell-number" data-testid="subtotal-total">
                                                            {renderCountBtn(group.subtotal.expeditionTotal, { district: group.district, unit: 'all', level: 'all', expedType: 'all', formLabel: 'Expedition' }, undefined, true)}
                                                        </td>
                                                    </>
                                                ) : summaryTypeFilter === 'participant' ? (
                                                    <>
                                                        <td className="ems-matrix-cell-number" data-testid="subtotal-bronze">
                                                            {renderCountBtn(group.subtotal.counts.bronze.participant, { level: 'bronze', district: group.district, unit: 'all', formLabel: 'Participant Places' })}
                                                        </td>
                                                        <td className="ems-matrix-cell-number" data-testid="subtotal-silver">
                                                            {renderCountBtn(group.subtotal.counts.silver.participant, { level: 'silver', district: group.district, unit: 'all', formLabel: 'Participant Places' })}
                                                        </td>
                                                        <td className="ems-matrix-cell-number" data-testid="subtotal-gold">
                                                            {renderCountBtn(group.subtotal.counts.gold.participant, { level: 'gold', district: group.district, unit: 'all', formLabel: 'Participant Places' })}
                                                        </td>
                                                        <td className="ems-matrix-cell-number" data-testid="subtotal-total">
                                                            {renderCountBtn(group.subtotal.participantTotal, { district: group.district, unit: 'all', level: 'all', expedType: 'all', formLabel: 'Participant Places' }, undefined, true)}
                                                        </td>
                                                    </>
                                                ) : (
                                                    <>
                                                        <td className="ems-matrix-cell-number" data-testid="subtotal-bronze-participant">
                                                            {renderCountBtn(group.subtotal.counts.bronze.participant, { level: 'bronze', district: group.district, unit: 'all', formLabel: 'Participant Places' })}
                                                        </td>
                                                        <td className="ems-matrix-cell-number" data-testid="subtotal-bronze-expedition">
                                                            {renderCountBtn(
                                                                group.subtotal.counts.bronze.expedition,
                                                                { level: 'bronze', district: group.district, unit: 'all', formLabel: 'Expedition' },
                                                                undefined,
                                                                false,
                                                                Math.max(0, group.subtotal.counts.bronze.participant - group.subtotal.counts.bronze.expedition)
                                                            )}
                                                        </td>
                                                        <td className="ems-matrix-cell-number" data-testid="subtotal-silver-participant">
                                                            {renderCountBtn(group.subtotal.counts.silver.participant, { level: 'silver', district: group.district, unit: 'all', formLabel: 'Participant Places' })}
                                                        </td>
                                                        <td className="ems-matrix-cell-number" data-testid="subtotal-silver-expedition">
                                                            {renderCountBtn(
                                                                group.subtotal.counts.silver.expedition,
                                                                { level: 'silver', district: group.district, unit: 'all', formLabel: 'Expedition' },
                                                                undefined,
                                                                false,
                                                                Math.max(0, group.subtotal.counts.silver.participant - group.subtotal.counts.silver.expedition)
                                                            )}
                                                        </td>
                                                        <td className="ems-matrix-cell-number" data-testid="subtotal-gold-participant">
                                                            {renderCountBtn(group.subtotal.counts.gold.participant, { level: 'gold', district: group.district, unit: 'all', formLabel: 'Participant Places' })}
                                                        </td>
                                                        <td className="ems-matrix-cell-number" data-testid="subtotal-gold-expedition">
                                                            {renderCountBtn(
                                                                group.subtotal.counts.gold.expedition,
                                                                { level: 'gold', district: group.district, unit: 'all', formLabel: 'Expedition' },
                                                                undefined,
                                                                false,
                                                                Math.max(0, group.subtotal.counts.gold.participant - group.subtotal.counts.gold.expedition)
                                                            )}
                                                        </td>
                                                        <td className="ems-matrix-cell-number" data-testid="subtotal-total">
                                                            {renderCountBtn(group.subtotal.total, { district: group.district, unit: 'all', level: 'all', expedType: 'all' }, undefined, true)}
                                                        </td>
                                                    </>
                                                )}
                                            </tr>

                                            {/* Indented Unit Rows */}
                                            {!isCollapsed && group.units.map((row) => (
                                                <tr key={`${group.district}_${row.unit}`} data-testid={`matrix-row-${row.unit}`}>
                                                    <th scope="row" className="ems-matrix-col-unit ems-matrix-col-unit--indented">{row.unit}</th>

                                                    {summaryTypeFilter === 'expedition' ? (
                                                        <>
                                                            <td className="ems-matrix-cell-number" data-testid="cell-bronze-hillwalking">
                                                                {renderCountBtn(row.counts.bronze.hillwalking, { level: 'bronze', expedType: 'hillwalking', unit: row.unit, district: group.district, formLabel: 'Expedition' })}
                                                            </td>
                                                            <td className="ems-matrix-cell-number" data-testid="cell-bronze-biking">
                                                                {renderCountBtn(row.counts.bronze.biking, { level: 'bronze', expedType: 'biking', unit: row.unit, district: group.district, formLabel: 'Expedition' })}
                                                            </td>
                                                            <td className="ems-matrix-cell-number" data-testid="cell-bronze-paddling">
                                                                {renderCountBtn(row.counts.bronze.paddling, { level: 'bronze', expedType: 'paddling', unit: row.unit, district: group.district, formLabel: 'Expedition' })}
                                                            </td>

                                                            <td className="ems-matrix-cell-number" data-testid="cell-silver-hillwalking">
                                                                {renderCountBtn(row.counts.silver.hillwalking, { level: 'silver', expedType: 'hillwalking', unit: row.unit, district: group.district, formLabel: 'Expedition' })}
                                                            </td>
                                                            <td className="ems-matrix-cell-number" data-testid="cell-silver-biking">
                                                                {renderCountBtn(row.counts.silver.biking, { level: 'silver', expedType: 'biking', unit: row.unit, district: group.district, formLabel: 'Expedition' })}
                                                            </td>
                                                            <td className="ems-matrix-cell-number" data-testid="cell-silver-paddling">
                                                                {renderCountBtn(row.counts.silver.paddling, { level: 'silver', expedType: 'paddling', unit: row.unit, district: group.district, formLabel: 'Expedition' })}
                                                            </td>

                                                            <td className="ems-matrix-cell-number" data-testid="cell-gold-hillwalking">
                                                                {renderCountBtn(row.counts.gold.hillwalking, { level: 'gold', expedType: 'hillwalking', unit: row.unit, district: group.district, formLabel: 'Expedition' })}
                                                            </td>
                                                            <td className="ems-matrix-cell-number" data-testid="cell-gold-biking">
                                                                {renderCountBtn(row.counts.gold.biking, { level: 'gold', expedType: 'biking', unit: row.unit, district: group.district, formLabel: 'Expedition' })}
                                                            </td>
                                                            <td className="ems-matrix-cell-number" data-testid="cell-gold-paddling">
                                                                {renderCountBtn(row.counts.gold.paddling, { level: 'gold', expedType: 'paddling', unit: row.unit, district: group.district, formLabel: 'Expedition' })}
                                                            </td>

                                                            <td className="ems-matrix-cell-number" data-testid="cell-total">
                                                                {renderCountBtn(row.expeditionTotal, { unit: row.unit, district: group.district, level: 'all', expedType: 'all', formLabel: 'Expedition' }, undefined, true)}
                                                            </td>
                                                        </>
                                                    ) : summaryTypeFilter === 'participant' ? (
                                                        <>
                                                            <td className="ems-matrix-cell-number" data-testid="cell-bronze">
                                                                {renderCountBtn(row.counts.bronze.participant, { level: 'bronze', unit: row.unit, district: group.district, formLabel: 'Participant Places' })}
                                                            </td>
                                                            <td className="ems-matrix-cell-number" data-testid="cell-silver">
                                                                {renderCountBtn(row.counts.silver.participant, { level: 'silver', unit: row.unit, district: group.district, formLabel: 'Participant Places' })}
                                                            </td>
                                                            <td className="ems-matrix-cell-number" data-testid="cell-gold">
                                                                {renderCountBtn(row.counts.gold.participant, { level: 'gold', unit: row.unit, district: group.district, formLabel: 'Participant Places' })}
                                                            </td>
                                                            <td className="ems-matrix-cell-number" data-testid="cell-total">
                                                                {renderCountBtn(row.participantTotal, { unit: row.unit, district: group.district, level: 'all', expedType: 'all', formLabel: 'Participant Places' }, undefined, true)}
                                                            </td>
                                                        </>
                                                    ) : (
                                                        <>
                                                            <td className="ems-matrix-cell-number" data-testid="cell-bronze-participant">
                                                                {renderCountBtn(row.counts.bronze.participant, { level: 'bronze', unit: row.unit, district: group.district, formLabel: 'Participant Places' })}
                                                            </td>
                                                            <td className="ems-matrix-cell-number" data-testid="cell-bronze-expedition">
                                                                {renderCountBtn(
                                                                    row.counts.bronze.expedition,
                                                                    { level: 'bronze', unit: row.unit, district: group.district, formLabel: 'Expedition' },
                                                                    undefined,
                                                                    false,
                                                                    Math.max(0, row.counts.bronze.participant - row.counts.bronze.expedition)
                                                                )}
                                                            </td>
                                                            <td className="ems-matrix-cell-number" data-testid="cell-silver-participant">
                                                                {renderCountBtn(row.counts.silver.participant, { level: 'silver', unit: row.unit, district: group.district, formLabel: 'Participant Places' })}
                                                            </td>
                                                            <td className="ems-matrix-cell-number" data-testid="cell-silver-expedition">
                                                                {renderCountBtn(
                                                                    row.counts.silver.expedition,
                                                                    { level: 'silver', unit: row.unit, district: group.district, formLabel: 'Expedition' },
                                                                    undefined,
                                                                    false,
                                                                    Math.max(0, row.counts.silver.participant - row.counts.silver.expedition)
                                                                )}
                                                            </td>
                                                            <td className="ems-matrix-cell-number" data-testid="cell-gold-participant">
                                                                {renderCountBtn(row.counts.gold.participant, { level: 'gold', unit: row.unit, district: group.district, formLabel: 'Participant Places' })}
                                                            </td>
                                                            <td className="ems-matrix-cell-number" data-testid="cell-gold-expedition">
                                                                {renderCountBtn(
                                                                    row.counts.gold.expedition,
                                                                    { level: 'gold', unit: row.unit, district: group.district, formLabel: 'Expedition' },
                                                                    undefined,
                                                                    false,
                                                                    Math.max(0, row.counts.gold.participant - row.counts.gold.expedition)
                                                                )}
                                                            </td>
                                                            <td className="ems-matrix-cell-number" data-testid="cell-total">
                                                                {renderCountBtn(row.total, { unit: row.unit, district: group.district, level: 'all', expedType: 'all' }, undefined, true)}
                                                            </td>
                                                        </>
                                                    )}
                                                </tr>
                                            ))}
                                        </React.Fragment>
                                        );
                                    })}
                                </tbody>
                                <tfoot>
                                    <tr className="ems-matrix-row-grand-total" data-testid="matrix-grand-total">
                                        <td className="ems-matrix-col-subtotal-label">
                                            <strong>Total</strong>
                                        </td>
                                        {summaryTypeFilter === 'expedition' ? (
                                            <>
                                                <td className="ems-matrix-cell-number" data-testid="grand-total-bronze-hillwalking">
                                                    {renderCountBtn(matrixData.grandTotal.counts.bronze.hillwalking, { level: 'bronze', expedType: 'hillwalking', district: 'all', unit: 'all', formLabel: 'Expedition' })}
                                                </td>
                                                <td className="ems-matrix-cell-number" data-testid="grand-total-bronze-biking">
                                                    {renderCountBtn(matrixData.grandTotal.counts.bronze.biking, { level: 'bronze', expedType: 'biking', district: 'all', unit: 'all', formLabel: 'Expedition' })}
                                                </td>
                                                <td className="ems-matrix-cell-number" data-testid="grand-total-bronze-paddling">
                                                    {renderCountBtn(matrixData.grandTotal.counts.bronze.paddling, { level: 'bronze', expedType: 'paddling', district: 'all', unit: 'all', formLabel: 'Expedition' })}
                                                </td>

                                                <td className="ems-matrix-cell-number" data-testid="grand-total-silver-hillwalking">
                                                    {renderCountBtn(matrixData.grandTotal.counts.silver.hillwalking, { level: 'silver', expedType: 'hillwalking', district: 'all', unit: 'all', formLabel: 'Expedition' })}
                                                </td>
                                                <td className="ems-matrix-cell-number" data-testid="grand-total-silver-biking">
                                                    {renderCountBtn(matrixData.grandTotal.counts.silver.biking, { level: 'silver', expedType: 'biking', district: 'all', unit: 'all', formLabel: 'Expedition' })}
                                                </td>
                                                <td className="ems-matrix-cell-number" data-testid="grand-total-silver-paddling">
                                                    {renderCountBtn(matrixData.grandTotal.counts.silver.paddling, { level: 'silver', expedType: 'paddling', district: 'all', unit: 'all', formLabel: 'Expedition' })}
                                                </td>

                                                <td className="ems-matrix-cell-number" data-testid="grand-total-gold-hillwalking">
                                                    {renderCountBtn(matrixData.grandTotal.counts.gold.hillwalking, { level: 'gold', expedType: 'hillwalking', district: 'all', unit: 'all', formLabel: 'Expedition' })}
                                                </td>
                                                <td className="ems-matrix-cell-number" data-testid="grand-total-gold-biking">
                                                    {renderCountBtn(matrixData.grandTotal.counts.gold.biking, { level: 'gold', expedType: 'biking', district: 'all', unit: 'all', formLabel: 'Expedition' })}
                                                </td>
                                                <td className="ems-matrix-cell-number" data-testid="grand-total-gold-paddling">
                                                    {renderCountBtn(matrixData.grandTotal.counts.gold.paddling, { level: 'gold', expedType: 'paddling', district: 'all', unit: 'all', formLabel: 'Expedition' })}
                                                </td>

                                                <td className="ems-matrix-cell-number" data-testid="grand-total-total">
                                                    {renderCountBtn(matrixData.grandTotal.expeditionTotal, { district: 'all', unit: 'all', level: 'all', expedType: 'all', formLabel: 'Expedition' }, undefined, true)}
                                                </td>
                                            </>
                                        ) : summaryTypeFilter === 'participant' ? (
                                            <>
                                                <td className="ems-matrix-cell-number" data-testid="grand-total-bronze">
                                                    {renderCountBtn(matrixData.grandTotal.counts.bronze.participant, { level: 'bronze', district: 'all', unit: 'all', formLabel: 'Participant Places' })}
                                                </td>
                                                <td className="ems-matrix-cell-number" data-testid="grand-total-silver">
                                                    {renderCountBtn(matrixData.grandTotal.counts.silver.participant, { level: 'silver', district: 'all', unit: 'all', formLabel: 'Participant Places' })}
                                                </td>
                                                <td className="ems-matrix-cell-number" data-testid="grand-total-gold">
                                                    {renderCountBtn(matrixData.grandTotal.counts.gold.participant, { level: 'gold', district: 'all', unit: 'all', formLabel: 'Participant Places' })}
                                                </td>
                                                <td className="ems-matrix-cell-number" data-testid="grand-total-total">
                                                    {renderCountBtn(matrixData.grandTotal.participantTotal, { district: 'all', unit: 'all', level: 'all', expedType: 'all', formLabel: 'Participant Places' }, undefined, true)}
                                                </td>
                                            </>
                                        ) : (
                                            <>
                                                <td className="ems-matrix-cell-number" data-testid="grand-total-bronze-participant">
                                                    {renderCountBtn(matrixData.grandTotal.counts.bronze.participant, { level: 'bronze', district: 'all', unit: 'all', formLabel: 'Participant Places' })}
                                                </td>
                                                <td className="ems-matrix-cell-number" data-testid="grand-total-bronze-expedition">
                                                    {renderCountBtn(matrixData.grandTotal.counts.bronze.expedition, { level: 'bronze', district: 'all', unit: 'all', formLabel: 'Expedition' })}
                                                </td>
                                                <td className="ems-matrix-cell-number" data-testid="grand-total-silver-participant">
                                                    {renderCountBtn(matrixData.grandTotal.counts.silver.participant, { level: 'silver', district: 'all', unit: 'all', formLabel: 'Participant Places' })}
                                                </td>
                                                <td className="ems-matrix-cell-number" data-testid="grand-total-silver-expedition">
                                                    {renderCountBtn(matrixData.grandTotal.counts.silver.expedition, { level: 'silver', district: 'all', unit: 'all', formLabel: 'Expedition' })}
                                                </td>
                                                <td className="ems-matrix-cell-number" data-testid="grand-total-gold-participant">
                                                    {renderCountBtn(matrixData.grandTotal.counts.gold.participant, { level: 'gold', district: 'all', unit: 'all', formLabel: 'Participant Places' })}
                                                </td>
                                                <td className="ems-matrix-cell-number" data-testid="grand-total-gold-expedition">
                                                    {renderCountBtn(matrixData.grandTotal.counts.gold.expedition, { level: 'gold', district: 'all', unit: 'all', formLabel: 'Expedition' })}
                                                </td>
                                                <td className="ems-matrix-cell-number" data-testid="grand-total-total">
                                                    {renderCountBtn(matrixData.grandTotal.total, { district: 'all', unit: 'all', level: 'all', expedType: 'all' }, undefined, true)}
                                                </td>
                                            </>
                                        )}
                                    </tr>
                                </tfoot>
                            </table>
                        </div>
                    )}

                    <div className="ems-summary-note-card" role="note" aria-label="Unit summary notes">
                        <div className="ems-summary-note-card__col">
                            <h4>How numbers are counted</h4>
                            <ul>
                                <li><strong>Places</strong> counts Participant Place sign-ups; <strong>Exped</strong> counts Expedition Preference forms.</li>
                                <li>An amber dot <span className="ems-matrix-missing-dot ems-matrix-missing-dot--inline" aria-hidden="true" /> on an <strong>Exped</strong> count marks units where <em>Places &gt; Exped</em> (explorers missing their expedition form).</li>
                                <li>Click any blue number to jump straight to the matching explorers in <strong>Explorer Signups</strong>.</li>
                            </ul>
                        </div>
                    </div>
                </div>
                </ModuleErrorBoundary>
            ) : (
                <ModuleErrorBoundary moduleName="Leader Dashboard Explorer Signups">
                    <>
                    {drilldownBanner && (
                        <div className="ems-drilldown-banner" role="status" data-testid="leader-drilldown-banner">
                            <div className="ems-drilldown-banner__info">
                                <span className="ems-drilldown-banner__label">Filtered by:</span>
                                <span className="ems-drilldown-banner__chip">
                                    {[
                                        drilldownBanner.unit || drilldownBanner.district || 'All Units',
                                        drilldownBanner.level ? formatTitleCase(drilldownBanner.level) : null,
                                        drilldownBanner.expedType ? formatTitleCase(drilldownBanner.expedType) : null,
                                        drilldownBanner.formLabel || null,
                                    ]
                                        .filter(Boolean)
                                        .join(' · ')}
                                    {typeof drilldownBanner.count === 'number' ? ` (${drilldownBanner.count})` : ''}
                                </span>
                            </div>
                            <div className="ems-drilldown-banner__actions">
                                <button
                                    type="button"
                                    className="ems-drilldown-banner__clear"
                                    onClick={handleClearFilters}
                                >
                                    Clear filter ×
                                </button>
                                <button
                                    type="button"
                                    className="ems-drilldown-banner__back"
                                    onClick={() => setActiveTab('summary')}
                                >
                                    ← Back to Unit Summary
                                </button>
                            </div>
                        </div>
                    )}
                    <div className="ems-leader-dashboard__filters ems-explorers-toolbar ems-mb-20">
                        <div className="ems-toolbar-control">
                            <label htmlFor="leader-grouping-select">Group By:</label>
                            <select
                                id="leader-grouping-select"
                                value={grouping}
                                onChange={(e) => setGrouping(e.target.value as any)}
                            >
                                <option value="none">None (Flat List)</option>
                                <option value="level">DofE Level</option>
                                <option value="expedition">Expedition Type</option>
                                <option value="esu">Unit (ESU)</option>
                            </select>
                        </div>

                        <div className="ems-toolbar-control">
                            <label htmlFor="leader-level-filter">Level:</label>
                            <select
                                id="leader-level-filter"
                                value={levelFilter}
                                onChange={(e) => setLevelFilter(e.target.value)}
                            >
                                <option value="all">All Levels</option>
                                <option value="bronze">Bronze</option>
                                <option value="silver">Silver</option>
                                <option value="gold">Gold</option>
                            </select>
                        </div>

                        <div className="ems-toolbar-control">
                            <label htmlFor="leader-expedition-type-filter">Expedition Type:</label>
                            <select
                                id="leader-expedition-type-filter"
                                value={expeditionTypeFilter}
                                onChange={(e) => setExpeditionTypeFilter(e.target.value)}
                            >
                                <option value="all">All Expeditions</option>
                                <option value="hillwalking">Hillwalking</option>
                                <option value="biking">Biking</option>
                                <option value="paddling">Paddling</option>
                            </select>
                        </div>

                        <div className="ems-toolbar-control">
                            <label htmlFor="leader-district-filter">District:</label>
                            <select
                                id="leader-district-filter"
                                value={districtFilter}
                                onChange={(e) => setDistrictFilter(e.target.value)}
                            >
                                <option value="all">All Districts</option>
                                {uniqueDistricts.map((d) => (
                                    <option key={d} value={d}>{d}</option>
                                ))}
                                <option value="unassigned">Unassigned</option>
                            </select>
                        </div>

                        <div className="ems-toolbar-control">
                            <label htmlFor="leader-unit-filter">Unit:</label>
                            <select
                                id="leader-unit-filter"
                                value={unitFilter}
                                onChange={(e) => setUnitFilter(e.target.value)}
                            >
                                <option value="all">All Units</option>
                                {uniqueUnits.map((u) => (
                                    <option key={u} value={u}>{u}</option>
                                ))}
                            </select>
                        </div>

                        <div className="ems-toolbar-control">
                            <label htmlFor="leader-explorer-search">Search:</label>
                            <div className="ems-search-input-wrap">
                                <input
                                    type="text"
                                    id="leader-explorer-search"
                                    value={searchQuery}
                                    onChange={(e) => setSearchQuery(e.target.value)}
                                    placeholder="Search by name..."
                                    className="ems-input"
                                />
                                {searchQuery && (
                                    <button
                                        type="button"
                                        className="ems-search-clear-btn"
                                        aria-label="Clear explorer search"
                                        title="Clear search"
                                        onClick={() => setSearchQuery('')}
                                    >
                                        ×
                                    </button>
                                )}
                            </div>
                        </div>

                        {hasActiveFilters && (
                            <button
                                type="button"
                                className="ems-btn-neutral ems-clear-filters-btn"
                                onClick={handleClearFilters}
                                data-testid="clear-filters-btn"
                            >
                                Clear Filters
                            </button>
                        )}
                    </div>

                    <div className="ems-explorers-table-wrap">
                        <table className="ems-explorers-table">
                            <thead>
                                <tr>
                                    {renderHeader('Explorer Name', 'explorer_first_name')}
                                    {renderHeader('Level', 'dofe_level')}
                                    {renderHeader('Participant Place', 'participant')}
                                    {renderHeader('Expedition Signup', 'expedition_signup')}
                                    {renderHeader('Expedition Type', 'expedition')}
                                    {showUnitColumn && renderHeader('Unit', 'unit_name')}
                                    {renderHeader('OSM Sync', 'osm_sync')}
                                </tr>
                            </thead>
                            <tbody>
                                {paginatedGroupedRows.length === 0 || (paginatedGroupedRows.length === 1 && paginatedGroupedRows[0].items.length === 0) ? (
                                    <tr>
                                        <td colSpan={visibleColumnCount} className="ems-table-cell--center ems-italic">
                                            No signup records found for this filter state.
                                        </td>
                                    </tr>
                                ) : (
                                    paginatedGroupedRows.map((g) => (
                                        <React.Fragment key={g.title || 'flat'}>
                                            {g.title && (
                                                <tr className="ems-table-group-header">
                                                    <td colSpan={visibleColumnCount}>
                                                        <div className="ems-table-group-header__content">
                                                            <span className="ems-table-group-header__title">{g.title}</span>
                                                            {' '}
                                                            <span className="ems-table-group-header__sep" aria-hidden="true">·</span>
                                                            {' '}
                                                            <span className="ems-table-group-header__badge">
                                                                {(() => {
                                                                    const uniqueCount = new Set(
                                                                        g.items.map((s: any) => s.scout_id !== 0 ? `scout_${s.scout_id}` : `guest_${s.explorer_first_name}_${s.explorer_last_name}`)
                                                                    ).size;
                                                                    return `${uniqueCount} ${uniqueCount === 1 ? 'explorer' : 'explorers'}`;
                                                                })()}
                                                            </span>
                                                        </div>
                                                    </td>
                                                </tr>
                                            )}
                                            {g.items.map((row: any) => (
                                                <tr key={row.rowKey}>
                                                    <td>
                                                        <strong>{row.explorer_first_name} {row.explorer_last_name}</strong>
                                                    </td>
                                                    <td>
                                                        <span className={`ems-pill ems-pill--${row.dofe_level}`}>
                                                            {row.dofe_level}
                                                        </span>
                                                    </td>
                                                    <td className="ems-table-cell--center">
                                                        {renderSubmissionStatus(
                                                            row.participantEntries.length,
                                                            'Participant Place'
                                                        )}
                                                    </td>
                                                    <td className="ems-table-cell--center">
                                                        {renderSubmissionStatus(
                                                            row.expeditionEntries.length,
                                                            'Expedition Signup'
                                                        )}
                                                    </td>
                                                    <td>
                                                        {row.expedition_preferences?.exped_type ? (
                                                            <span>{row.expedition_preferences.exped_type}</span>
                                                        ) : (
                                                            <span className="ems-muted-dash">—</span>
                                                        )}
                                                    </td>
                                                    {showUnitColumn && (
                                                        <td>{row.unit_name || 'Unassigned'}</td>
                                                    )}
                                                    <td className="ems-table-cell--center">
                                                        {renderOsmSyncStatus(row)}
                                                    </td>
                                                </tr>
                                            ))}
                                        </React.Fragment>
                                    ))
                                )}
                            </tbody>
                        </table>
                    </div>

                    {totalItems > 0 && (
                        <div className="ems-leader-dashboard__pagination ems-flex-between ems-wrap ems-gap-12 ems-mt-16">
                            <div className="ems-leader-dashboard__nowrap ems-pagination-summary">
                                Showing {(currentPage - 1) * itemsPerPage + 1}–{Math.min(currentPage * itemsPerPage, totalItems)} of {totalItems} explorers
                            </div>
                            <div className="ems-flex-center ems-gap-12 ems-wrap">
                                <div className="ems-flex-center ems-gap-8">
                                    <label htmlFor="leader-items-per-page">Items per page:</label>
                                    <select
                                        id="leader-items-per-page"
                                        value={itemsPerPage}
                                        onChange={(e) => {
                                            setItemsPerPage(parseInt(e.target.value, 10));
                                            setCurrentPage(1);
                                        }}
                                    >
                                        <option value={5}>5</option>
                                        <option value={10}>10</option>
                                        <option value={25}>25</option>
                                        <option value={50}>50</option>
                                        <option value={100}>100</option>
                                    </select>
                                </div>

                                <div className="ems-flex-center ems-gap-8">
                                    <button
                                        type="button"
                                        className="ems-btn-neutral ems-pagination-btn"
                                        onClick={() => setCurrentPage(1)}
                                        disabled={currentPage === 1}
                                        aria-label="First page"
                                    >
                                        «
                                    </button>
                                    <button
                                        type="button"
                                        className="ems-btn-neutral ems-pagination-btn"
                                        onClick={() => setCurrentPage((prev) => Math.max(prev - 1, 1))}
                                        disabled={currentPage === 1}
                                    >
                                        ‹ Prev
                                    </button>
                                    <span className="ems-leader-dashboard__nowrap ems-pagination-page">
                                        Page {currentPage} of {totalPages}
                                    </span>
                                    <button
                                        type="button"
                                        className="ems-btn-neutral ems-pagination-btn"
                                        onClick={() => setCurrentPage((prev) => Math.min(prev + 1, totalPages))}
                                        disabled={currentPage === totalPages}
                                    >
                                        Next ›
                                    </button>
                                    <button
                                        type="button"
                                        className="ems-btn-neutral ems-pagination-btn"
                                        onClick={() => setCurrentPage(totalPages)}
                                        disabled={currentPage === totalPages}
                                        aria-label="Last page"
                                    >
                                        »
                                    </button>
                                </div>
                            </div>
                        </div>
                    )}

                    <div className="ems-summary-note-card ems-explorers-help-card" role="note" aria-label="Explorer signups help">
                        <div className="ems-summary-note-card__col">
                            <h4>Understanding statuses</h4>
                            <ul>
                                <li><strong>✓</strong> confirms a form has been submitted; a blank cell means that form has not yet been submitted.</li>
                                <li><strong>Duplicate (N)</strong> flags multiple submissions for the same award level so leaders can follow up.</li>
                                <li><strong>OSM Sync</strong> shows <strong>Synced</strong> when matched to an OSM member record, <strong>Pending</strong> when awaiting sync, or blank if not yet linked.</li>
                            </ul>
                        </div>
                        <div className="ems-summary-note-card__col">
                            <h4>Filtering &amp; grouping</h4>
                            <ul>
                                <li>Selecting <strong>Paddling</strong> in <strong>Expedition Type</strong> includes both standard <em>Paddling</em> and <em>Paddling (register interest)</em> sign-ups.</li>
                                <li>Use <strong>Group By</strong> to organise rows by <strong>Unit (ESU)</strong>, <strong>DofE Level</strong>, <strong>Expedition Type</strong>, or a flat list.</li>
                                <li>Click any column heading to sort; use <strong>Clear Filters</strong> whenever filters are active to reset the view.</li>
                            </ul>
                        </div>
                    </div>
                </>
                </ModuleErrorBoundary>
            )}

            {(buildInfo?.plugin_version || buildInfo?.server_build || bundleBuildId) && (() => {
                const serverBuildId = buildInfo?.server_build || '';
                const latestBuildId = liveBuildId || serverBuildId;
                const hasMismatch =
                    Boolean(bundleBuildId) &&
                    ((Boolean(serverBuildId) && bundleBuildId !== serverBuildId) ||
                        (Boolean(liveBuildId) && bundleBuildId !== liveBuildId));
                const isUpToDate =
                    !hasMismatch && Boolean(bundleBuildId) && Boolean(latestBuildId);
                const displayedBuild = formatBuildTimestamp(bundleBuildId || latestBuildId);
                const latestFormatted = formatBuildTimestamp(latestBuildId);

                return (
                    <footer className="ems-dashboard-footer" data-testid="leader-dashboard-footer">
                        <span className="ems-dashboard-footer__meta">
                            {buildInfo?.plugin_version ? `EMS v${buildInfo.plugin_version}` : 'EMS'}
                            {displayedBuild ? ` · Build ${displayedBuild}` : ''}
                        </span>
                        <span className="ems-dashboard-footer__cache">
                            {hasMismatch ? (
                                <>
                                    <span
                                        className="ems-dashboard-footer__badge ems-dashboard-footer__badge--stale"
                                        title={`Loaded bundle (${displayedBuild}) differs from latest server build (${latestFormatted}).`}
                                    >
                                        Stale cache{latestFormatted ? ` (latest: ${latestFormatted})` : ''}
                                    </span>
                                    <button
                                        type="button"
                                        className="ems-dashboard-footer__reload"
                                        onClick={() => window.location.reload()}
                                    >
                                        Reload
                                    </button>
                                </>
                            ) : isUpToDate ? (
                                <span
                                    className="ems-dashboard-footer__badge ems-dashboard-footer__badge--latest"
                                    title="Loaded scripts match the latest deployed build"
                                >
                                    <span className="ems-dashboard-footer__dot" aria-hidden="true" />
                                    Latest scripts
                                </span>
                            ) : null}
                        </span>
                    </footer>
                );
            })()}
        </div>
    );
};
