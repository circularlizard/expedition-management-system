import type { VolunteerPortalEventDTO } from '@seee/contracts';

export interface ExpeditionDayOption {
    date: string;
    label: string;
}

export interface ExpeditionPartialSlot {
    kind: 'day' | 'night';
    date: string;
    label: string;
}

const ISO_DATE_RE = /^(\d{4})-(\d{2})-(\d{2})$/;

function parseUtcDate(dateStr?: string): Date | null {
    if (!dateStr) return null;
    const trimmed = dateStr.trim();
    const match = ISO_DATE_RE.exec(trimmed);
    if (!match) return null;
    const year = Number(match[1]);
    const month = Number(match[2]) - 1;
    const day = Number(match[3]);
    const dt = new Date(Date.UTC(year, month, day));
    if (
        Number.isNaN(dt.getTime()) ||
        dt.getUTCFullYear() !== year ||
        dt.getUTCMonth() !== month ||
        dt.getUTCDate() !== day
    ) {
        return null;
    }
    return dt;
}

function formatDayShort(dt: Date): string {
    return new Intl.DateTimeFormat('en-GB', {
        weekday: 'short',
        day: 'numeric',
        month: 'short',
        timeZone: 'UTC',
    })
        .format(dt)
        .replace(/,/g, '');
}

function formatCompactDate(dt: Date): string {
    return new Intl.DateTimeFormat('en-GB', {
        day: 'numeric',
        month: 'short',
        year: 'numeric',
        timeZone: 'UTC',
    }).format(dt);
}

function formatCompactDayMonth(dt: Date): string {
    return new Intl.DateTimeFormat('en-GB', {
        day: 'numeric',
        month: 'short',
        timeZone: 'UTC',
    }).format(dt);
}

function formatLongDate(dt: Date): string {
    return new Intl.DateTimeFormat('en-GB', {
        weekday: 'long',
        day: 'numeric',
        month: 'long',
        year: 'numeric',
        timeZone: 'UTC',
    }).format(dt);
}

export function formatExpeditionDateRange(startDate?: string, endDate?: string): string {
    const start = parseUtcDate(startDate);
    if (!start) {
        if (!startDate) return '';
        return endDate && endDate !== startDate ? `${startDate} – ${endDate}` : startDate;
    }

    const end = parseUtcDate(endDate);
    if (!end || end.getTime() <= start.getTime()) {
        return formatCompactDate(start);
    }

    const sameYear = start.getUTCFullYear() === end.getUTCFullYear();
    const sameMonth = sameYear && start.getUTCMonth() === end.getUTCMonth();

    if (sameMonth) {
        return `${start.getUTCDate()}–${formatCompactDate(end)}`;
    }

    if (sameYear) {
        return `${formatCompactDayMonth(start)} – ${formatCompactDate(end)}`;
    }

    return `${formatCompactDate(start)} – ${formatCompactDate(end)}`;
}

export function formatExpeditionDateTimeRange(
    startDate?: string,
    startTime?: string,
    endDate?: string,
    endTime?: string
): string {
    const start = parseUtcDate(startDate);
    const sTime = (startTime || '').trim();
    const eTime = (endTime || '').trim();

    if (!start) {
        const sPart = [startDate || '', sTime].filter(Boolean).join(', ');
        const ePart = [endDate || startDate || '', eTime].filter(Boolean).join(', ');
        if (sPart && ePart && sPart !== ePart) {
            return `${sPart} to ${ePart}`;
        }
        return sPart || ePart;
    }

    const end = parseUtcDate(endDate) || start;
    const effectiveEnd = end.getTime() >= start.getTime() ? end : start;

    const startFormatted = sTime ? `${formatLongDate(start)}, ${sTime}` : formatLongDate(start);
    const endFormatted = eTime
        ? `${formatLongDate(effectiveEnd)}, ${eTime}`
        : formatLongDate(effectiveEnd);

    if (effectiveEnd.getTime() === start.getTime() && !sTime && !eTime) {
        return startFormatted;
    }

    if (startFormatted === endFormatted) {
        return startFormatted;
    }

    return `${startFormatted} to ${endFormatted}`;
}

export function getExpeditionDays(startDate?: string, endDate?: string): ExpeditionDayOption[] {
    const start = parseUtcDate(startDate);
    if (!start) {
        return startDate ? [{ date: startDate, label: startDate }] : [];
    }

    const parsedEnd = parseUtcDate(endDate);
    const end = parsedEnd && parsedEnd.getTime() >= start.getTime() ? parsedEnd : start;

    const days: ExpeditionDayOption[] = [];
    const maxDays = 14;
    const cursor = new Date(start.getTime());

    while (cursor.getTime() <= end.getTime() && days.length < maxDays) {
        const iso = cursor.toISOString().slice(0, 10);
        days.push({
            date: iso,
            label: formatDayShort(cursor),
        });
        cursor.setUTCDate(cursor.getUTCDate() + 1);
    }

    return days;
}

export function getExpeditionNights(startDate?: string, endDate?: string): ExpeditionDayOption[] {
    const days = getExpeditionDays(startDate, endDate);
    if (days.length <= 1) {
        return [];
    }
    return days.slice(0, -1).map((day) => ({
        date: day.date,
        label: `${day.label} Overnight`,
    }));
}

