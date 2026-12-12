import React, { useMemo, useState } from 'react';
import type {
    VolunteerAttendanceScope,
    VolunteerAvailabilityEntryDTO,
    VolunteerAvailabilityStatus,
    VolunteerPortalEventDTO,
} from '@seee/contracts';

import {
    filterVolunteerEvents,
    formatAwardLevel,
    formatExpeditionDateRange,
    formatExpeditionDateTimeRange,
    formatStageLabel,
    getAwardKey,
    getExpeditionPartialSlots,
    getStageKey,
    isTrainingEvent,
    matchesEventScope,
    normalizeScopeSlug,
    sortEventsChronologically,
} from './dateUtils';

export type EventLimitField = 'maxPracticeEvents' | 'maxQualifierEvents' | 'maxTotalEvents';

export interface AvailabilityMatrixProps {
    events: VolunteerPortalEventDTO[];
    availabilityByEventId: Record<number, VolunteerAvailabilityEntryDTO>;
    onChangeEntry: (eventId: number, entry: VolunteerAvailabilityEntryDTO) => void;
    onBulkMarkRemainingNo: (visibleEventIds: number[]) => void;
    pluginUrl?: string;
    partialErrorsByEventId?: Record<number, string>;
    maxPracticeEvents?: string;
    maxQualifierEvents?: string;
    maxTotalEvents?: string;
    eventLimitErrors?: Partial<Record<EventLimitField, string>>;
    onChangeEventLimit?: (field: EventLimitField, value: string) => void;
    stageFilter?: string;
    transportFilter?: string;
    awardFilter?: string;
    onChangeStageFilter?: (value: string) => void;
    onChangeTransportFilter?: (value: string) => void;
    onChangeAwardFilter?: (value: string) => void;
    activeScope?: string;
    onResetScope?: () => void;
    expeditionsStep?: number;
    trainingStep?: number;
}

const STAGE_OPTIONS = ['training', 'practice', 'qualifier'];

function getAvailabilitySummary(
    sectionEvents: VolunteerPortalEventDTO[],
    availabilityByEventId: Record<number, VolunteerAvailabilityEntryDTO>,
    nounSingular: string,
    nounPlural: string
): string {
    let yesCount = 0;
    let ifNeededCount = 0;
    let noCount = 0;
    let partialCount = 0;

    sectionEvents.forEach((ev) => {
        const entry = availabilityByEventId[ev.id];
        if (!entry) return;
        if (entry.status === 'yes') {
            yesCount += 1;
            if (entry.attendanceScope === 'partial') partialCount += 1;
        } else if (entry.status === 'if_needed') {
            ifNeededCount += 1;
            if (entry.attendanceScope === 'partial') partialCount += 1;
        } else if (entry.status === 'no') {
            noCount += 1;
        }
    });

    const total = sectionEvents.length;
    const noun = total === 1 ? nounSingular : nounPlural;
    if (yesCount === 0 && ifNeededCount === 0 && noCount === 0) {
        return `No availability selected yet · ${total} ${noun}`;
    }

    const parts: string[] = [];
    if (yesCount > 0) parts.push(`${yesCount} Yes`);
    if (ifNeededCount > 0) parts.push(`${ifNeededCount} If Needed`);
    if (partialCount > 0) parts.push(`${partialCount} Some of it`);
    if (noCount > 0) parts.push(`${noCount} No`);
    parts.push(`${total} total`);
    return parts.join(' · ');
}

