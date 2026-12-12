import React from 'react';

const MONTHS = [
    'January', 'February', 'March', 'April', 'May', 'June',
    'July', 'August', 'September', 'October', 'November', 'December',
];

export function getOrdinalSuffix(day: number): string {
    const mod100 = day % 100;
    if (mod100 >= 11 && mod100 <= 13) return 'th';
    if (day % 10 === 1) return 'st';
    if (day % 10 === 2) return 'nd';
    if (day % 10 === 3) return 'rd';
    return 'th';
}

export function parseDateParts(raw?: string | null): { day: number; monthIdx: number; year: number } | null {
    if (!raw) return null;
    const match = String(raw).trim().match(/^(\d{4})-(\d{2})-(\d{2})/);
    if (match) {
        return {
            year: Number(match[1]),
            monthIdx: Number(match[2]) - 1,
            day: Number(match[3]),
        };
    }
    const parsed = new Date(raw);
    if (Number.isNaN(parsed.getTime())) return null;
    return {
        day: parsed.getDate(),
        monthIdx: parsed.getMonth(),
        year: parsed.getFullYear(),
    };
}

export function formatOrdinalDate(raw?: string | null): string {
    const parts = parseDateParts(raw);
    if (!parts) return raw ? String(raw) : '';
    return `${parts.day}${getOrdinalSuffix(parts.day)} ${MONTHS[parts.monthIdx] || ''} ${parts.year}`;
}

export function formatDateRange(startRaw?: string | null, endRaw?: string | null): string {
    const s = parseDateParts(startRaw);
    const e = parseDateParts(endRaw);
    if (!s && !e) return '';
    if (s && !e) return formatOrdinalDate(startRaw);
    if (!s && e) return formatOrdinalDate(endRaw);
    if (!s || !e) return '';

    if (s.year === e.year && s.monthIdx === e.monthIdx) {
        if (s.day === e.day) {
            return `${s.day}${getOrdinalSuffix(s.day)} ${MONTHS[s.monthIdx]} ${s.year}`;
        }
        return `${s.day}${getOrdinalSuffix(s.day)}–${e.day}${getOrdinalSuffix(e.day)} ${MONTHS[s.monthIdx]} ${s.year}`;
    }
    return `${formatOrdinalDate(startRaw)} – ${formatOrdinalDate(endRaw)}`;
}

function toSortableTimestamp(dateRaw?: string | null, timeRaw?: string | null): number {
    const dateStr = (dateRaw || '').trim();
    if (!dateStr) return Number.POSITIVE_INFINITY;
    const match = dateStr.match(/^(\d{4})-(\d{2})-(\d{2})/);
    if (match) {
        const timeMatch = (timeRaw || '').trim().match(/^(\d{1,2}):(\d{2})(?::(\d{2}))?/);
        const hours = timeMatch ? Number(timeMatch[1]) : 0;
        const mins = timeMatch ? Number(timeMatch[2]) : 0;
        const secs = timeMatch && timeMatch[3] ? Number(timeMatch[3]) : 0;
        return Date.UTC(Number(match[1]), Number(match[2]) - 1, Number(match[3]), hours, mins, secs);
    }
    const parsed = Date.parse(dateStr);
    return Number.isNaN(parsed) ? Number.POSITIVE_INFINITY : parsed;
}

function stageTypeRank(typeRaw?: string | null): number {
    const t = (typeRaw || '').trim().toLowerCase();
    if (t === 'training') return 0;
    if (t === 'practice') return 1;
    if (t === 'qualifying' || t === 'qualifier') return 2;
    return 3;
}

export function compareChronologicalEvents(
    aStart?: string | null,
    aTime?: string | null,
    bStart?: string | null,
    bTime?: string | null,
    aType?: string | null,
    bType?: string | null
): number {
    const tsA = toSortableTimestamp(aStart, aTime);
    const tsB = toSortableTimestamp(bStart, bTime);
    if (tsA !== tsB) {
        return tsA - tsB;
    }
    return stageTypeRank(aType) - stageTypeRank(bType);
}

const ALLOWED_TAGS = new Set([
    'p', 'br', 'strong', 'b', 'em', 'i', 'u', 'ul', 'ol', 'li', 'a',
]);