export function getExpeditionPartialSlots(
    startDate?: string,
    endDate?: string
): ExpeditionPartialSlot[] {
    const days = getExpeditionDays(startDate, endDate);
    const slots: ExpeditionPartialSlot[] = [];
    days.forEach((day, idx) => {
        slots.push({
            kind: 'day',
            date: day.date,
            label: day.label,
        });
        if (idx < days.length - 1) {
            slots.push({
                kind: 'night',
                date: day.date,
                label: `${day.label} Overnight`,
            });
        }
    });
    return slots;
}

export type AwardColorKey = 'bronze' | 'silver' | 'gold' | 'multiple' | 'default';

export function getAwardKey(awardLevel?: string): AwardColorKey {
    const norm = (awardLevel || '').trim().toLowerCase();
    if (norm === 'bronze' || norm === 'silver' || norm === 'gold' || norm === 'multiple') {
        return norm;
    }
    return 'default';
}

export type StageColorKey = 'training' | 'practice' | 'qualifier' | 'default';

export function normalizeStage(stage?: string): string {
    const normalized = (stage || '').trim().toLowerCase();
    if (normalized === 'qualifying') {
        return 'qualifier';
    }
    return normalized;
}

export function getStageKey(stage?: string): StageColorKey {
    const normalized = normalizeStage(stage);
    if (normalized === 'training' || normalized === 'practice' || normalized === 'qualifier') {
        return normalized;
    }
    return 'default';
}

export function formatStageLabel(stage?: string): string {
    const normalized = normalizeStage(stage);
    if (!normalized) return '';
    return normalized.charAt(0).toUpperCase() + normalized.slice(1);
}

export function formatAwardLevel(awardLevel?: string): string {
    const trimmed = (awardLevel || '').trim();
    if (!trimmed) return '';
    return trimmed
        .split(/\s+/)
        .map((w) => w.charAt(0).toUpperCase() + w.slice(1).toLowerCase())
        .join(' ');
}

export function formatTimeRange(startTime?: string, endTime?: string): string {
    const start = (startTime || '').trim();
    const end = (endTime || '').trim();
    if (start && end) return `${start} – ${end}`;
    return start || end;
}

export function isTrainingEvent(stage?: string): boolean {
    return normalizeStage(stage) === 'training';
}

export function sortEventsChronologically<
    T extends { id: number; startDate?: string; startTime?: string }
>(events: T[]): T[] {
    return [...events].sort((a, b) => {
        const dateCmp = (a.startDate || '').localeCompare(b.startDate || '');
        if (dateCmp !== 0) return dateCmp;
        const timeCmp = (a.startTime || '').localeCompare(b.startTime || '');
        if (timeCmp !== 0) return timeCmp;
        return a.id - b.id;
    });
}

export function normalizeScopeSlug(raw?: string): string {
    return (raw || '')
        .trim()
        .toLowerCase()
        .replace(/[^a-z0-9]+/g, '-')
        .replace(/^-+|-+$/g, '');
}

export function matchesEventScope(ev: VolunteerPortalEventDTO, scope?: string): boolean {
    const normalizedScope = normalizeScopeSlug(scope);
    if (!normalizedScope) return true;

    if (Array.isArray(ev.scopes) && ev.scopes.length > 0) {
        return ev.scopes.some((tag) => normalizeScopeSlug(tag) === normalizedScope);
    }

    const haystack = normalizeScopeSlug(
        [ev.title, ev.code, ev.generalLocation, ev.location].filter(Boolean).join(' ')
    );
    if (!haystack) return false;
    return haystack === normalizedScope || `-${haystack}-`.includes(`-${normalizedScope}-`);
}

export type EventLimitField = 'maxPracticeEvents' | 'maxQualifierEvents' | 'maxTotalEvents';

export function getVisibleEventLimitFields(
    listedEvents: VolunteerPortalEventDTO[]
): Record<EventLimitField, boolean> {
    let practiceCount = 0;
    let qualifierCount = 0;

    for (const ev of listedEvents) {
        const stage = normalizeStage(ev.stage);
        if (stage === 'practice') {
            practiceCount += 1;
        } else if (stage === 'qualifier') {
            qualifierCount += 1;
        }
    }

    const hasMultiplePractice = practiceCount >= 2;
    const hasMultipleQualifier = qualifierCount >= 2;

    return {
        maxPracticeEvents: hasMultiplePractice,
        maxQualifierEvents: hasMultipleQualifier,
        maxTotalEvents: hasMultiplePractice || hasMultipleQualifier,
    };
}

export function filterVolunteerEvents(
    events: VolunteerPortalEventDTO[],
    filters: {
        stageFilter?: string;
        transportFilter?: string;
        awardFilter?: string;
        scopeFilter?: string;
    }
): VolunteerPortalEventDTO[] {
    const stageFilter = filters.stageFilter || 'all';
    const transportFilter = filters.transportFilter || 'all';
    const awardFilter = filters.awardFilter || 'all';
    const scopeFilter = filters.scopeFilter || '';

    return events.filter((ev) => {
        if (!matchesEventScope(ev, scopeFilter)) {
            return false;
        }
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
}