export const AvailabilityMatrix: React.FC<AvailabilityMatrixProps> = ({
    events,
    availabilityByEventId,
    onChangeEntry,
    onBulkMarkRemainingNo,
    pluginUrl = '',
    partialErrorsByEventId = {},
    maxPracticeEvents = '',
    maxQualifierEvents = '',
    maxTotalEvents = '',
    eventLimitErrors = {},
    onChangeEventLimit,
    stageFilter: controlledStageFilter,
    transportFilter: controlledTransportFilter,
    awardFilter: controlledAwardFilter,
    onChangeStageFilter,
    onChangeTransportFilter,
    onChangeAwardFilter,
    activeScope = '',
    onResetScope,
    expeditionsStep = 1,
    trainingStep = 2,
}) => {
    const [localStageFilter, setLocalStageFilter] = useState<string>('all');
    const [localTransportFilter, setLocalTransportFilter] = useState<string>('all');
    const [localAwardFilter, setLocalAwardFilter] = useState<string>('all');
    const [expeditionsExpanded, setExpeditionsExpanded] = useState<boolean>(true);
    const [trainingExpanded, setTrainingExpanded] = useState<boolean>(true);

    const stageFilter = controlledStageFilter ?? localStageFilter;
    const transportFilter = controlledTransportFilter ?? localTransportFilter;
    const awardFilter = controlledAwardFilter ?? localAwardFilter;

    const setStageFilter = onChangeStageFilter ?? setLocalStageFilter;
    const setTransportFilter = onChangeTransportFilter ?? setLocalTransportFilter;
    const setAwardFilter = onChangeAwardFilter ?? setLocalAwardFilter;

    const normalizedActiveScope = normalizeScopeSlug(activeScope);
    const displayScopeLabel = activeScope.trim();

    const scopedEvents = useMemo(() => {
        if (!normalizedActiveScope) return events;
        return events.filter((ev) => matchesEventScope(ev, normalizedActiveScope));
    }, [events, normalizedActiveScope]);

    const transportOptions = useMemo(() => {
        const set = new Set<string>();
        scopedEvents.forEach((ev) => {
            if (ev.transportMode) set.add(ev.transportMode);
        });
        return Array.from(set).sort();
    }, [scopedEvents]);

    const awardOptions = useMemo(() => {
        const set = new Set<string>();
        scopedEvents.forEach((ev) => {
            const formatted = formatAwardLevel(ev.awardLevel);
            if (formatted) set.add(formatted);
        });
        return Array.from(set).sort();
    }, [scopedEvents]);

    const visibleEvents = useMemo(() => {
        return filterVolunteerEvents(events, {
            stageFilter,
            transportFilter,
            awardFilter,
            scopeFilter: normalizedActiveScope,
        });
    }, [events, stageFilter, transportFilter, awardFilter, normalizedActiveScope]);

    const handleStatusChange = (eventId: number, status: VolunteerAvailabilityStatus) => {
        const existing = availabilityByEventId[eventId];
        if (status === 'no') {
            onChangeEntry(eventId, {
                expeditionPostId: eventId,
                status: 'no',
                attendanceScope: 'full',
                partialDays: [],
                partialNights: [],
                partialOvernight: '',
                partialNotes: '',
            });
            return;
        }

        const keepPartial = existing?.attendanceScope === 'partial';
        onChangeEntry(eventId, {
            expeditionPostId: eventId,
            status,
            attendanceScope: existing?.attendanceScope || 'full',
            partialDays: keepPartial ? existing?.partialDays || [] : [],
            partialNights: keepPartial ? existing?.partialNights || [] : [],
            partialOvernight: keepPartial ? existing?.partialOvernight || '' : '',
            partialNotes: keepPartial ? existing?.partialNotes || '' : '',
        });
    };

    const handleScopeChange = (eventId: number, scope: VolunteerAttendanceScope) => {
        const existing = availabilityByEventId[eventId];
        if (!existing || existing.status === 'no') return;
        onChangeEntry(eventId, {
            expeditionPostId: eventId,
            status: existing.status,
            attendanceScope: scope,
            partialDays: scope === 'partial' ? existing.partialDays || [] : [],
            partialNights: scope === 'partial' ? existing.partialNights || [] : [],
            partialOvernight: scope === 'partial' ? existing.partialOvernight || '' : '',
            partialNotes: scope === 'partial' ? existing.partialNotes || '' : '',
        });
    };

    const handleTogglePartialDay = (eventId: number, date: string) => {
        const existing = availabilityByEventId[eventId];
        if (!existing || existing.status === 'no') return;
        const currentDays = existing.partialDays || [];
        const nextDays = currentDays.includes(date)
            ? currentDays.filter((d) => d !== date)
            : [...currentDays, date];
        onChangeEntry(eventId, {
            expeditionPostId: eventId,
            status: existing.status,
            attendanceScope: 'partial',
            partialDays: nextDays,
            partialNights: existing.partialNights || [],
            partialOvernight: '',
            partialNotes: existing.partialNotes || '',
        });
    };

    const handleTogglePartialNight = (eventId: number, date: string) => {
        const existing = availabilityByEventId[eventId];
        if (!existing || existing.status === 'no') return;
        const currentNights = existing.partialNights || [];
        const nextNights = currentNights.includes(date)
            ? currentNights.filter((d) => d !== date)
            : [...currentNights, date];
        onChangeEntry(eventId, {
            expeditionPostId: eventId,
            status: existing.status,
            attendanceScope: 'partial',
            partialDays: existing.partialDays || [],
            partialNights: nextNights,
            partialOvernight: '',
            partialNotes: existing.partialNotes || '',
        });
    };

    const handleNotesChange = (eventId: number, notes: string) => {
        const existing = availabilityByEventId[eventId];
        if (!existing || existing.status === 'no') return;
        onChangeEntry(eventId, {
            expeditionPostId: eventId,
            status: existing.status,
            attendanceScope: 'partial',
            partialDays: existing.partialDays || [],
            partialNights: existing.partialNights || [],
            partialOvernight: '',
            partialNotes: notes,
        });
    };

    const expeditionEvents = useMemo(
        () => sortEventsChronologically(visibleEvents.filter((ev) => !isTrainingEvent(ev.stage))),
        [visibleEvents]
    );

    const trainingEvents = useMemo(
        () => sortEventsChronologically(visibleEvents.filter((ev) => isTrainingEvent(ev.stage))),
        [visibleEvents]
    );

    const renderEventRow = (ev: VolunteerPortalEventDTO) => {
        const entry = availabilityByEventId[ev.id];
        const status = entry?.status;
        const scope = entry?.attendanceScope || 'full';
        const isAvailable = status === 'yes' || status === 'if_needed';
        const formattedDates = formatExpeditionDateRange(ev.startDate, ev.endDate);
        const dateTimeRange = formatExpeditionDateTimeRange(
            ev.startDate,
            ev.startTime,
            ev.endDate,
            ev.endTime
        );
        const displayLocation = (ev.generalLocation || ev.location || '').trim();
        const partialSlots = getExpeditionPartialSlots(ev.startDate, ev.endDate);
        const selectedDays = entry?.partialDays || [];
        const selectedNights = entry?.partialNights || [];
        const awardKey = getAwardKey(ev.awardLevel);
        const awardLabel = formatAwardLevel(ev.awardLevel);
        const stageKey = getStageKey(ev.stage);
        const stageLabel = formatStageLabel(ev.stage);
        const cleanPluginUrl = pluginUrl ? pluginUrl.replace(/\/+$/, '') + '/' : '';
        const hasAwardLogo =
            cleanPluginUrl !== '' &&
            (awardKey === 'bronze' || awardKey === 'silver' || awardKey === 'gold');

        return (
            <article
                key={ev.id}
                className={`ems-vp-event-row${status ? ` is-${status}` : ''}${
                    stageKey !== 'default' ? ` ems-vp-stage--${stageKey}` : ''
                }`}
                                data-event-id={ev.id}
                            >
                                <div className={`ems-vp-event-date-panel ems-vp-award--${awardKey}`}>
                                    <div className="ems-vp-award-header">
                                        {hasAwardLogo && (
                                            <img
                                                src={`${cleanPluginUrl}assets/images/dofe_logo_${awardKey}.png`}
                                                alt={`${awardLabel} Award Logo`}
                                                className="ems-vp-award-logo"
                                            />
                                        )}
                                        {awardLabel && (
                                            <span className={`ems-vp-award-pill ems-vp-award-pill--${awardKey}`}>
                                                {awardLabel}
                                            </span>
                                        )}
                                    </div>
                                    {formattedDates && (
                                        <strong className="ems-vp-event-date-range">
                                            {formattedDates}
                                        </strong>
                                    )}
                                </div>

                                <div className="ems-vp-event-main">
                                    <div className="ems-vp-event-info">
                                        <div className="ems-vp-event-header">
                                            {stageLabel && (
                                                <span
                                                    className={`ems-vp-badge ems-vp-badge-stage ems-vp-badge-stage--${stageKey}`}
                                                >
                                                    {stageLabel}
                                                </span>
                                            )}
                                            {ev.code && (
                                                <span className="ems-vp-badge ems-vp-badge-code">
                                                    {ev.code}
                                                </span>
                                            )}
                                            {ev.transportMode && (
                                                <span className="ems-vp-badge">
                                                    {ev.transportMode}
                                                </span>
                                            )}
                                        </div>
                                        <h3 className="ems-vp-event-title">{ev.title}</h3>
                                        {(displayLocation || dateTimeRange) && (
                                            <div className="ems-vp-event-meta">
                                                {displayLocation && (
                                                    <span className="ems-vp-event-location">
                                                        {displayLocation}
                                                    </span>
                                                )}
                                                {dateTimeRange && (
                                                    <span className="ems-vp-event-datetime">
                                                        {dateTimeRange}
                                                    </span>
                                                )}
                                            </div>
                                        )}
                                        {ev.details && (
                                            <p className="ems-vp-event-description">{ev.details}</p>
                                        )}
                                    </div>

                                    <div className="ems-vp-event-controls">
                                        <div
                                            className="ems-vp-toggle-group"
                                            role="group"
                                            aria-label={`Availability for ${ev.title}`}
                                        >
                                            {(
                                                [
                                                    { value: 'yes', label: 'Yes' },
                                                    { value: 'no', label: 'No' },
                                                    { value: 'if_needed', label: 'If Needed' },
                                                ] as Array<{ value: VolunteerAvailabilityStatus; label: string }>
                                            ).map((opt) => (
                                                <button
                                                    key={opt.value}
                                                    type="button"
                                                    aria-pressed={status === opt.value}
                                                    className={`ems-vp-toggle-btn${
                                                        status === opt.value ? ` is-active is-${opt.value}` : ''
                                                    }`}
                                                    onClick={() => handleStatusChange(ev.id, opt.value)}
                                                >
                                                    {opt.label}
                                                </button>
                                            ))}
                                        </div>

                                        {isAvailable && (
                                            <div className="ems-vp-scope-controls">
                                                <div
                                                    className="ems-vp-scope-group"
                                                    role="group"
                                                    aria-label={`Attendance scope for ${ev.title}`}
                                                >
                                                    <button
                                                        type="button"
                                                        aria-pressed={scope === 'full'}
                                                        className={`ems-vp-scope-btn${
                                                            scope === 'full' ? ' is-active' : ''
                                                        }`}
                                                        onClick={() => handleScopeChange(ev.id, 'full')}
                                                    >
                                                        Entire event
                                                    </button>
                                                    <button
                                                        type="button"
                                                        aria-pressed={scope === 'partial'}
                                                        className={`ems-vp-scope-btn${
                                                            scope === 'partial' ? ' is-active' : ''
                                                        }`}
                                                        onClick={() => handleScopeChange(ev.id, 'partial')}
                                                    >
                                                        Some of it
                                                    </button>
                                                </div>
                                            </div>
                                        )}
                                    </div>

                                    {isAvailable && scope === 'partial' && (
                                        <div className="ems-vp-partial-panel">
                                            {partialSlots.length > 0 && (
                                                <fieldset className="ems-vp-partial-days">
                                                    <legend className="ems-vp-label">
                                                        Available days &amp; overnights
                                                    </legend>
                                                    <div className="ems-vp-partial-days-list">
                                                        {partialSlots.map((slot) => {
                                                            const isChecked =
                                                                slot.kind === 'day'
                                                                    ? selectedDays.includes(
                                                                          slot.date
                                                                      )
                                                                    : selectedNights.includes(
                                                                          slot.date
                                                                      );
                                                            return (
                                                                <label
                                                                    key={`${slot.kind}-${slot.date}`}
                                                                    className={`ems-vp-day-chip${
                                                                        slot.kind === 'night'
                                                                            ? ' is-overnight'
                                                                            : ''
                                                                    }${isChecked ? ' is-checked' : ''}`}
                                                                >
                                                                    <input
                                                                        type="checkbox"
                                                                        checked={isChecked}
                                                                        onChange={() =>
                                                                            slot.kind === 'day'
                                                                                ? handleTogglePartialDay(
                                                                                      ev.id,
                                                                                      slot.date
                                                                                  )
                                                                                : handleTogglePartialNight(
                                                                                      ev.id,
                                                                                      slot.date
                                                                                  )
                                                                        }
                                                                    />
                                                                    <span>{slot.label}</span>
                                                                </label>
                                                            );
                                                        })}
                                                    </div>
                                                </fieldset>
                                            )}

                                            <div className="ems-vp-partial-notes">
                                                <label
                                                    htmlFor={`ems-vp-partial-${ev.id}`}
                                                    className="ems-vp-label"
                                                >
                                                    Additional notes (optional)
                                                </label>
                                                <textarea
                                                    id={`ems-vp-partial-${ev.id}`}
                                                    rows={2}
                                                    value={entry?.partialNotes || ''}
                                                    onChange={(e) =>
                                                        handleNotesChange(ev.id, e.target.value)
                                                    }
                                                    className="ems-vp-textarea"
                                                    placeholder="e.g. Arrival/departure times or specific caveats"
                                                />
                                            </div>

                                            {partialErrorsByEventId[ev.id] && (
                                                <p className="ems-vp-inline-error" role="alert">
                                                    {partialErrorsByEventId[ev.id]}
                                                </p>
                                            )}
                                        </div>
                                    )}
                                </div>
            </article>
        );
    };

    const expeditionsSummary = getAvailabilitySummary(
        expeditionEvents,
        availabilityByEventId,
        'expedition',
        'expeditions'
    );
    const trainingSummary = getAvailabilitySummary(
        trainingEvents,
        availabilityByEventId,
        'training event',
        'training events'
    );

    return (
        <div className="ems-vp-availability-groups">
            {normalizedActiveScope && (
                <div className="ems-vp-scope-banner" role="status">
                    <span className="ems-vp-scope-label">
                        Filtered to: <strong>{displayScopeLabel}</strong>
                    </span>
                    {onResetScope && (
                        <button
                            type="button"
                            className="ems-vp-btn ems-vp-btn-secondary ems-vp-scope-reset-btn"
                            onClick={onResetScope}
                        >
                            Show all events
                        </button>
                    )}
                </div>
            )}

            <div className="ems-vp-filters-panel" role="region" aria-label="Filter events">
                <div className="ems-vp-filters">
                    <div className="ems-vp-filter-group">
                        <label htmlFor="ems-vp-filter-stage" className="ems-vp-label">
                            Stage
                        </label>
                        <select
                            id="ems-vp-filter-stage"
                            value={stageFilter}
                            onChange={(e) => setStageFilter(e.target.value)}
                            className="ems-vp-select"
                        >
                            <option value="all">All Stages</option>
                            {STAGE_OPTIONS.map((stage) => (
                                <option key={stage} value={stage}>
                                    {formatStageLabel(stage)}
                                </option>
                            ))}
                        </select>
                    </div>

                    <div className="ems-vp-filter-group">
                        <label htmlFor="ems-vp-filter-transport" className="ems-vp-label">
                            Transport Mode
                        </label>
                        <select
                            id="ems-vp-filter-transport"
                            value={transportFilter}
                            onChange={(e) => setTransportFilter(e.target.value)}
                            className="ems-vp-select"
                        >
                            <option value="all">All Transport</option>
                            {transportOptions.map((mode) => (
                                <option key={mode} value={mode}>
                                    {mode}
                                </option>
                            ))}
                        </select>
                    </div>

                    <div className="ems-vp-filter-group">
                        <label htmlFor="ems-vp-filter-award" className="ems-vp-label">
                            Award Level
                        </label>
                        <select
                            id="ems-vp-filter-award"
                            value={awardFilter}
                            onChange={(e) => setAwardFilter(e.target.value)}
                            className="ems-vp-select"
                        >
                            <option value="all">All Levels</option>
                            {awardOptions.map((level) => (
                                <option key={level} value={level}>
                                    {level}
                                </option>
                            ))}
                        </select>
                    </div>

                    <div className="ems-vp-filter-actions">
                        <button
                            type="button"
                            className="ems-vp-btn ems-vp-btn-secondary"
                            onClick={() => onBulkMarkRemainingNo(visibleEvents.map((ev) => ev.id))}
                            disabled={visibleEvents.length === 0}
                        >
                            Mark remaining visible as No
                        </button>
                    </div>
                </div>
            </div>

            {visibleEvents.length === 0 && (
                <div className="ems-vp-section">
                    <p className="ems-vp-empty">No upcoming expeditions match your selected filters.</p>
                </div>
            )}

            {expeditionEvents.length > 0 && (
                <section
                    id="ems-vp-expeditions-section"
                    className="ems-vp-section"
                    aria-labelledby="ems-vp-expeditions-heading"
                >
                    <div className="ems-vp-collapsible-header">
                        <div>
                            <h2 id="ems-vp-expeditions-heading" className="ems-vp-section-title">
                                {expeditionsStep}. Expeditions
                            </h2>
                            <p className="ems-vp-section-help">
                                Practice and Qualifier weekends in chronological order.
                            </p>
                            {!expeditionsExpanded && (
                                <p className="ems-vp-collapsed-summary">{expeditionsSummary}</p>
                            )}
                        </div>
                        <button
                            type="button"
                            className="ems-vp-btn ems-vp-btn-secondary ems-vp-collapse-btn"
                            aria-expanded={expeditionsExpanded}
                            aria-controls="ems-vp-expeditions-body"
                            onClick={() => setExpeditionsExpanded((prev) => !prev)}
                        >
                            {expeditionsExpanded ? 'Hide expeditions' : 'Show expeditions'}
                        </button>
                    </div>

                    {expeditionsExpanded && (
                        <div id="ems-vp-expeditions-body" className="ems-vp-section-body">
                            <div className="ems-vp-matrix-list">
                                {expeditionEvents.map(renderEventRow)}
                            </div>

                            {onChangeEventLimit && (
                                <div className="ems-vp-limits-panel">
                                    <h3 className="ems-vp-subsection-title">
                                        Optional Event Limit Preferences
                                    </h3>
                                    <p className="ems-vp-section-help">
                                        If you are available for multiple weekends, let us know the maximum number
                                        of Practice, Qualifier, or Total events you would like to be allocated to.
                                    </p>
                                    <div className="ems-vp-limits-grid">
                                        {(
                                            [
                                                {
                                                    field: 'maxPracticeEvents',
                                                    id: 'ems-vp-max-practice',
                                                    label: 'Max Practice events',
                                                    value: maxPracticeEvents,
                                                },
                                                {
                                                    field: 'maxQualifierEvents',
                                                    id: 'ems-vp-max-qualifier',
                                                    label: 'Max Qualifier events',
                                                    value: maxQualifierEvents,
                                                },
                                                {
                                                    field: 'maxTotalEvents',
                                                    id: 'ems-vp-max-total',
                                                    label: 'Max Total events overall',
                                                    value: maxTotalEvents,
                                                },
                                            ] as Array<{
                                                field: EventLimitField;
                                                id: string;
                                                label: string;
                                                value: string;
                                            }>
                                        ).map((limit) => {
                                            const fieldError = eventLimitErrors[limit.field];
                                            const errorId = `${limit.id}-error`;
                                            return (
                                                <div key={limit.field} className="ems-vp-field">
                                                    <label htmlFor={limit.id} className="ems-vp-label">
                                                        {limit.label}
                                                    </label>
                                                    <input
                                                        id={limit.id}
                                                        type="text"
                                                        inputMode="numeric"
                                                        pattern="[0-9]*"
                                                        placeholder="No limit"
                                                        value={limit.value}
                                                        aria-invalid={Boolean(fieldError)}
                                                        aria-describedby={fieldError ? errorId : undefined}
                                                        onKeyDown={(e) => {
                                                            if (
                                                                e.key === 'e' ||
                                                                e.key === 'E' ||
                                                                e.key === '+' ||
                                                                e.key === '-' ||
                                                                e.key === '.'
                                                            ) {
                                                                e.preventDefault();
                                                            }
                                                        }}
                                                        onChange={(e) =>
                                                            onChangeEventLimit(limit.field, e.target.value)
                                                        }
                                                        className={`ems-vp-input${
                                                            fieldError ? ' is-invalid' : ''
                                                        }`}
                                                    />
                                                    {fieldError && (
                                                        <p
                                                            id={errorId}
                                                            className="ems-vp-inline-error"
                                                            role="alert"
                                                        >
                                                            {fieldError}
                                                        </p>
                                                    )}
                                                </div>
                                            );
                                        })}
                                    </div>
                                </div>
                            )}
                        </div>
                    )}
                </section>
            )}

            {trainingEvents.length > 0 && (
                <section
                    id="ems-vp-training-section"
                    className="ems-vp-section"
                    aria-labelledby="ems-vp-training-heading"
                >
                    <div className="ems-vp-collapsible-header">
                        <div>
                            <h2 id="ems-vp-training-heading" className="ems-vp-section-title">
                                {trainingStep}. Training
                            </h2>
                            <p className="ems-vp-section-help">
                                Training weekends and preparation sessions in chronological order.
                            </p>
                            {!trainingExpanded && (
                                <p className="ems-vp-collapsed-summary">{trainingSummary}</p>
                            )}
                        </div>
                        <button
                            type="button"
                            className="ems-vp-btn ems-vp-btn-secondary ems-vp-collapse-btn"
                            aria-expanded={trainingExpanded}
                            aria-controls="ems-vp-training-body"
                            onClick={() => setTrainingExpanded((prev) => !prev)}
                        >
                            {trainingExpanded ? 'Hide training' : 'Show training'}
                        </button>
                    </div>

                    {trainingExpanded && (
                        <div id="ems-vp-training-body" className="ems-vp-section-body ems-vp-matrix-list">
                            {trainingEvents.map(renderEventRow)}
                        </div>
                    )}
                </section>
            )}

        </div>
    );
};
