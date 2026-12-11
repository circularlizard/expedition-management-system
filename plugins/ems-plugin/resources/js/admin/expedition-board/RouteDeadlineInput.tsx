import React, { useState, useEffect } from 'react';

const MS_PER_DAY = 24 * 60 * 60 * 1000;

function parseIsoDateUtc(dateStr?: string): number | null {
    if (!dateStr) return null;
    const match = dateStr.trim().match(/^(\d{4})-(\d{2})-(\d{2})$/);
    if (!match) return null;
    const year = Number(match[1]);
    const month = Number(match[2]);
    const day = Number(match[3]);
    const ms = Date.UTC(year, month - 1, day);
    const check = new Date(ms);
    if (
        check.getUTCFullYear() !== year ||
        check.getUTCMonth() !== month - 1 ||
        check.getUTCDate() !== day
    ) {
        return null;
    }
    return ms;
}

/**
 * Computes the non-negative number of days between deadlineDate and startDate.
 * Returns '' if either date is invalid or deadlineDate is after startDate.
 */
export function computeOffsetDays(startDate?: string, deadlineDate?: string): string {
    const startMs = parseIsoDateUtc(startDate);
    const deadlineMs = parseIsoDateUtc(deadlineDate);
    if (startMs === null || deadlineMs === null) return '';
    const diff = Math.round((startMs - deadlineMs) / MS_PER_DAY);
    return diff >= 0 ? String(diff) : '';
}

/**
 * Subtracts offsetDays from startDate in UTC and returns YYYY-MM-DD (or '' if invalid).
 */
export function computeDeadlineFromOffset(startDate?: string, offsetDays?: string): string {
    const startMs = parseIsoDateUtc(startDate);
    if (startMs === null || offsetDays === undefined || offsetDays.trim() === '') return '';
    const parsed = Number(offsetDays);
    if (!Number.isFinite(parsed) || parsed < 0) return '';
    const days = Math.floor(parsed);
    const target = new Date(startMs - days * MS_PER_DAY);
    return target.toISOString().slice(0, 10);
}

/**
 * Formats a route deadline date with its days-prior offset when startDate is available.
 */
export function formatRouteDeadlineWithOffset(
    deadlineDate: string | undefined,
    startDate: string | undefined,
    formatDateFn: (d?: string) => string
): string {
    if (!deadlineDate) return '—';
    const formatted = formatDateFn(deadlineDate);
    const offset = computeOffsetDays(startDate, deadlineDate);
    if (offset === '') return formatted;
    const n = Number(offset);
    return `${formatted} (${n} day${n === 1 ? '' : 's'} prior)`;
}

export function isRouteNotRequired(event?: {
    ems_route_not_required?: string | boolean;
    ems_type?: string;
    ems_route_deadline?: string;
}): boolean {
    if (!event) return false;
    const raw = event.ems_route_not_required;
    if (raw === true || raw === '1' || raw === 'true') return true;
    if (raw === false || raw === '0' || raw === 'false') return false;
    return event.ems_type === 'training' && !(event.ems_route_deadline || '').trim();
}

interface RouteDeadlineInputProps {
    startDate?: string;
    deadline: string;
    onChange: (nextDeadline: string) => void;
    noRouteRequired?: boolean;
    onToggleNoRouteRequired?: (nextNoRouteRequired: boolean) => void;
    className?: string;
}

/**
 * Dual input allowing a route deadline to be configured by concrete date or days prior to start,
 * with an optional toggle for route-exempt events.
 */
export const RouteDeadlineInput: React.FC<RouteDeadlineInputProps> = ({
    startDate,
    deadline,
    onChange,
    noRouteRequired = false,
    onToggleNoRouteRequired,
    className = '',
}) => {
    const [pendingOffset, setPendingOffset] = useState<string>('');

    useEffect(() => {
        if (startDate && pendingOffset !== '' && !deadline) {
            const computed = computeDeadlineFromOffset(startDate, pendingOffset);
            if (computed) {
                onChange(computed);
                setPendingOffset('');
            }
        }
    }, [startDate, pendingOffset, deadline, onChange]);

    const derivedOffset = startDate ? computeOffsetDays(startDate, deadline) : pendingOffset;

    const handleDateChange = (nextDate: string) => {
        setPendingOffset('');
        onChange(nextDate);
    };

    const handleOffsetChange = (rawOffset: string) => {
        if (rawOffset === '') {
            setPendingOffset('');
            onChange('');
            return;
        }
        const cleaned = rawOffset.replace(/[^\d]/g, '');
        if (!startDate) {
            setPendingOffset(cleaned);
            return;
        }
        const computed = computeDeadlineFromOffset(startDate, cleaned);
        onChange(computed);
    };

    return (
        <div className={`ems-form-group ${className}`.trim()}>
            <div className="ems-form-label">Route Deadline</div>
            {onToggleNoRouteRequired && (
                <label className="ems-checkbox-inline ems-route-deadline-exempt-toggle">
                    <input
                        type="checkbox"
                        checked={noRouteRequired}
                        onChange={(e) => onToggleNoRouteRequired(e.target.checked)}
                    />
                    <span>No route required / No route submission deadline</span>
                </label>
            )}
            {noRouteRequired ? (
                <div className="ems-meta-text ems-route-deadline-exempt-note">
                    No route or route submission deadline is required for this event.
                </div>
            ) : (
                <>
                    <div className="ems-route-deadline-row">
                        <input
                            type="date"
                            aria-label="Route Deadline Date"
                            value={deadline}
                            onChange={(e) => handleDateChange(e.target.value)}
                            className="ems-form-input ems-route-deadline-date"
                        />
                        <div className="ems-route-deadline-offset">
                            <input
                                type="number"
                                min={0}
                                step={1}
                                aria-label="Days Prior to Start"
                                placeholder="Days prior"
                                value={derivedOffset}
                                onChange={(e) => handleOffsetChange(e.target.value)}
                                className="ems-form-input ems-route-deadline-offset-input"
                            />
                            <span className="ems-meta-text ems-route-deadline-suffix">
                                days prior
                            </span>
                        </div>
                    </div>
                    {!startDate && (
                        <span className="ems-meta-text">Set start date to calculate due date from offset.</span>
                    )}
                </>
            )}
        </div>
    );
};

export default RouteDeadlineInput;
