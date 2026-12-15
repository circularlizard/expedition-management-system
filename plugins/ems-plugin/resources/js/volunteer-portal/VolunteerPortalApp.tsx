import React, { useEffect, useMemo, useRef, useState } from 'react';
import type {
    VolunteerAvailabilityEntryDTO,
    VolunteerNonEventRoleDTO,
    VolunteerPathway,
    VolunteerPortalConfigDTO,
    VolunteerPortalEventDTO,
    VolunteerPortalStateDTO,
    VolunteerPvgStatus,
    VolunteerSignupPayloadDTO,
    VolunteerSignupResponseDTO,
} from '@seee/contracts';
import { AvailabilityMatrix } from './AvailabilityMatrix';
import { ComplianceForm } from './ComplianceForm';
import { DEFAULT_NON_EVENT_ROLES } from './constants';
import { filterVolunteerEvents, getVisibleEventLimitFields, isTrainingEvent } from './dateUtils';
import { LoggedOutLoginGate } from './LoggedOutLoginGate';
import { NonEventRolesPicker } from './NonEventRolesPicker';
import { ReturningPortalView } from './ReturningPortalView';

export interface VolunteerPortalAppProps {
    configOverride?: Partial<VolunteerPortalConfigDTO>;
}

function getResolvedConfig(override?: Partial<VolunteerPortalConfigDTO>): VolunteerPortalConfigDTO {
    const winConfig =
        typeof window !== 'undefined'
            ? ((window as unknown as { emsVolunteerPortal?: Partial<VolunteerPortalConfigDTO> })
                  .emsVolunteerPortal ?? {})
            : {};
    const merged = { ...winConfig, ...override };
    const urlMagicToken =
        typeof window !== 'undefined' && override?.magicToken === undefined
            ? new URLSearchParams(window.location.search).get('token') ||
              new URLSearchParams(window.location.search).get('ems_volunteer_token') ||
              ''
            : '';
    const urlScopeFilter =
        typeof window !== 'undefined' && override?.scopeFilter === undefined
            ? new URLSearchParams(window.location.search).get('scope') || ''
            : '';
    return {
        restUrl: merged.restUrl || '/wp-json/ems/v1',
        nonce: merged.nonce || '',
        portalUrl: merged.portalUrl || '',
        loginUrl: merged.loginUrl || '/wp-login.php',
        registerUrl: merged.registerUrl || '/wp-login.php?action=register',
        pluginUrl: merged.pluginUrl || '',
        osmLogoUrl: merged.osmLogoUrl || '/wp-content/uploads/2026/02/osm-logo-wo.webp',
        currentUser: merged.currentUser ?? null,
        magicToken: merged.magicToken || urlMagicToken,
        scopeFilter: merged.scopeFilter ?? urlScopeFilter,
        nonEventRoles:
            Array.isArray(merged.nonEventRoles) && merged.nonEventRoles.length > 0
                ? merged.nonEventRoles
                : DEFAULT_NON_EVENT_ROLES,
    };
}

