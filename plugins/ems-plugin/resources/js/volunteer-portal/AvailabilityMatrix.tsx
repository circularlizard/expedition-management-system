import React, { useMemo, useState } from 'react';
import type {
    VolunteerAttendanceScope,
    VolunteerAvailabilityEntryDTO,
    VolunteerAvailabilityStatus,
    VolunteerPortalEventDTO,
} from '@seee/contracts';

import {
    formatAwardLevel,
    formatExpeditionDateRange,
    formatExpeditionDateTimeRange,
    formatStageLabel,
    getAwardKey,
    getExpeditionPartialSlots,
    getStageKey,
    normalizeStage,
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
}

const STAGE_OPTIONS = ['training', 'practice', 'qualifier'];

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
}) => {
    const [stageFilter, setStageFilter] = useState<string>('all');
    const [transportFilter, setTransportFilter] = useState<string>('all');
    const [awardFilter, setAwardFilter] = useState<string>('all');

    const transportOptions = useMemo(() => {
        const set = new Set<string>();
        events.forEach((ev) => {
            if (ev.transportMode) set.add(ev.transportMode);
        });
        return Array.from(set).sort();
    }, [events]);

    const awardOptions = useMemo(() => {
        const set = new Set<string>();
        events.forEach((ev) => {
            const formatted = formatAwardLevel(ev.awardLevel);
            if (formatted) set.add(formatted);
        });
        return Array.from(set).sort();
    }, [events]);

    const visibleEvents = useMemo(() => {
        return events.filter((ev) => {
            const st = normalizeStage(ev.stage);
            if (stageFilter !== 'all' && st !== stageFilter) {
                return false;
            }
            if (transportFilter !== 'all' && ev.transportMode !== transportFilter) {
                return false;
            }
            if (awardFilter !== 'all' && formatAwardLevel(ev.awardLevel) !== awardFilter) {
                return false;
            }
            return true;
        });
    }, [events, stageFilter, transportFilter, awardFilter]);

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

    return (
        <section className="ems-vp-section" aria-labelledby="ems-vp-matrix-heading">
            <h2 id="ems-vp-matrix-heading" className="ems-vp-section-title">
                1. Expedition Availability
            </h2>
            <p className="ems-vp-section-help">
                Let us know which upcoming Training, Practice, and Qualifier expeditions you can support.
            </p>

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

            {visibleEvents.length === 0 ? (
                <p className="ems-vp-empty">No upcoming expeditions match your selected filters.</p>
            ) : (
                <div className="ems-vp-matrix-list">
                    {visibleEvents.map((ev) => {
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
                    })}
                </div>
            )}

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
        </section>
    );
};
