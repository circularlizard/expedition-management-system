import React, { useState, useEffect, useCallback } from 'react';
import { useBoard } from './useBoard';
import { useOSMEvents } from './useOSMEvents';
import { EventsDashboard } from './EventsDashboard';
import { EventDetailPage } from './EventDetailPage';
import { Expedition } from './types';
import CohortsContinuityView from './CohortsContinuityView';
import StageMatrixView from './StageMatrixView';
import TeamsReadinessView from './TeamsReadinessView';
import { EventForm } from './EventForm';
import { ManualNotifyModal } from './ManualNotifyModal';
import { AutoProposeTeamsModal } from './AutoProposeTeamsModal';
import { DateConflictResolverModal } from './DateConflictResolverModal';
import { ResyncQualifierModal } from './ResyncQualifierModal';
import Explorer360Drawer from '../shared/Explorer360Drawer';
import { PlanningLevel, TeamScopeBar } from './TeamScopeBar';
import { useTeamPlanningData } from './useTeamPlanningData';
import { NotifyModalOptions, toCohortTransportMode } from './cohortTypes';
import { ModuleErrorBoundary } from '../../shared/ModuleErrorBoundary';

type BoardTab = 'dashboard' | 'team-builder' | 'date-grid' | 'readiness' | 'detail' | 'create';

function normalizePlanningTransport(raw?: string): string {
    const n = (raw || '').trim().toLowerCase();
    if (n === 'foot' || n === 'walking' || n === 'hillwalking') return 'hillwalking';
    if (n === 'bike' || n === 'cycling' || n === 'biking') return 'biking';
    if (n === 'canoe' || n === 'paddle' || n === 'paddling') return 'paddling';
    return 'hillwalking';
}

const ALL_PLANNING_LEVELS: PlanningLevel[] = ['bronze', 'silver', 'gold'];

function normalizePlanningLevels(raw?: string): PlanningLevel[] {
    const cleaned = (raw || '').trim().toLowerCase();
    if (!cleaned) return ['silver'];
    if (cleaned === 'all') return [...ALL_PLANNING_LEVELS];
    const parts = cleaned
        .split(',')
        .map((p) => p.trim())
        .filter((p): p is PlanningLevel => p === 'bronze' || p === 'silver' || p === 'gold');
    const unique = ALL_PLANNING_LEVELS.filter((l) => parts.includes(l));
    return unique.length > 0 ? unique : ['silver'];
}