export const VolunteerPortalApp: React.FC<VolunteerPortalAppProps> = ({ configOverride }) => {
    const config = useMemo(() => getResolvedConfig(configOverride), [configOverride]);

    const [loading, setLoading] = useState<boolean>(true);
    const [loadError, setLoadError] = useState<string>('');
    const [portalState, setPortalState] = useState<VolunteerPortalStateDTO | null>(null);
    const [isEditingReturning, setIsEditingReturning] = useState<boolean>(false);
    const [forceFreshForm, setForceFreshForm] = useState<boolean>(false);
    const [hasSkippedLogin, setHasSkippedLogin] = useState<boolean>(false);

    const [events, setEvents] = useState<VolunteerPortalEventDTO[]>([]);
    const [nonEventRoles, setNonEventRoles] = useState<VolunteerNonEventRoleDTO[]>(
        config.nonEventRoles
    );

    // Form state
    const [selectedNonEventRoles, setSelectedNonEventRoles] = useState<string[]>([]);
    const [nonEventRolesExpanded, setNonEventRolesExpanded] = useState<boolean>(false);
    const nonEventRolesRef = useRef<HTMLElement>(null);
    const [firstName, setFirstName] = useState<string>(config.currentUser?.firstName || '');
    const [lastName, setLastName] = useState<string>(config.currentUser?.lastName || '');
    const [email, setEmail] = useState<string>(config.currentUser?.email || '');
    const [phone, setPhone] = useState<string>('');
    const [holdsAdultRole, setHoldsAdultRole] = useState<boolean | null>(null);
    const [scoutsMembershipNumber, setScoutsMembershipNumber] = useState<string>('');
    const [holdsScoutsPvg, setHoldsScoutsPvg] = useState<VolunteerPvgStatus | ''>('');
    const [permitsQualifications, setPermitsQualifications] = useState<string[]>([]);
    const [permitsOtherDetails, setPermitsOtherDetails] = useState<string>('');
    const [maxPracticeEvents, setMaxPracticeEvents] = useState<string>('');
    const [maxQualifierEvents, setMaxQualifierEvents] = useState<string>('');
    const [maxTotalEvents, setMaxTotalEvents] = useState<string>('');
    const [availabilityByEventId, setAvailabilityByEventId] = useState<
        Record<number, VolunteerAvailabilityEntryDTO>
    >({});
    const [stageFilter, setStageFilter] = useState<string>('all');
    const [transportFilter, setTransportFilter] = useState<string>('all');
    const [awardFilter, setAwardFilter] = useState<string>('all');
    const [activeScope, setActiveScope] = useState<string>(config.scopeFilter || '');

    useEffect(() => {
        setActiveScope(config.scopeFilter || '');
    }, [config.scopeFilter]);

    const handleResetScope = () => {
        setActiveScope('');
        if (typeof window !== 'undefined' && window.location && window.history?.replaceState) {
            const url = new URL(window.location.href);
            if (url.searchParams.has('scope')) {
                url.searchParams.delete('scope');
                window.history.replaceState({}, '', `${url.pathname}${url.search}${url.hash}`);
            }
        }
    };

    const [validationErrors, setValidationErrors] = useState<string[]>([]);
    const [validationAttempted, setValidationAttempted] = useState<boolean>(false);
    const [submitting, setSubmitting] = useState<boolean>(false);
    const [submitError, setSubmitError] = useState<string>('');
    const [submitSuccess, setSubmitSuccess] = useState<VolunteerSignupResponseDTO | null>(null);

    const hydrateFormFromState = (state: VolunteerPortalStateDTO) => {
        if (state.events) {
            setEvents(state.events);
        }
        if (state.nonEventRoles && state.nonEventRoles.length > 0) {
            setNonEventRoles(state.nonEventRoles);
        }
        if (state.profile) {
            const p = state.profile;
            const roles = p.nonEventRoles || [];
            setSelectedNonEventRoles(roles);
            if (roles.length > 0) {
                setNonEventRolesExpanded(true);
            }
            setFirstName(p.firstName || '');
            setLastName(p.lastName || '');
            setEmail(p.email || '');
            setPhone(p.phone || '');
            setHoldsAdultRole(typeof p.holdsAdultRole === 'boolean' ? p.holdsAdultRole : null);
            setScoutsMembershipNumber(p.scoutsMembershipNumber || '');
            setHoldsScoutsPvg(p.holdsScoutsPvg || '');
            setPermitsQualifications(p.permitsQualifications || []);
            setPermitsOtherDetails(p.permitsOtherDetails || '');
            setMaxPracticeEvents(p.maxPracticeEvents != null ? String(p.maxPracticeEvents) : '');
            setMaxQualifierEvents(p.maxQualifierEvents != null ? String(p.maxQualifierEvents) : '');
            setMaxTotalEvents(p.maxTotalEvents != null ? String(p.maxTotalEvents) : '');
        }
        const map: Record<number, VolunteerAvailabilityEntryDTO> = {};
        (state.availability || []).forEach((entry) => {
            const isPartial = entry.status !== 'no' && entry.attendanceScope === 'partial';
            const rawDays = entry.partialDays ?? entry.partialDetails?.days ?? [];
            const rawOvernight =
                entry.partialOvernight ?? entry.partialDetails?.canStayOvernight ?? '';
            const rawNights = entry.partialNights ?? entry.partialDetails?.nights ?? [];
            map[entry.expeditionPostId] = {
                expeditionPostId: entry.expeditionPostId,
                status: entry.status,
                attendanceScope: entry.status === 'no' ? 'full' : entry.attendanceScope || 'full',
                partialDays: isPartial ? rawDays : [],
                partialNights: isPartial && rawOvernight !== 'no' ? rawNights : [],
                partialOvernight: isPartial ? rawOvernight : '',
                partialNotes: isPartial ? entry.partialNotes || '' : '',
            };
        });
        setAvailabilityByEventId(map);
    };

    useEffect(() => {
        let cancelled = false;

        async function loadPortalState() {
            setLoading(true);
            setLoadError('');
            try {
                const baseUrl = config.restUrl.replace(/\/+$/, '');
                const query = config.magicToken
                    ? `?token=${encodeURIComponent(config.magicToken)}`
                    : '';
                const res = await fetch(`${baseUrl}/volunteers/portal-state${query}`, {
                    headers: {
                        'X-WP-Nonce': config.nonce,
                    },
                });
                const data = (await res.json()) as VolunteerPortalStateDTO & { message?: string };
                if (!res.ok) {
                    if (
                        !cancelled &&
                        ((data && data.mode === 'invalid_token') ||
                            (res.status === 403 && Boolean(config.magicToken)))
                    ) {
                        setPortalState({
                            mode: 'invalid_token',
                            error: data?.error || data?.message,
                            profile: null,
                            availability: [],
                            events: [],
                            nonEventRoles,
                            accountExists: false,
                            emailMismatch: false,
                            magicTokenValid: false,
                        });
                        setLoading(false);
                        return;
                    }
                    throw new Error(data?.message || 'Unable to load volunteer portal.');
                }
                if (!cancelled) {
                    setPortalState(data);
                    hydrateFormFromState(data);
                }
            } catch (err) {
                if (!cancelled) {
                    setLoadError(
                        err instanceof Error ? err.message : 'Unable to load volunteer portal.'
                    );
                }
            } finally {
                if (!cancelled) {
                    setLoading(false);
                }
            }
        }

        loadPortalState();
        return () => {
            cancelled = true;
        };
    }, [config.restUrl, config.nonce, config.magicToken]);

    const handleToggleNonEventRole = (slug: string) => {
        setSelectedNonEventRoles((prev) =>
            prev.includes(slug) ? prev.filter((item) => item !== slug) : [...prev, slug]
        );
    };

    const handleTogglePermit = (slug: string) => {
        setPermitsQualifications((prev) =>
            prev.includes(slug) ? prev.filter((item) => item !== slug) : [...prev, slug]
        );
    };

    const handleChangeField = (
        field:
            | 'firstName'
            | 'lastName'
            | 'email'
            | 'phone'
            | 'scoutsMembershipNumber'
            | 'permitsOtherDetails',
        value: string
    ) => {
        switch (field) {
            case 'firstName':
                setFirstName(value);
                break;
            case 'lastName':
                setLastName(value);
                break;
            case 'email':
                setEmail(value);
                break;
            case 'phone':
                setPhone(value);
                break;
            case 'scoutsMembershipNumber':
                setScoutsMembershipNumber(value);
                break;
            case 'permitsOtherDetails':
                setPermitsOtherDetails(value);
                break;
        }
    };

    const handleChangeAdultRole = (holds: boolean) => {
        setHoldsAdultRole(holds);
        if (holds) {
            setHoldsScoutsPvg('');
        }
    };

    const handleChangeEventLimit = (
        field: 'maxPracticeEvents' | 'maxQualifierEvents' | 'maxTotalEvents',
        value: string
    ) => {
        switch (field) {
            case 'maxPracticeEvents':
                setMaxPracticeEvents(value);
                break;
            case 'maxQualifierEvents':
                setMaxQualifierEvents(value);
                break;
            case 'maxTotalEvents':
                setMaxTotalEvents(value);
                break;
        }
    };

    const parseOptionalLimit = (raw: string): number | null | 'invalid' => {
        const trimmed = raw.trim();
        if (trimmed === '') return null;
        if (!/^\d+$/.test(trimmed)) return 'invalid';
        return Number.parseInt(trimmed, 10);
    };

    const visibleEvents = useMemo(
        () =>
            filterVolunteerEvents(events, {
                stageFilter,
                transportFilter,
                awardFilter,
                scopeFilter: activeScope,
            }),
        [events, stageFilter, transportFilter, awardFilter, activeScope]
    );

    const visibleLimitFields = useMemo(
        () => getVisibleEventLimitFields(visibleEvents),
        [visibleEvents]
    );

    const eventLimitErrors = useMemo(() => {
        const errs: Partial<
            Record<'maxPracticeEvents' | 'maxQualifierEvents' | 'maxTotalEvents', string>
        > = {};
        if (
            visibleLimitFields.maxPracticeEvents &&
            parseOptionalLimit(maxPracticeEvents) === 'invalid'
        ) {
            errs.maxPracticeEvents = 'Max Practice events must be a whole number of 0 or greater.';
        }
        if (
            visibleLimitFields.maxQualifierEvents &&
            parseOptionalLimit(maxQualifierEvents) === 'invalid'
        ) {
            errs.maxQualifierEvents =
                'Max Qualifier events must be a whole number of 0 or greater.';
        }
        if (
            visibleLimitFields.maxTotalEvents &&
            parseOptionalLimit(maxTotalEvents) === 'invalid'
        ) {
            errs.maxTotalEvents = 'Max Total events overall must be a whole number of 0 or greater.';
        }
        return errs;
    }, [maxPracticeEvents, maxQualifierEvents, maxTotalEvents, visibleLimitFields]);

    const handleChangeEntry = (eventId: number, entry: VolunteerAvailabilityEntryDTO) => {
        setAvailabilityByEventId((prev) => ({
            ...prev,
            [eventId]: entry,
        }));
    };

    const handleBulkMarkRemainingNo = (visibleEventIds: number[]) => {
        setAvailabilityByEventId((prev) => {
            const next = { ...prev };
            visibleEventIds.forEach((eventId) => {
                if (!next[eventId]) {
                    next[eventId] = {
                        expeditionPostId: eventId,
                        status: 'no',
                        attendanceScope: 'full',
                        partialDays: [],
                        partialNights: [],
                        partialOvernight: '',
                        partialNotes: '',
                    };
                }
            });
            return next;
        });
    };

    const handleJumpToNonEventRoles = () => {
        setNonEventRolesExpanded(true);
        const scrollAndFocus = () => {
            const el = nonEventRolesRef.current;
            if (!el) return;
            if (typeof el.scrollIntoView === 'function') {
                el.scrollIntoView({ behavior: 'smooth', block: 'start' });
            }
            el.focus({ preventScroll: true });
        };
        if (typeof requestAnimationFrame === 'function') {
            requestAnimationFrame(scrollAndFocus);
        } else {
            setTimeout(scrollAndFocus, 0);
        }
    };

    const getPartialEntryError = (entry: VolunteerAvailabilityEntryDTO): string => {
        if (entry.status !== 'yes' && entry.status !== 'if_needed') return '';
        if (entry.attendanceScope !== 'partial') return '';
        const hasDays = Array.isArray(entry.partialDays) && entry.partialDays.length > 0;
        const hasNights = Array.isArray(entry.partialNights) && entry.partialNights.length > 0;
        const hasNotes = Boolean((entry.partialNotes || '').trim());
        if (hasDays || hasNights || hasNotes) return '';
        const evTitle =
            events.find((ev) => ev.id === entry.expeditionPostId)?.title ||
            `Expedition #${entry.expeditionPostId}`;
        return `Please select at least one day/overnight slot or enter notes for ${evTitle} (Some of it).`;
    };

    const partialErrorsByEventId = useMemo(() => {
        if (!validationAttempted) return {};
        const errs: Record<number, string> = {};
        Object.values(availabilityByEventId).forEach((entry) => {
            const msg = getPartialEntryError(entry);
            if (msg) {
                errs[entry.expeditionPostId] = msg;
            }
        });
        return errs;
    }, [validationAttempted, availabilityByEventId, events]);

    const validateForm = (): string[] => {
        const errs: string[] = [];
        Object.values(availabilityByEventId).forEach((entry) => {
            const partialMsg = getPartialEntryError(entry);
            if (partialMsg) {
                errs.push(partialMsg);
            }
        });
        if (!firstName.trim()) errs.push('First name is required.');
        if (!lastName.trim()) errs.push('Last name is required.');
        if (!email.trim()) errs.push('Email address is required.');
        if (holdsAdultRole === null) {
            errs.push('Please indicate whether you currently hold an adult role in Scouts.');
        }
        if (holdsAdultRole === true && !scoutsMembershipNumber.trim()) {
            errs.push('Scouts Membership Number is required when you hold an adult role in Scouts.');
        }
        if (holdsAdultRole === false && !holdsScoutsPvg) {
            errs.push('Please select your Scouts PVG status.');
        }
        const limitChecks: Array<[boolean, string, string]> = [
            [visibleLimitFields.maxPracticeEvents, 'Max Practice events', maxPracticeEvents],
            [visibleLimitFields.maxQualifierEvents, 'Max Qualifier events', maxQualifierEvents],
            [visibleLimitFields.maxTotalEvents, 'Max Total events overall', maxTotalEvents],
        ];
        limitChecks.forEach(([isVisible, label, raw]) => {
            if (isVisible && parseOptionalLimit(raw) === 'invalid') {
                errs.push(`${label} must be a whole number of 0 or greater.`);
            }
        });
        return errs;
    };

    const handleSubmit = async (e: React.FormEvent) => {
        e.preventDefault();
        setSubmitError('');
        setValidationAttempted(true);
        const errs = validateForm();
        if (errs.length > 0) {
            setValidationErrors(errs);
            return;
        }
        setValidationErrors([]);
        setSubmitting(true);

        const availabilityList: VolunteerAvailabilityEntryDTO[] = Object.values(
            availabilityByEventId
        ).map((entry) => {
            const isPartial = entry.status !== 'no' && entry.attendanceScope === 'partial';
            const partialDays = isPartial ? entry.partialDays || [] : [];
            const partialOvernight = isPartial ? entry.partialOvernight || '' : '';
            const partialNights =
                isPartial && partialOvernight !== 'no' ? entry.partialNights || [] : [];
            const partialNotes = isPartial ? (entry.partialNotes || '').trim() : '';
            const hasPartialDetails =
                partialDays.length > 0 || partialNights.length > 0 || partialOvernight !== '';
            return {
                expeditionPostId: entry.expeditionPostId,
                status: entry.status,
                attendanceScope: entry.status === 'no' ? 'full' : entry.attendanceScope,
                partialDays,
                partialNights,
                partialOvernight,
                partialNotes,
                partialDetails:
                    isPartial && hasPartialDetails
                        ? {
                              days: partialDays,
                              nights: partialNights,
                              canStayOvernight: partialOvernight,
                          }
                        : null,
            };
        });

        const derivedPathway: VolunteerPathway =
            availabilityList.length > 0 && selectedNonEventRoles.length > 0
                ? 'both'
                : selectedNonEventRoles.length > 0 && availabilityList.length === 0
                ? 'non_event'
                : 'expeditions';

        const parsedMaxPractice = parseOptionalLimit(maxPracticeEvents);
        const parsedMaxQualifier = parseOptionalLimit(maxQualifierEvents);
        const parsedMaxTotal = parseOptionalLimit(maxTotalEvents);

        const payload: VolunteerSignupPayloadDTO = {
            pathway: derivedPathway,
            firstName: firstName.trim(),
            lastName: lastName.trim(),
            email: email.trim(),
            phone: phone.trim(),
            holdsAdultRole: Boolean(holdsAdultRole),
            scoutsMembershipNumber: scoutsMembershipNumber.trim(),
            holdsScoutsPvg: holdsAdultRole === false ? (holdsScoutsPvg as VolunteerPvgStatus) : null,
            permitsQualifications,
            permitsOtherDetails: permitsOtherDetails.trim(),
            nonEventRoles: selectedNonEventRoles,
            maxPracticeEvents: parsedMaxPractice === 'invalid' ? null : parsedMaxPractice,
            maxQualifierEvents: parsedMaxQualifier === 'invalid' ? null : parsedMaxQualifier,
            maxTotalEvents: parsedMaxTotal === 'invalid' ? null : parsedMaxTotal,
            availability: availabilityList,
            ...(config.magicToken && !forceFreshForm ? { magicToken: config.magicToken } : {}),
        };

        try {
            const baseUrl = config.restUrl.replace(/\/+$/, '');
            const res = await fetch(`${baseUrl}/volunteers/signup`, {
                method: 'POST',
                headers: {
                    'Content-Type': 'application/json',
                    'X-WP-Nonce': config.nonce,
                },
                body: JSON.stringify(payload),
            });
            const data = (await res.json()) as VolunteerSignupResponseDTO & { message?: string };
            if (!res.ok || !data.success) {
                throw new Error(data?.message || 'Unable to save your volunteer submission.');
            }
            setSubmitSuccess(data);
            setIsEditingReturning(false);
            if (data.profile || data.availability) {
                setPortalState((prev) => ({
                    mode: 'returning',
                    profile: data.profile ?? prev?.profile ?? null,
                    availability: data.availability ?? availabilityList,
                    events,
                    nonEventRoles,
                    accountExists: data.accountExists,
                    emailMismatch: prev?.emailMismatch ?? false,
                    magicTokenValid: true,
                }));
            }
        } catch (err) {
            setSubmitError(
                err instanceof Error ? err.message : 'Unable to save your volunteer submission.'
            );
        } finally {
            setSubmitting(false);
        }
    };

    const { hasVisibleExpeditions, hasVisibleTraining } = useMemo(() => {
        let hasExp = false;
        let hasTrn = false;
        visibleEvents.forEach((ev) => {
            if (isTrainingEvent(ev.stage)) {
                hasTrn = true;
            } else {
                hasExp = true;
            }
        });
        return { hasVisibleExpeditions: hasExp, hasVisibleTraining: hasTrn };
    }, [visibleEvents]);

    if (loading) {
        return (
            <div className="ems-vp-container">
                <div className="ems-vp-loading" role="status">
                    Loading volunteer portal...
                </div>
            </div>
        );
    }

    if (loadError) {
        return (
            <div className="ems-vp-container">
                <div className="ems-vp-alert ems-vp-alert-error" role="alert">
                    {loadError}
                </div>
            </div>
        );
    }

    const showReturningView =
        !forceFreshForm &&
        !isEditingReturning &&
        !submitSuccess &&
        portalState &&
        (portalState.mode === 'returning' || portalState.mode === 'invalid_token');

    if (showReturningView && portalState) {
        return (
            <div className="ems-vp-container">
                <ReturningPortalView
                    state={portalState}
                    config={config}
                    onStartEditing={() => setIsEditingReturning(true)}
                    onStartFresh={() => {
                        setForceFreshForm(true);
                        setHasSkippedLogin(true);
                        setPortalState((prev) => (prev ? { ...prev, mode: 'new' } : null));
                    }}
                />
            </div>
        );
    }

    if (submitSuccess) {
        return (
            <div className="ems-vp-container">
                <div className="ems-vp-success-card" role="status">
                    <h2>
                        {submitSuccess.isUpdate
                            ? 'Volunteer Availability Updated'
                            : 'Thank You for Volunteering!'}
                    </h2>
                    <p>
                        {submitSuccess.message ||
                            'Your details and availability have been recorded, and a confirmation email has been sent.'}{' '}
                        Your confirmation email includes your personal update link (and an updated
                        calendar .ics file if you selected expedition dates). Questions? Contact{' '}
                        <a
                            href="mailto:expeditions@sesscouts.org.uk"
                            className="ems-vp-inline-link"
                        >
                            expeditions@sesscouts.org.uk
                        </a>
                        .
                    </p>

                    {(maxPracticeEvents.trim() !== '' ||
                        maxQualifierEvents.trim() !== '' ||
                        maxTotalEvents.trim() !== '') && (
                        <div className="ems-vp-summary-block">
                            <h3 className="ems-vp-subsection-title">Saved Event Limit Preferences</h3>
                            <ul className="ems-vp-summary-list">
                                {maxPracticeEvents.trim() !== '' && (
                                    <li>
                                        <strong>Max Practice events:</strong>{' '}
                                        {maxPracticeEvents.trim()}
                                    </li>
                                )}
                                {maxQualifierEvents.trim() !== '' && (
                                    <li>
                                        <strong>Max Qualifier events:</strong>{' '}
                                        {maxQualifierEvents.trim()}
                                    </li>
                                )}
                                {maxTotalEvents.trim() !== '' && (
                                    <li>
                                        <strong>Max Total events:</strong> {maxTotalEvents.trim()}
                                    </li>
                                )}
                            </ul>
                        </div>
                    )}

                    {!config.currentUser && (
                        <div className="ems-vp-alert ems-vp-alert-info">
                            {submitSuccess.accountExists ? (
                                <>
                                    An account already exists for <strong>{email}</strong>.{' '}
                                    <a href={config.loginUrl} className="ems-vp-inline-link">
                                        Sign in
                                    </a>{' '}
                                    to manage your availability anytime.
                                </>
                            ) : (
                                <>
                                    Want to manage your availability anytime?{' '}
                                    <a href={config.registerUrl} className="ems-vp-inline-link">
                                        Create an account
                                    </a>{' '}
                                    using <strong>{email}</strong>.
                                </>
                            )}
                        </div>
                    )}

                    <div className="ems-vp-success-actions">
                        <button
                            type="button"
                            className="ems-vp-btn ems-vp-btn-primary"
                            onClick={() => {
                                setSubmitSuccess(null);
                                setIsEditingReturning(false);
                                setForceFreshForm(false);
                            }}
                        >
                            View Saved Summary
                        </button>
                        <button
                            type="button"
                            className="ems-vp-btn ems-vp-btn-secondary"
                            onClick={() => {
                                setSubmitSuccess(null);
                                setIsEditingReturning(true);
                            }}
                        >
                            Edit Submission
                        </button>
                    </div>
                </div>
            </div>
        );
    }

    const showLoggedOutGate =
        !config.currentUser && !isEditingReturning && !hasSkippedLogin && !forceFreshForm;

    if (showLoggedOutGate) {
        return (
            <div className="ems-vp-container">
                <header className="ems-vp-header">
                    <h1 className="ems-vp-title">Volunteer Sign-Up &amp; Availability</h1>
                    <p className="ems-vp-subtitle">
                        Support South East Scotland Scouts DofE &amp; Expedition weekends or behind-the-scenes roles.
                    </p>
                </header>

                <LoggedOutLoginGate
                    loginUrl={config.loginUrl}
                    osmLogoUrl={config.osmLogoUrl}
                    onSkipLogin={() => setHasSkippedLogin(true)}
                />
            </div>
        );
    }

    const expeditionsStep = hasVisibleExpeditions ? 1 : 0;
    const trainingStep = hasVisibleTraining ? (hasVisibleExpeditions ? 2 : 1) : 0;
    const nonEventRolesStep = (hasVisibleExpeditions ? 1 : 0) + (hasVisibleTraining ? 1 : 0) + 1;
    const complianceStep = nonEventRolesStep + 1;

    return (
        <div className="ems-vp-container">
            {!config.currentUser && !isEditingReturning && (
                <LoggedOutLoginGate
                    compact
                    loginUrl={config.loginUrl}
                    osmLogoUrl={config.osmLogoUrl}
                    onSkipLogin={() => setHasSkippedLogin(true)}
                />
            )}

            <header className="ems-vp-header">
                <h1 className="ems-vp-title">Volunteer Sign-Up &amp; Availability</h1>
                <p className="ems-vp-subtitle">
                    Support South East Scotland Scouts DofE &amp; Expedition weekends or behind-the-scenes roles.
                </p>
                <div className="ems-vp-skip-bar">
                    <button
                        type="button"
                        className="ems-vp-skip-link"
                        onClick={handleJumpToNonEventRoles}
                    >
                        Not looking for expedition weekends? Go to non-expedition roles →
                    </button>
                </div>
            </header>

            <form onSubmit={handleSubmit} className="ems-vp-form" noValidate>
                <AvailabilityMatrix
                    events={events}
                    availabilityByEventId={availabilityByEventId}
                    onChangeEntry={handleChangeEntry}
                    onBulkMarkRemainingNo={handleBulkMarkRemainingNo}
                    pluginUrl={config.pluginUrl}
                    partialErrorsByEventId={partialErrorsByEventId}
                    maxPracticeEvents={maxPracticeEvents}
                    maxQualifierEvents={maxQualifierEvents}
                    maxTotalEvents={maxTotalEvents}
                    eventLimitErrors={eventLimitErrors}
                    onChangeEventLimit={handleChangeEventLimit}
                    stageFilter={stageFilter}
                    transportFilter={transportFilter}
                    awardFilter={awardFilter}
                    onChangeStageFilter={setStageFilter}
                    onChangeTransportFilter={setTransportFilter}
                    onChangeAwardFilter={setAwardFilter}
                    activeScope={activeScope}
                    onResetScope={handleResetScope}
                    expeditionsStep={expeditionsStep || 1}
                    trainingStep={trainingStep || 2}
                />

                <NonEventRolesPicker
                    roles={nonEventRoles}
                    selectedSlugs={selectedNonEventRoles}
                    onToggle={handleToggleNonEventRole}
                    isExpanded={nonEventRolesExpanded}
                    onToggleExpand={() => setNonEventRolesExpanded((prev) => !prev)}
                    sectionRef={nonEventRolesRef}
                    stepNumber={nonEventRolesStep}
                />

                <ComplianceForm
                    firstName={firstName}
                    lastName={lastName}
                    email={email}
                    phone={phone}
                    holdsAdultRole={holdsAdultRole}
                    scoutsMembershipNumber={scoutsMembershipNumber}
                    holdsScoutsPvg={holdsScoutsPvg}
                    permitsQualifications={permitsQualifications}
                    permitsOtherDetails={permitsOtherDetails}
                    onChangeField={handleChangeField}
                    onChangeAdultRole={handleChangeAdultRole}
                    onChangePvg={setHoldsScoutsPvg}
                    onTogglePermit={handleTogglePermit}
                    emailReadOnly={isEditingReturning}
                    stepNumber={complianceStep}
                />

                {validationErrors.length > 0 && (
                    <div className="ems-vp-alert ems-vp-alert-error" role="alert">
                        <strong>Please fix the following before submitting:</strong>
                        <ul>
                            {validationErrors.map((err) => (
                                <li key={err}>{err}</li>
                            ))}
                        </ul>
                    </div>
                )}

                {submitError && (
                    <div className="ems-vp-alert ems-vp-alert-error" role="alert">
                        {submitError}
                    </div>
                )}

                <div className="ems-vp-submit-row">
                    {isEditingReturning && (
                        <button
                            type="button"
                            className="ems-vp-btn ems-vp-btn-secondary"
                            onClick={() => setIsEditingReturning(false)}
                        >
                            Cancel
                        </button>
                    )}
                    <button
                        type="submit"
                        disabled={submitting}
                        className="ems-vp-btn ems-vp-btn-primary ems-vp-btn-lg"
                    >
                        {submitting
                            ? 'Saving...'
                            : isEditingReturning
                            ? 'Update Availability'
                            : 'Submit Volunteer Availability'}
                    </button>
                </div>
            </form>
        </div>
    );
};