function isSafeHref(href: string): boolean {
    const trimmed = href.trim().toLowerCase();
    if (!trimmed) return false;
    if (trimmed.startsWith('/') || trimmed.startsWith('#')) return true;
    return trimmed.startsWith('https://') || trimmed.startsWith('http://') || trimmed.startsWith('mailto:');
}

export function sanitizeRichHtml(raw?: string | null): string {
    const input = (raw || '').trim();
    if (!input) return '';

    if (typeof DOMParser !== 'undefined') {
        const doc = new DOMParser().parseFromString(`<div>${input}</div>`, 'text/html');
        const root = doc.body.firstElementChild;
        if (!root) return '';

        const sanitizeNode = (node: Node): string => {
            if (node.nodeType === Node.TEXT_NODE) {
                return (node.textContent || '')
                    .replace(/&/g, '&amp;')
                    .replace(/</g, '&lt;')
                    .replace(/>/g, '&gt;');
            }
            if (node.nodeType !== Node.ELEMENT_NODE) {
                return '';
            }
            const el = node as Element;
            const tag = el.tagName.toLowerCase();
            if (tag === 'script' || tag === 'style') {
                return '';
            }
            const childrenHtml = Array.from(el.childNodes).map(sanitizeNode).join('');
            if (!ALLOWED_TAGS.has(tag)) {
                return childrenHtml;
            }
            if (tag === 'br') {
                return '<br>';
            }
            if (tag === 'a') {
                const href = el.getAttribute('href') || '';
                if (!isSafeHref(href)) {
                    return childrenHtml;
                }
                const escapedHref = href
                    .replace(/&/g, '&amp;')
                    .replace(/"/g, '&quot;')
                    .replace(/</g, '&lt;')
                    .replace(/>/g, '&gt;');
                const target = el.getAttribute('target') === '_blank' ? ' target="_blank" rel="noopener noreferrer"' : '';
                return `<a href="${escapedHref}"${target}>${childrenHtml}</a>`;
            }
            return `<${tag}>${childrenHtml}</${tag}>`;
        };

        return Array.from(root.childNodes).map(sanitizeNode).join('');
    }

    return input.replace(/<script[\s\S]*?>[\s\S]*?<\/script>/gi, '');
}

export const RichTextContent: React.FC<{ html?: string | null; className?: string }> = ({
    html,
    className,
}) => {
    const safe = sanitizeRichHtml(html);
    if (!safe) return null;
    return <div className={className} dangerouslySetInnerHTML={{ __html: safe }} />;
};

export const DEFAULT_CHANGE_RESPONSE_NOTICE =
    'You can update your response any time up to {{deadline}}.';

export function formatChangeResponseNotice(
    template?: string | null,
    deadlineRaw?: string | null
): string {
    const formattedDeadline = deadlineRaw ? formatOrdinalDate(deadlineRaw) : '';
    const raw = (template || '').trim() || DEFAULT_CHANGE_RESPONSE_NOTICE;
    const replacement = formattedDeadline || 'the communicated response deadline';
    if (raw.includes('{{deadline}}')) {
        return raw.replace(/\{\{deadline\}\}/g, replacement);
    }
    if (formattedDeadline) {
        if (/before the communicated response deadline/i.test(raw)) {
            return raw.replace(/before the communicated response deadline/gi, `up to ${formattedDeadline}`);
        }
        if (/the communicated response deadline/i.test(raw)) {
            return raw.replace(/the communicated response deadline/gi, formattedDeadline);
        }
        if (!raw.includes(formattedDeadline)) {
            return `${raw} Response deadline: ${formattedDeadline}.`;
        }
    }
    return raw;
}

export const CodeTokens: React.FC<{ value?: string | null; className?: string }> = ({
    value,
    className,
}) => {
    const raw = (value || '').trim();
    if (!raw) return null;
    const parts = raw.split(/\s*\/\s*/).filter(Boolean);
    return (
        <span className={className}>
            {parts.map((part, idx) => (
                <React.Fragment key={`${part}-${idx}`}>
                    {idx > 0 && ' / '}
                    <span className="ems-code-token">{part}</span>
                </React.Fragment>
            ))}
        </span>
    );
};