const ExpeditionBoard: React.FC = () => {
    const config = window.emsExpeditionBoard || { root_url: '/wp-json/ems/v1', nonce: '', units: [] };
    const { data, loading, error, refetch } = useBoard();
    const { events: osmEvents, loading: osmEventsLoading } = useOSMEvents();

    const [activeTab, setActiveTab] = useState<BoardTab>('dashboard');
    const [selectedEvent, setSelectedEvent] = useState<Expedition | null>(null);
    const [eventListContext, setEventListContext] = useState<Expedition[]>([]);
    const [initialEdit, setInitialEdit] = useState(false);

    const [planningLevels, setPlanningLevels] = useState<PlanningLevel[]>(['silver']);
    const [planningTransport, setPlanningTransport] = useState<string>('hillwalking');
    const [notifyModalOpts, setNotifyModalOpts] = useState<NotifyModalOptions | null>(null);
    const [autoProposeOpen, setAutoProposeOpen] = useState<boolean>(false);
    const [resyncQualifiersOpen, setResyncQualifiersOpen] = useState<boolean>(false);
    const [conflictModalState, setConflictModalState] = useState<{ open: boolean; focusSignupId: number | null }>({
        open: false,
        focusSignupId: null,
    });
    const [exportingPdf, setExportingPdf] = useState<boolean>(false);
    const [drawerTarget, setDrawerTarget] = useState<{ scoutId?: number; signupId?: number } | null>(null);

    const isPlanningTab = activeTab === 'team-builder' || activeTab === 'date-grid';
    const planningData = useTeamPlanningData(planningLevels, planningTransport, isPlanningTab);

    useEffect(() => {
        const params = new URLSearchParams(window.location.search);
        const tab = params.get('tab');
        if (tab === 'planning') {
            setActiveTab('team-builder');
        } else if (tab && ['dashboard', 'team-builder', 'date-grid', 'readiness', 'create'].includes(tab)) {
            setActiveTab(tab as BoardTab);
        }
        const lvl = params.get('level');
        if (lvl) setPlanningLevels(normalizePlanningLevels(lvl));
        const tr = params.get('transport');
        if (tr) setPlanningTransport(normalizePlanningTransport(tr));

        const eventId = params.get('event_id');
        if (eventId && data?.seasons) {
            for (const season of data.seasons) {
                const event = season.events.find(e => e.ID === Number(eventId));
                if (event) {
                    setSelectedEvent(event);
                    setInitialEdit(false);
                    setActiveTab('detail');
                    break;
                }
            }
        }
    }, [data]);

    const handleSelectEvent = (event: Expedition, visibleEvents?: Expedition[]) => {
        setSelectedEvent(event);
        if (visibleEvents && visibleEvents.length > 0) {
            setEventListContext(visibleEvents);
        } else if (data?.seasons?.[0]?.events) {
            setEventListContext(data.seasons[0].events);
        }
        setInitialEdit(false);
        setActiveTab('detail');
    };

    const handleEditEvent = (event: Expedition, visibleEvents?: Expedition[]) => {
        setSelectedEvent(event);
        if (visibleEvents && visibleEvents.length > 0) {
            setEventListContext(visibleEvents);
        } else if (data?.seasons?.[0]?.events) {
            setEventListContext(data.seasons[0].events);
        }
        setInitialEdit(true);
        setActiveTab('detail');
    };

    const handleOpenEventById = useCallback(async (eventId: number) => {
        if (!eventId || !data?.seasons) return;
        for (const season of data.seasons) {
            const found = season.events.find(e => e.ID === eventId);
            if (found) {
                setSelectedEvent(found);
                setInitialEdit(false);
                setActiveTab('detail');
                return;
            }
        }
        try {
            const res = await fetch(`${config.root_url}/events/${eventId}`, {
                headers: { 'X-WP-Nonce': config.nonce },
            });
            if (res.ok) {
                const ev = await res.json();
                if (ev?.ID) {
                    setSelectedEvent(ev);
                    setInitialEdit(false);
                    setActiveTab('detail');
                }
            }
        } catch {
            // Ignore fetch failure on cross-link fallback
        }
    }, [data, config.root_url, config.nonce]);

    const handleOpenTeamBuilder = useCallback(
        (opts?: { level?: string; transport?: string; view?: 'team-builder' | 'date-grid' }) => {
            if (opts?.level) setPlanningLevels(normalizePlanningLevels(opts.level));
            if (opts?.transport) setPlanningTransport(normalizePlanningTransport(opts.transport));
            setActiveTab(opts?.view ?? 'team-builder');
        },
        []
    );

    const handleExportReviewPdf = useCallback(async () => {
        setExportingPdf(true);
        planningData.setFeedback(null);
        try {
            const params = new URLSearchParams({
                dofe_level: planningLevels.join(',') || 'silver',
                transport_mode: toCohortTransportMode(planningTransport),
            });
            const res = await fetch(`${config.root_url}/teams-builder/report-pdf?${params.toString()}`, {
                headers: { 'X-WP-Nonce': config.nonce },
            });
            const contentType = res.headers.get('content-type') || '';
            if (!res.ok || contentType.includes('application/json')) {
                const errData = await res.json().catch(() => ({}));
                throw new Error(errData?.message || `Failed to generate PDF report (HTTP ${res.status})`);
            }
            const blob = await res.blob();
            const disposition = res.headers.get('content-disposition') || '';
            const match = disposition.match(/filename="?([^"]+)"?/i);
            const filename =
                match?.[1] ||
                `ems-teams-review-${planningLevels.join('-') || 'all'}-${planningTransport}.pdf`;

            const url = URL.createObjectURL(blob);
            const link = document.createElement('a');
            link.href = url;
            link.download = filename;
            document.body.appendChild(link);
            link.click();
            link.remove();
            URL.revokeObjectURL(url);
        } catch (err) {
            planningData.setFeedback({
                ok: false,
                msg: err instanceof Error ? err.message : 'Failed to generate PDF report.',
            });
        } finally {
            setExportingPdf(false);
        }
    }, [planningLevels, planningTransport, config.root_url, config.nonce, planningData]);

    const handleBack = () => {
        setSelectedEvent(null);
        setInitialEdit(false);
        setActiveTab('dashboard');
    };

    const handleEventUpdated = (updated: Expedition) => {
        setSelectedEvent(updated);
        setEventListContext((prev) =>
            prev.map((ev) => (ev.ID === updated.ID ? { ...ev, ...updated } : ev))
        );
        refetch();
    };

    const handleNavigateEvent = (
        targetEvent: Expedition,
        opts?: { keepEditing?: boolean; savedEvent?: Expedition }
    ) => {
        if (opts?.savedEvent) {
            const saved = opts.savedEvent;
            setEventListContext((prev) =>
                prev.map((ev) => (ev.ID === saved.ID ? { ...ev, ...saved } : ev))
            );
            refetch();
        }
        setSelectedEvent(targetEvent);
        setInitialEdit(Boolean(opts?.keepEditing));
        setActiveTab('detail');
    };

    if (loading) return <p>Loading board…</p>;
    if (error) return <div className="notice notice-error"><p>{error}</p></div>;
    if (!data || !Array.isArray(data.seasons)) {
        return (
            <div className="notice notice-error">
                <p>The expedition board could not be displayed: the server returned an unexpected response shape (no <code>seasons</code> data). Please reload, and if the problem persists check the REST endpoint <code>ems/v1/expedition-board</code>.</p>
            </div>
        );
    }

    const units: any[] = config.units || [];

    return (
        <div className="ems-board">
            <div className="ems-board-header">
                <span className="ems-board-synced">
                    Last synced with OSM: {data.last_sync ? new Date(data.last_sync).toLocaleString() : 'Never'}
                </span>
            </div>

            {activeTab !== 'detail' && activeTab !== 'create' && (
                <nav className="nav-tab-wrapper">
                    <button
                        className={`nav-tab ${activeTab === 'dashboard' ? 'nav-tab-active' : ''}`}
                        onClick={() => setActiveTab('dashboard')}
                    >
                        Expeditions
                    </button>
                    <button
                        className={`nav-tab ${activeTab === 'date-grid' ? 'nav-tab-active' : ''}`}
                        onClick={() => setActiveTab('date-grid')}
                    >
                        Availability
                    </button>
                    <button
                        className={`nav-tab ${activeTab === 'team-builder' ? 'nav-tab-active' : ''}`}
                        onClick={() => setActiveTab('team-builder')}
                    >
                        Teams
                    </button>
                    <button
                        className={`nav-tab ${activeTab === 'readiness' ? 'nav-tab-active' : ''}`}
                        onClick={() => setActiveTab('readiness')}
                    >
                        Readiness
                    </button>
                </nav>
            )}

            <div className={`tab-content ${(activeTab === 'detail' || activeTab === 'create') ? '' : 'ems-mt-20'}`}>
                {activeTab === 'dashboard' && (
                    <ModuleErrorBoundary moduleName="Events Dashboard">
                        <EventsDashboard
                            onSelectEvent={handleSelectEvent}
                            onEditEvent={handleEditEvent}
                            osmEvents={osmEvents}
                            osmEventsLoading={osmEventsLoading}
                            onCreateEvent={() => setActiveTab('create')}
                        />
                    </ModuleErrorBoundary>
                )}
                {activeTab === 'detail' && selectedEvent && (
                    <ModuleErrorBoundary moduleName="Event Details">
                        <EventDetailPage
                            event={selectedEvent}
                            onBack={handleBack}
                            osmEvents={osmEvents}
                            allEvents={data.seasons[0]?.events ?? []}
                            eventList={eventListContext.length > 0 ? eventListContext : (data.seasons[0]?.events ?? [])}
                            lastSync={data.last_sync ?? null}
                            onEventUpdated={handleEventUpdated}
                            onNavigateEvent={handleNavigateEvent}
                            initialEdit={initialEdit}
                            onOpenTeamBuilder={handleOpenTeamBuilder}
                        />
                    </ModuleErrorBoundary>
                )}
                {activeTab === 'create' && (
                    <ModuleErrorBoundary moduleName="Create Event">
                        <div className="ems-event-detail">
                            <div className="ems-event-detail__toolbar">
                                <button id="ems-back-to-events" type="button" className="button-link ems-event-detail__back" onClick={handleBack}>← Back to Events</button>
                            </div>
                            <div className="ems-event-detail__header">
                                <div>
                                    <h1 className="ems-event-detail__title">Create Event</h1>
                                </div>
                            </div>
                            <div className="ems-event-detail__content">
                                <div className="ems-panel">
                                    <EventForm
                                        seasonId={0}
                                        osmEvents={osmEvents}
                                        onSaved={() => {
                                            handleBack();
                                            refetch();
                                        }}
                                        onCancel={handleBack}
                                    />
                                </div>
                            </div>
                        </div>
                    </ModuleErrorBoundary>
                )}
                {isPlanningTab && (
                    <div className="ems-planning-matrix">
                        {planningData.feedback && (
                            <div className={`notice ${planningData.feedback.ok ? 'notice-success' : 'notice-error'} is-dismissible ems-mb-16`}>
                                <p>{planningData.feedback.msg}</p>
                                <button type="button" className="notice-dismiss" onClick={() => planningData.setFeedback(null)}>
                                    <span className="screen-reader-text">Dismiss</span>
                                </button>
                            </div>
                        )}

                        {planningData.error && (
                            <div className="notice notice-error ems-mb-16">
                                <p>{planningData.error}</p>
                            </div>
                        )}

                        <TeamScopeBar
                            levels={planningLevels}
                            transport={planningTransport}
                            pendingNotifyCount={planningData.pendingNotifyCount}
                            onChangeLevels={setPlanningLevels}
                            onChangeTransport={setPlanningTransport}
                            onOpenConflictResolver={
                                activeTab === 'team-builder'
                                    ? () => setConflictModalState({ open: true, focusSignupId: null })
                                    : undefined
                            }
                            onOpenResyncQualifiers={
                                activeTab === 'team-builder'
                                    ? () => setResyncQualifiersOpen(true)
                                    : undefined
                            }
                            onExportPdf={activeTab === 'team-builder' ? () => void handleExportReviewPdf() : undefined}
                            exportingPdf={exportingPdf}
                            onOpenAutoPropose={activeTab === 'team-builder' ? () => setAutoProposeOpen(true) : undefined}
                            onOpenNotify={() =>
                                setNotifyModalOpts({
                                    scope: 'all',
                                    level: planningLevels.join(','),
                                    transport: planningTransport,
                                })
                            }
                        />

                        {planningData.loading ? (
                            <div className="ems-planning-spinner">
                                <span className="ems-spinner" aria-label="Loading team planning board…" />
                            </div>
                        ) : activeTab === 'team-builder' ? (
                            <ModuleErrorBoundary moduleName="Team Builder">
                                <CohortsContinuityView
                                    level={planningLevels.join(',')}
                                    transport={planningTransport}
                                    rootUrl={config.root_url}
                                    nonce={config.nonce}
                                    units={units}
                                    cohorts={planningData.cohorts}
                                    trainingEvents={planningData.trainingEvents}
                                    practiceEvents={planningData.practiceEvents}
                                    qualifierEvents={planningData.qualifierEvents}
                                    trainingExplorers={planningData.trainingExplorers}
                                    practiceExplorers={planningData.practiceExplorers}
                                    qualifierExplorers={planningData.qualifierExplorers}
                                    onRefreshAll={planningData.fetchAllData}
                                    onFeedback={planningData.setFeedback}
                                    onOpenNotifyModal={(opts) => setNotifyModalOpts(opts)}
                                    onOpenEvent={handleOpenEventById}
                                    onInspectExplorer={(target) => setDrawerTarget(target)}
                                    onOpenConflictResolver={(signupId) =>
                                        setConflictModalState({ open: true, focusSignupId: signupId ?? null })
                                    }
                                />
                            </ModuleErrorBoundary>
                        ) : (
                            <ModuleErrorBoundary moduleName="Availability & Date Grid">
                                <StageMatrixView
                                    level={planningLevels.join(',')}
                                    levels={planningLevels}
                                    transport={planningTransport}
                                    rootUrl={config.root_url}
                                    nonce={config.nonce}
                                    units={units}
                                    cohorts={planningData.cohorts}
                                    practiceEvents={planningData.practiceEvents}
                                    qualifierEvents={planningData.qualifierEvents}
                                    practiceExplorers={planningData.practiceExplorers}
                                    qualifierExplorers={planningData.qualifierExplorers}
                                    onRefreshAll={planningData.fetchAllData}
                                    onFeedback={planningData.setFeedback}
                                    onOpenEvent={handleOpenEventById}
                                />
                            </ModuleErrorBoundary>
                        )}

                        {autoProposeOpen && (
                            <ModuleErrorBoundary moduleName="Auto-Propose Teams">
                                <AutoProposeTeamsModal
                                    isOpen={true}
                                    onClose={() => setAutoProposeOpen(false)}
                                    level={planningLevels[0] ?? 'silver'}
                                    levels={planningLevels}
                                    transport={planningTransport}
                                    rootUrl={config.root_url}
                                    nonce={config.nonce}
                                    onRefreshAll={planningData.fetchAllData}
                                    onFeedback={planningData.setFeedback}
                                />
                            </ModuleErrorBoundary>
                        )}

                        {conflictModalState.open && (
                            <ModuleErrorBoundary moduleName="Date Conflict Resolver">
                                <DateConflictResolverModal
                                    isOpen={true}
                                    onClose={() => setConflictModalState({ open: false, focusSignupId: null })}
                                    levels={planningLevels}
                                    transport={planningTransport}
                                    rootUrl={config.root_url}
                                    nonce={config.nonce}
                                    focusSignupId={conflictModalState.focusSignupId}
                                    onResolved={planningData.fetchAllData}
                                    onFeedback={planningData.setFeedback}
                                />
                            </ModuleErrorBoundary>
                        )}

                        {resyncQualifiersOpen && (
                            <ModuleErrorBoundary moduleName="Sync Qualifiers to Practice">
                                <ResyncQualifierModal
                                    isOpen={true}
                                    onClose={() => setResyncQualifiersOpen(false)}
                                    cohorts={planningData.cohorts}
                                    qualifierExplorers={planningData.qualifierExplorers}
                                    rootUrl={config.root_url}
                                    nonce={config.nonce}
                                    onSynced={planningData.fetchAllData}
                                    onFeedback={planningData.setFeedback}
                                />
                            </ModuleErrorBoundary>
                        )}

                        {notifyModalOpts && (
                            <ModuleErrorBoundary moduleName="Place Offer Notifications">
                                <ManualNotifyModal
                                    isOpen={true}
                                    onClose={() => setNotifyModalOpts(null)}
                                    initialScope={notifyModalOpts.scope}
                                    cohortId={notifyModalOpts.cohortId ?? null}
                                    cohortName={notifyModalOpts.cohortName ?? null}
                                    dofeLevel={notifyModalOpts.level ?? planningLevels.join(',')}
                                    transportMode={toCohortTransportMode(notifyModalOpts.transport ?? planningTransport)}
                                    onInspectExplorer={(target) => setDrawerTarget(target)}
                                    onDispatched={(res) => {
                                        const count = typeof res?.dispatched_count === 'number' ? res.dispatched_count : undefined;
                                        planningData.setFeedback({
                                            ok: true,
                                            msg: count !== undefined
                                                ? `Dispatched ${count} Place Offer email${count === 1 ? '' : 's'}.`
                                                : 'Place Offer emails dispatched.',
                                        });
                                        planningData.fetchAllData();
                                    }}
                                />
                            </ModuleErrorBoundary>
                        )}

                        <Explorer360Drawer
                            isOpen={drawerTarget !== null}
                            scoutId={drawerTarget?.scoutId && drawerTarget.scoutId > 0 ? drawerTarget.scoutId : undefined}
                            signupType={drawerTarget?.signupId ? 'expedition' : undefined}
                            signupId={drawerTarget?.signupId}
                            rootUrl={config.root_url}
                            nonce={config.nonce}
                            initialTab="teams"
                            onClose={() => setDrawerTarget(null)}
                            onUpdated={planningData.fetchAllData}
                        />
                    </div>
                )}
                {activeTab === 'readiness' && (
                    <ModuleErrorBoundary moduleName="Teams & Readiness">
                        <TeamsReadinessView
                            onOpenEvent={handleOpenEventById}
                            onOpenTeamBuilder={handleOpenTeamBuilder}
                        />
                    </ModuleErrorBoundary>
                )}
            </div>
        </div>
    );
};

export default ExpeditionBoard;
