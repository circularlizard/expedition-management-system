export interface ExpeditionDayOption {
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
    }).format(dt);
}

function formatFullDate(dt: Date): string {
    return new Intl.DateTimeFormat('en-GB', {
        weekday: 'short',
        day: 'numeric',
        month: 'short',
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
        return formatFullDate(start);
    }

    const sameYear = start.getUTCFullYear() === end.getUTCFullYear();
    const sameMonth = sameYear && start.getUTCMonth() === end.getUTCMonth();

    if (sameMonth) {
        const startPart = new Intl.DateTimeFormat('en-GB', {
            weekday: 'short',
            day: 'numeric',
            timeZone: 'UTC',
        }).format(start);
        return `${startPart} – ${formatFullDate(end)}`;
    }

    if (sameYear) {
        return `${formatDayShort(start)} – ${formatFullDate(end)}`;
    }

    return `${formatFullDate(start)} – ${formatFullDate(end)}`;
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
