import React, { useEffect, useMemo, useRef, useState } from 'react';
import type {
    BroadcastDispatchResultDTO,
    BroadcastPreviewDTO,
    BroadcastPreviewRecipientDTO,
} from '@seee/contracts';
import { RichTextEditor } from '../expedition-board/RichTextEditor';
import {
    TeamEmailDispatchModal,
    DispatchModalRecipient,
    DispatchModalWarning,
} from '../../shared/TeamEmailDispatchModal';
import { Explorer360Drawer } from '../shared/Explorer360Drawer';
import { EmailTemplateRecord, normalizeAddressingPolicy } from './types';

interface BroadcastComposerProps {
    rootUrl: string;
    nonce: string;
    templates: EmailTemplateRecord[];
}

interface ExpeditionOption {
    id: number;
    event_code?: string;
    title: string;
    stage?: string;
}

interface TeamOption {
    id: number;
    team_code: string;
    team_name?: string;
}

const QUICK_TOKENS = [
    '{{explorer_name}}',
    '{{dofe_level}}',
    '{{transport_mode}}',
    '{{unit_name}}',
    '{{portal_url}}',
    '{{team_code}}',
];

export const BroadcastComposer: React.FC<BroadcastComposerProps> = ({
    rootUrl,
    nonce,
    templates,
}) => {
    const defaultTpl = useMemo(
        () => templates.find((t) => t.slug === 'general_cohort_update') || templates[0] || null,
        [templates]
    );

    const [selectedTemplateSlug, setSelectedTemplateSlug] = useState<string>(defaultTpl?.slug || '');
    const [subject, setSubject] = useState<string>(defaultTpl?.subject || '');
    const [body, setBody] = useState<string>(defaultTpl?.body || '');

    // Audience Scope & Filters
    const [audienceScope, setAudienceScope] = useState<'cohort' | 'event_teams'>('cohort');
    const [levels, setLevels] = useState<string[]>([]);
    const [transportMode, setTransportMode] = useState<string>('all');
    const [cohortStage, setCohortStage] = useState<string>('active_form7');

    const [eventStage, setEventStage] = useState<'practice' | 'qualifier' | 'both'>('practice');
    const [expeditions, setExpeditions] = useState<ExpeditionOption[]>([]);
    const [selectedExpeditionId, setSelectedExpeditionId] = useState<string>('');
    const [teams, setTeams] = useState<TeamOption[]>([]);
    const [selectedTeamIds, setSelectedTeamIds] = useState<number[]>([]);

    const [deduplicate, setDeduplicate] = useState<boolean>(true);
    const [excludeDeclined, setExcludeDeclined] = useState<boolean>(true);

    // Addressing overrides
    const selectedTemplate = useMemo(
        () => templates.find((t) => t.slug === selectedTemplateSlug) || null,
        [templates, selectedTemplateSlug]
    );
    const basePolicy = useMemo(
        () => normalizeAddressingPolicy(selectedTemplate?.addressing_policy, selectedTemplate?.reply_to || ''),
        [selectedTemplate]
    );

    const [ccLinkedParents, setCcLinkedParents] = useState<boolean>(basePolicy.cc_rules.linked_parents);
    const [bccUnitLeader, setBccUnitLeader] = useState<boolean>(basePolicy.bcc_rules.unit_leader);
    const [bccAssignedLic, setBccAssignedLic] = useState<boolean>(basePolicy.bcc_rules.assigned_lic);
    const [bccSharedMailbox, setBccSharedMailbox] = useState<boolean>(basePolicy.bcc_rules.shared_mailbox);

    // Sync template selection on initial load
    const initializedRef = useRef<boolean>(false);
    useEffect(() => {
        if (!initializedRef.current && defaultTpl) {
            initializedRef.current = true;
            applyTemplateSelection(defaultTpl);
        }
    }, [defaultTpl]);

    const applyTemplateSelection = (tpl: EmailTemplateRecord) => {
        setSelectedTemplateSlug(tpl.slug);
        setSubject(tpl.subject);
        setBody(tpl.body);
        const policy = normalizeAddressingPolicy(tpl.addressing_policy, tpl.reply_to || '');
        setCcLinkedParents(policy.cc_rules.linked_parents);
        setBccUnitLeader(policy.bcc_rules.unit_leader);
        setBccAssignedLic(policy.bcc_rules.assigned_lic);
        setBccSharedMailbox(policy.bcc_rules.shared_mailbox);
    };

    const handleTemplateChange = (slug: string) => {
        const tpl = templates.find((t) => t.slug === slug);
        if (tpl) {
            applyTemplateSelection(tpl);
        } else {
            setSelectedTemplateSlug(slug);
        }
    };

    // Load expeditions when switching to event_teams
    useEffect(() => {
        if (audienceScope !== 'event_teams' || expeditions.length > 0) return;
        let cancelled = false;
        fetch(`${rootUrl}/events?tab=all`, {
            headers: { 'X-WP-Nonce': nonce },
        })
            .then((r) => (r.ok ? r.json() : []))
            .then((data) => {
                if (cancelled) return;
                const rawList = Array.isArray(data) ? data : Array.isArray(data?.items) ? data.items : [];
                const list: ExpeditionOption[] = rawList
                    .map((item: any) => ({
                        id: Number(item?.id ?? item?.ID ?? 0),
                        event_code: item?.event_code ?? item?.ems_event_code ?? undefined,
                        title: String(item?.title ?? item?.post_title ?? ''),
                        stage: item?.stage ?? item?.ems_type ?? undefined,
                    }))
                    .filter((item: ExpeditionOption) => item.id > 0);
                setExpeditions(list);
            })
            .catch(() => {
                if (!cancelled) setExpeditions([]);
            });
        return () => {
            cancelled = true;
        };
    }, [audienceScope, rootUrl, nonce]);

    // Load teams when expedition changes
    useEffect(() => {
        if (audienceScope !== 'event_teams' || !selectedExpeditionId) {
            setTeams([]);
            setSelectedTeamIds([]);
            return;
        }
        let cancelled = false;
        fetch(`${rootUrl}/events/${selectedExpeditionId}/teams`, {
            headers: { 'X-WP-Nonce': nonce },
        })
            .then((r) => (r.ok ? r.json() : []))
            .then((data) => {
                if (cancelled) return;
                const rawList = Array.isArray(data) ? data : Array.isArray(data?.teams) ? data.teams : [];
                const list: TeamOption[] = rawList
                    .map((item: any) => ({
                        id: Number(item?.id ?? item?.ID ?? 0),
                        team_code: String(item?.team_code ?? item?.ems_team_code ?? ''),
                        team_name: item?.team_name ?? item?.post_title ?? undefined,
                    }))
                    .filter((item: TeamOption) => item.id > 0 && item.team_code.toUpperCase() !== 'UNALLOCATED');
                setTeams(list);
            })
            .catch(() => {
                if (!cancelled) setTeams([]);
            });
        return () => {
            cancelled = true;
        };
    }, [audienceScope, selectedExpeditionId, rootUrl, nonce]);

    // Preview & Modal state
    const [preview, setPreview] = useState<BroadcastPreviewDTO | null>(null);
    const [loadingPreview, setLoadingPreview] = useState<boolean>(false);
    const [previewError, setPreviewError] = useState<string | null>(null);
    const [modalOpen, setModalOpen] = useState<boolean>(false);
    const [selectedSignupIds, setSelectedSignupIds] = useState<number[]>([]);
    const [dispatching, setDispatching] = useState<boolean>(false);
    const [dispatchError, setDispatchError] = useState<string | null>(null);
    const [dispatchResult, setDispatchResult] = useState<BroadcastDispatchResultDTO | null>(null);
    const [drawerTarget, setDrawerTarget] = useState<{ scoutId?: number; signupId?: number } | null>(null);

    const buildPayload = () => ({
        template_slug: selectedTemplateSlug,
        subject,
        body,
        audience_scope: audienceScope,
        filters:
            audienceScope === 'cohort'
                ? {
                      levels,
                      transport_mode: transportMode,
                      cohort_stage: cohortStage,
                  }
                : {
                      stage: eventStage,
                      expedition_id: selectedExpeditionId ? Number(selectedExpeditionId) : null,
                      team_ids: selectedTeamIds,
                  },
        deduplicate,
        exclude_declined: excludeDeclined,
        addressing_overrides: basePolicy.allow_dispatch_override
            ? {
                  cc_rules: {
                      linked_parents: ccLinkedParents,
                      unit_leader: false,
                  },
                  bcc_rules: {
                      unit_leader: bccUnitLeader,
                      assigned_lic: bccAssignedLic,
                      shared_mailbox: bccSharedMailbox,
                  },
                  leader_copy_mode: 'single_digest',
              }
            : null,
    });

    const fetchPreview = async () => {
        setLoadingPreview(true);
        setPreviewError(null);
        try {
            const res = await fetch(`${rootUrl}/notifications/broadcast/preview`, {
                method: 'POST',
                headers: {
                    'Content-Type': 'application/json',
                    'X-WP-Nonce': nonce,
                },
                body: JSON.stringify(buildPayload()),
            });
            const data = await res.json();
            if (!res.ok || data?.code) {
                throw new Error(data?.message || 'Failed to preview broadcast audience.');
            }
            const parsed = data as BroadcastPreviewDTO;
            setPreview(parsed);
            const validIds = (parsed.recipients || [])
                .filter((r) => r.has_valid_email && !r.missing_parent_email && r.expedition_signup_id > 0)
                .map((r) => r.expedition_signup_id);
            setSelectedSignupIds(validIds);
        } catch (err: any) {
            setPreviewError(err?.message || 'Failed to preview broadcast audience.');
        } finally {
            setLoadingPreview(false);
        }
    };

    // Trigger preview when filters or template change
    useEffect(() => {
        if (!selectedTemplateSlug) return;
        const timer = window.setTimeout(() => {
            fetchPreview();
        }, 250);
        return () => window.clearTimeout(timer);
    }, [
        selectedTemplateSlug,
        audienceScope,
        levels.join(','),
        transportMode,
        cohortStage,
        eventStage,
        selectedExpeditionId,
        selectedTeamIds.join(','),
        deduplicate,
        excludeDeclined,
        ccLinkedParents,
        bccUnitLeader,
        bccAssignedLic,
        bccSharedMailbox,
    ]);

    const toggleLevel = (lvl: string) => {
        setLevels((prev) => (prev.includes(lvl) ? prev.filter((x) => x !== lvl) : [...prev, lvl]));
    };

    const toggleTeamId = (id: number) => {
        setSelectedTeamIds((prev) => (prev.includes(id) ? prev.filter((x) => x !== id) : [...prev, id]));
    };

    const insertTokenIntoBody = (token: string) => {
        const tinymce = (window as any).tinymce;
        const wrapper = document.querySelector('.ems-broadcast-composer .ems-editor-wrapper textarea');
        const editorId = wrapper?.getAttribute('id');
        const editor = editorId ? tinymce?.get(editorId) : null;
        if (editor) {
            editor.insertContent(token);
            setBody(editor.getContent());
            return;
        }
        setBody((prev) => `${prev}${prev ? ' ' : ''}${token}`);
    };

    const modalRecipients: DispatchModalRecipient[] = useMemo(
        () =>
            (preview?.recipients || []).map((r: BroadcastPreviewRecipientDTO) => ({
                expedition_signup_id: r.expedition_signup_id,
                scout_id: r.scout_id,
                explorer_name: r.explorer_name,
                explorer_email: r.explorer_email,
                parent_email: r.parent_email,
                recipient_to: r.recipient_to,
                recipient_cc: r.recipient_cc,
                has_valid_email: r.has_valid_email,
                notification_status: r.notification_status,
                cohort_id: r.cohort_id,
                cohort_name: r.cohort_name,
                team_code: r.team_code,
                unit_name: r.unit_name,
                is_networker: r.is_networker,
                shared_parent_email: r.shared_parent_email,
                missing_parent_email: r.missing_parent_email,
                warnings: r.warnings,
                gaps: r.gaps,
            })),
        [preview]
    );

    const modalWarnings: DispatchModalWarning[] = useMemo(
        () => [...(preview?.blockers || []), ...(preview?.warnings || [])],
        [preview]
    );

    const handleOpenReview = () => {
        setDispatchError(null);
        setDispatchResult(null);
        setModalOpen(true);
        fetchPreview();
    };

    const handleToggleRecipient = (signupId: number) => {
        setSelectedSignupIds((prev) =>
            prev.includes(signupId) ? prev.filter((id) => id !== signupId) : [...prev, signupId]
        );
    };

    const handleToggleSelectAll = () => {
        const validIds = modalRecipients
            .filter((r) => r.has_valid_email && !r.missing_parent_email && r.expedition_signup_id > 0)
            .map((r) => r.expedition_signup_id);
        const allSelected = validIds.length > 0 && validIds.every((id) => selectedSignupIds.includes(id));
        setSelectedSignupIds(allSelected ? [] : validIds);
    };

    const handleDispatch = async () => {
        setDispatching(true);
        setDispatchError(null);
        try {
            const res = await fetch(`${rootUrl}/notifications/broadcast/dispatch`, {
                method: 'POST',
                headers: {
                    'Content-Type': 'application/json',
                    'X-WP-Nonce': nonce,
                },
                body: JSON.stringify({
                    ...buildPayload(),
                    selected_signup_ids: selectedSignupIds,
                    confirm_dispatch: true,
                }),
            });
            const data = await res.json();
            if (!res.ok || data?.code) {
                throw new Error(data?.message || 'Failed to dispatch broadcast.');
            }
            setDispatchResult(data as BroadcastDispatchResultDTO);
            setModalOpen(false);
        } catch (err: any) {
            setDispatchError(err?.message || 'Failed to dispatch broadcast.');
        } finally {
            setDispatching(false);
        }
    };

    const summary = preview?.audience_summary || {
        matched_count: 0,
        parent_cc_count: 0,
        no_email_count: 0,
        deduplicated_merged_count: 0,
    };

    const overrideLocked = !basePolicy.allow_dispatch_override;

    return (
        <div>
            {dispatchResult && (
                <div className="notice notice-success is-dismissible ems-mb-16" role="status">
                    <p>
                        <strong>Broadcast queued &amp; dispatched!</strong>{' '}
                        {dispatchResult.queued_count} individual email(s) queued
                        {dispatchResult.digest_queued ? ' + 1 leader/archive summary copy' : ''} (Batch{' '}
                        <code>{dispatchResult.batch_id}</code>).
                    </p>
                </div>
            )}
            <div className="ems-broadcast-grid ems-broadcast-composer">
            {/* LEFT 42%: AUDIENCE & ADDRESSING */}
            <aside className="ems-panel ems-broadcast-left" aria-label="Audience and Addressing">
                <h2 className="ems-mt-0 ems-mb-12">1. Audience &amp; Addressing</h2>

                <div className="ems-mb-16">
                    <div className="ems-font-semibold ems-mb-6">Audience Scope</div>
                    <label className="ems-addressing-check">
                        <input
                            type="radio"
                            name="ems_broadcast_scope"
                            value="cohort"
                            checked={audienceScope === 'cohort'}
                            onChange={() => setAudienceScope('cohort')}
                        />
                        <span>Expedition Cohort (Active Sign-ups)</span>
                    </label>
                    <label className="ems-addressing-check">
                        <input
                            type="radio"
                            name="ems_broadcast_scope"
                            value="event_teams"
                            checked={audienceScope === 'event_teams'}
                            onChange={() => setAudienceScope('event_teams')}
                        />
                        <span>Specific Expedition Event / Team(s)</span>
                    </label>
                </div>

                {audienceScope === 'cohort' ? (
                    <div className="ems-mb-16">
                        <div className="ems-font-semibold ems-mb-6">Filters</div>
                        <div className="ems-mb-8">
                            <span className="ems-meta-text ems-small-text ems-display-block ems-mb-4">Level</span>
                            <div className="ems-pill-group">
                                <button
                                    type="button"
                                    className={`ems-filter-pill ${levels.length === 0 ? 'ems-filter-pill--active' : ''}`}
                                    onClick={() => setLevels([])}
                                >
                                    All
                                </button>
                                {['Silver', 'Gold'].map((lvl) => (
                                    <button
                                        key={lvl}
                                        type="button"
                                        className={`ems-filter-pill ${levels.includes(lvl) ? 'ems-filter-pill--active' : ''}`}
                                        onClick={() => toggleLevel(lvl)}
                                    >
                                        {lvl}
                                    </button>
                                ))}
                            </div>
                        </div>

                        <div className="ems-mb-8">
                            <span className="ems-meta-text ems-small-text ems-display-block ems-mb-4">Mode</span>
                            <div className="ems-pill-group">
                                {[
                                    { value: 'all', label: 'All' },
                                    { value: 'foot', label: 'Foot' },
                                    { value: 'biking', label: 'Biking' },
                                    { value: 'paddling', label: 'Paddling' },
                                ].map((m) => (
                                    <button
                                        key={m.value}
                                        type="button"
                                        className={`ems-filter-pill ${transportMode === m.value ? 'ems-filter-pill--active' : ''}`}
                                        onClick={() => setTransportMode(m.value)}
                                    >
                                        {m.label}
                                    </button>
                                ))}
                            </div>
                        </div>

                        <div>
                            <label htmlFor="ems-broadcast-cohort-stage" className="ems-meta-text ems-small-text ems-display-block ems-mb-4">
                                Sign-up Cohort Filter
                            </label>
                            <select
                                id="ems-broadcast-cohort-stage"
                                className="ems-w-full"
                                value={cohortStage}
                                onChange={(e) => setCohortStage(e.target.value)}
                            >
                                <option value="active_form7">Active Expedition Sign-ups</option>
                                <option value="form6_missing_form7">Participant Sign-up Missing Expedition Sign-up</option>
                                <option value="all_reconciled">All Reconciled Sign-ups</option>
                            </select>
                        </div>
                    </div>
                ) : (
                    <div className="ems-mb-16">
                        <div className="ems-mb-8">
                            <label htmlFor="ems-broadcast-event-stage" className="ems-font-semibold ems-display-block ems-mb-4">
                                Stage
                            </label>
                            <select
                                id="ems-broadcast-event-stage"
                                className="ems-w-full"
                                value={eventStage}
                                onChange={(e) => setEventStage(e.target.value as 'practice' | 'qualifier' | 'both')}
                            >
                                <option value="practice">Practice</option>
                                <option value="qualifier">Qualifier</option>
                                <option value="both">Both</option>
                            </select>
                        </div>

                        <div className="ems-mb-8">
                            <label htmlFor="ems-broadcast-expedition" className="ems-font-semibold ems-display-block ems-mb-4">
                                Expedition Event
                            </label>
                            <select
                                id="ems-broadcast-expedition"
                                className="ems-w-full"
                                value={selectedExpeditionId}
                                onChange={(e) => {
                                    setSelectedExpeditionId(e.target.value);
                                    setSelectedTeamIds([]);
                                }}
                            >
                                <option value="">Select an expedition…</option>
                                {expeditions.map((exp) => (
                                    <option key={exp.id} value={exp.id}>
                                        {exp.event_code ? `${exp.event_code} — ${exp.title}` : exp.title}
                                    </option>
                                ))}
                            </select>
                        </div>

                        {teams.length > 0 && (
                            <div>
                                <div className="ems-font-semibold ems-mb-4">Team(s) (leave unchecked for all)</div>
                                <div className="ems-pill-group">
                                    {teams.map((tm) => (
                                        <label key={tm.id} className="ems-addressing-check" style={{ marginRight: '10px' }}>
                                            <input
                                                type="checkbox"
                                                checked={selectedTeamIds.includes(tm.id)}
                                                onChange={() => toggleTeamId(tm.id)}
                                            />
                                            <span>{tm.team_code || tm.team_name}</span>
                                        </label>
                                    ))}
                                </div>
                            </div>
                        )}
                    </div>
                )}

                <div className="ems-mb-16">
                    <label className="ems-addressing-check">
                        <input
                            type="checkbox"
                            checked={deduplicate}
                            onChange={(e) => setDeduplicate(e.target.checked)}
                        />
                        <span>
                            Deduplicate by Scout ID / Email
                            {summary.deduplicated_merged_count > 0 && (
                                <span className="ems-meta-text"> ({summary.deduplicated_merged_count} merged)</span>
                            )}
                        </span>
                    </label>
                    <label className="ems-addressing-check">
                        <input
                            type="checkbox"
                            checked={excludeDeclined}
                            onChange={(e) => setExcludeDeclined(e.target.checked)}
                        />
                        <span>Exclude Declined / Cancelled sign-ups</span>
                    </label>
                </div>

                <div className="ems-addressing-card ems-mb-16">
                    <div className="ems-font-semibold ems-mb-6">Addressing &amp; Privacy (Zero-Exposure)</div>
                    <div className="ems-broadcast-lock ems-mb-8">
                        <span>To: Individual email per Explorer (locked)</span>
                    </div>

                    <div className="ems-mb-6">
                        <div className="ems-meta-text ems-small-text ems-mb-4">CC:</div>
                        <label className="ems-addressing-check">
                            <input
                                type="checkbox"
                                checked={ccLinkedParents}
                                disabled={overrideLocked}
                                onChange={(e) => setCcLinkedParents(e.target.checked)}
                            />
                            <span>Linked Parent(s)</span>
                        </label>
                    </div>

                    <div>
                        <div className="ems-meta-text ems-small-text ems-mb-4">BCC (1 summary copy per batch):</div>
                        <label className="ems-addressing-check">
                            <input
                                type="checkbox"
                                checked={bccUnitLeader}
                                disabled={overrideLocked}
                                onChange={(e) => setBccUnitLeader(e.target.checked)}
                            />
                            <span>Unit Leader (1 summary copy)</span>
                        </label>
                        <label className="ems-addressing-check">
                            <input
                                type="checkbox"
                                checked={bccAssignedLic}
                                disabled={overrideLocked}
                                onChange={(e) => setBccAssignedLic(e.target.checked)}
                            />
                            <span>Assigned LiC (1 summary copy)</span>
                        </label>
                        <label className="ems-addressing-check">
                            <input
                                type="checkbox"
                                checked={bccSharedMailbox}
                                disabled={overrideLocked}
                                onChange={(e) => setBccSharedMailbox(e.target.checked)}
                            />
                            <span>Shared Mailbox (expeditions@) (1 summary copy)</span>
                        </label>
                    </div>

                    {overrideLocked && (
                        <div className="ems-meta-text ems-small-text ems-mt-6">
                            CC/BCC options are locked by this template&apos;s addressing policy.
                        </div>
                    )}
                </div>

                <div className="ems-broadcast-summary ems-mb-12">
                    {loadingPreview ? (
                        <span>Calculating matched recipients…</span>
                    ) : (
                        <span>
                            Matched: <strong>{summary.matched_count}</strong> Explorers ·{' '}
                            <strong>{summary.parent_cc_count}</strong> Parent CCs ·{' '}
                            <strong>{summary.no_email_count}</strong> No Email
                        </span>
                    )}
                </div>

                <button
                    type="button"
                    className="button button-primary ems-w-full"
                    onClick={handleOpenReview}
                    disabled={loadingPreview}
                >
                    Review &amp; Dispatch ({selectedSignupIds.length} Recipients)…
                </button>
            </aside>

            {/* RIGHT 58%: MESSAGE COMPOSER */}
            <section className="ems-panel ems-broadcast-right" aria-label="Message Composer">
                <h2 className="ems-mt-0 ems-mb-12">2. Message Composer</h2>

                <div className="ems-mb-12">
                    <label htmlFor="ems-broadcast-template" className="ems-font-semibold ems-display-block ems-mb-4">
                        Load Template
                    </label>
                    <select
                        id="ems-broadcast-template"
                        className="ems-w-full"
                        value={selectedTemplateSlug}
                        onChange={(e) => handleTemplateChange(e.target.value)}
                    >
                        {templates.map((tpl) => (
                            <option key={tpl.slug} value={tpl.slug}>
                                {tpl.label}
                            </option>
                        ))}
                    </select>
                </div>

                <div className="ems-mb-12">
                    <label htmlFor="ems-broadcast-subject" className="ems-font-semibold ems-display-block ems-mb-4">
                        Subject
                    </label>
                    <input
                        id="ems-broadcast-subject"
                        type="text"
                        className="large-text ems-w-full"
                        value={subject}
                        onChange={(e) => setSubject(e.target.value)}
                    />
                </div>

                <div className="ems-mb-12">
                    <div className="ems-font-semibold ems-mb-4">Insert Token</div>
                    <div className="ems-pill-group">
                        {QUICK_TOKENS.map((tok) => (
                            <button
                                key={tok}
                                type="button"
                                className="button button-small"
                                onClick={() => insertTokenIntoBody(tok)}
                            >
                                {tok}
                            </button>
                        ))}
                    </div>
                </div>

                <div className="ems-mb-16">
                    <label className="ems-font-semibold ems-display-block ems-mb-4">Body</label>
                    <RichTextEditor
                        key={`broadcast-${selectedTemplateSlug}`}
                        value={body}
                        onChange={setBody}
                        minHeight="240px"
                        ariaLabel="Broadcast HTML Body"
                        shortcodes={selectedTemplate?.tokens || []}
                    />
                </div>

                <div className="ems-sample-preview">
                    <div className="ems-font-semibold ems-mb-6">
                        Live Sample Preview
                        {preview?.sample_preview?.explorer_name && (
                            <span className="ems-meta-text"> ({preview.sample_preview.explorer_name})</span>
                        )}
                    </div>
                    {previewError && (
                        <div className="notice notice-error ems-mb-8">
                            <p>{previewError}</p>
                        </div>
                    )}
                    {preview?.sample_preview ? (
                        <div>
                            <div className="ems-meta-text ems-small-text ems-mb-6">
                                <strong>To:</strong> {preview.sample_preview.to || '—'}
                                {preview.sample_preview.cc && preview.sample_preview.cc.length > 0 && (
                                    <> | <strong>CC:</strong> {preview.sample_preview.cc.join(', ')}</>
                                )}
                            </div>
                            <div className="ems-meta-text ems-small-text ems-mb-6">
                                <strong>Subject:</strong> {preview.sample_preview.subject}
                            </div>
                            <div
                                className="ems-email-preview-box"
                                dangerouslySetInnerHTML={{ __html: preview.sample_preview.html }}
                            />
                        </div>
                    ) : (
                        <div className="ems-meta-text ems-small-text">
                            Select an audience and template to preview the rendered message.
                        </div>
                    )}
                </div>
            </section>

            <TeamEmailDispatchModal
                isOpen={modalOpen}
                onClose={() => setModalOpen(false)}
                mode="broadcast"
                title="Review & Dispatch Broadcast"
                subtitle={`${selectedTemplate?.label || 'Custom Broadcast'} · ${selectedSignupIds.length} recipient(s) selected`}
                recipients={modalRecipients}
                warnings={modalWarnings}
                loadingPreview={loadingPreview}
                previewError={previewError}
                sampleEmail={
                    preview?.sample_preview
                        ? {
                              subject: preview.sample_preview.subject,
                              html: preview.sample_preview.html,
                              to: preview.sample_preview.to,
                              cc: preview.sample_preview.cc,
                          }
                        : { subject, html: body }
                }
                selectedIds={selectedSignupIds}
                onToggleRecipient={handleToggleRecipient}
                onToggleSelectAll={handleToggleSelectAll}
                onInspectExplorer={(target) => setDrawerTarget(target)}
                showTeamColumn={audienceScope === 'event_teams'}
                dispatching={dispatching}
                dispatchError={dispatchError}
                dispatchResult={dispatchResult ? { ...dispatchResult } : null}
                onDispatch={handleDispatch}
                rootUrl={rootUrl}
                nonce={nonce}
            />

            <Explorer360Drawer
                isOpen={drawerTarget !== null}
                scoutId={drawerTarget?.scoutId && drawerTarget.scoutId > 0 ? drawerTarget.scoutId : undefined}
                signupType={drawerTarget?.signupId ? 'expedition' : undefined}
                signupId={drawerTarget?.signupId}
                rootUrl={rootUrl}
                nonce={nonce}
                initialTab="overview"
                onClose={() => setDrawerTarget(null)}
            />
        </div>
        </div>
    );
};
