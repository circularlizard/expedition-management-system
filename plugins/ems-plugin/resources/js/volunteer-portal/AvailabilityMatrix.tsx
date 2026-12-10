import React, { useMemo, useState } from 'react';
import type {
    VolunteerAttendanceScope,
    VolunteerAvailabilityEntryDTO,
    VolunteerAvailabilityStatus,
    VolunteerPortalEventDTO,
} from '@seee/contracts';

import { formatExpeditionDateRange, getExpeditionDays } from './dateUtils';

export interface AvailabilityMatrixProps {
    events: VolunteerPortalEventDTO[];
    availabilityByEventId: Record<number, VolunteerAvailabilityEntryDTO>;
    onChangeEntry: (eventId: number, entry: VolunteerAvailabilityEntryDTO) => void;
    onBulkMarkRemainingNo: (visibleEventIds: number[]) => void;
}

const STAGE_OPTIONS = ['training', 'practice', 'qualifier'];

function normalizeStage(stage: string): string {
    return stage.trim().toLowerCase();
}

function formatStageLabel(stage: string): string {
    const normalized = normalizeStage(stage);
    if (!normalized) return '';
    return normalized.charAt(0).toUpperCase() + normalized.slice(1);
}

export const AvailabilityMatrix: React.FC<AvailabilityMatrixProps> = ({
    events,
    availabilityByEventId,
    onChangeEntry,
    onBulkMarkRemainingNo,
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
            if (ev.awardLevel) set.add(ev.awardLevel);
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
            if (awardFilter !== 'all' && ev.awardLevel !== awardFilter) {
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
                        const expeditionDays = getExpeditionDays(ev.startDate, ev.endDate);
                        const selectedDays = entry?.partialDays || [];

                        return (
                            <article
                                key={ev.id}
                                className={`ems-vp-event-row${status ? ` is-${status}` : ''}`}
                                data-event-id={ev.id}
                            >
                                <div className="ems-vp-event-info">
                                    {formattedDates && (
                                        <div className="ems-vp-event-date-lead">
                                            {formattedDates}
                                        </div>
                                    )}
                                    <div className="ems-vp-event-header">
                                        {ev.code && <span className="ems-vp-badge ems-vp-badge-code">{ev.code}</span>}
                                        {ev.stage && (
                                            <span className="ems-vp-badge ems-vp-badge-stage">
                                                {formatStageLabel(ev.stage)}
                                            </span>
                                        )}
                                        {ev.awardLevel && (
                                            <span className="ems-vp-badge">{ev.awardLevel}</span>
                                        )}
                                        {ev.transportMode && (
                                            <span className="ems-vp-badge">{ev.transportMode}</span>
                                        )}
                                    </div>
                                    <h3 className="ems-vp-event-title">{ev.title}</h3>
                                    {ev.location && (
                                        <div className="ems-vp-event-meta">
                                            <span>{ev.location}</span>
                                        </div>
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
                                                    Full
                                                </button>
                                                <button
                                                    type="button"
                                                    aria-pressed={scope === 'partial'}
                                                    className={`ems-vp-scope-btn${
                                                        scope === 'partial' ? ' is-active' : ''
                                                    }`}
                                                    onClick={() => handleScopeChange(ev.id, 'partial')}
                                                >
                                                    Partial
                                                </button>
                                            </div>

                                            {scope === 'partial' && (
                                                <div className="ems-vp-partial-panel">
                                                    {expeditionDays.length > 0 && (
                                                        <fieldset className="ems-vp-partial-days">
                                                            <legend className="ems-vp-label">
                                                                Available days
                                                            </legend>
                                                            <div className="ems-vp-partial-days-list">
                                                                {expeditionDays.map((day) => (
                                                                    <label
                                                                        key={day.date}
                                                                        className="ems-vp-day-chip"
                                                                    >
                                                                        <input
                                                                            type="checkbox"
                                                                            checked={selectedDays.includes(
                                                                                day.date
                                                                            )}
                                                                            onChange={() =>
                                                                                handleTogglePartialDay(
                                                                                    ev.id,
                                                                                    day.date
                                                                                )
                                                                            }
                                                                        />
                                                                        <span>{day.label}</span>
                                                                    </label>
                                                                ))}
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
                                                                handleNotesChange(
                                                                    ev.id,
                                                                    e.target.value
                                                                )
                                                            }
                                                            className="ems-vp-textarea"
                                                            placeholder="e.g. Arrival/departure times, daytime only, no overnight"
                                                        />
                                                    </div>
                                                </div>
                                            )}
                                        </div>
                                    )}
                                </div>
                            </article>
                        );
                    })}
                </div>
            )}
        </section>
    );
};
