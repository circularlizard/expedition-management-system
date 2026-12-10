import React, { useEffect, useMemo, useState } from 'react';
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
import { NonEventRolesPicker } from './NonEventRolesPicker';
import { PathwaySelector } from './PathwaySelector';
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
    return {
        restUrl: merged.restUrl || '/wp-json/ems/v1',
        nonce: merged.nonce || '',
        portalUrl: merged.portalUrl || '',
        loginUrl: merged.loginUrl || '/wp-login.php',
        registerUrl: merged.registerUrl || '/wp-login.php?action=register',
        currentUser: merged.currentUser ?? null,
        magicToken: merged.magicToken || '',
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

    const [events, setEvents] = useState<VolunteerPortalEventDTO[]>([]);
    const [nonEventRoles, setNonEventRoles] = useState<VolunteerNonEventRoleDTO[]>(
        config.nonEventRoles
    );

    // Form state
    const [pathway, setPathway] = useState<VolunteerPathway>('expeditions');
    const [selectedNonEventRoles, setSelectedNonEventRoles] = useState<string[]>([]);
    const [firstName, setFirstName] = useState<string>(config.currentUser?.firstName || '');
    const [lastName, setLastName] = useState<string>(config.currentUser?.lastName || '');
    const [email, setEmail] = useState<string>(config.currentUser?.email || '');
    const [phone, setPhone] = useState<string>('');
    const [holdsAdultRole, setHoldsAdultRole] = useState<boolean | null>(null);
    const [scoutsMembershipNumber, setScoutsMembershipNumber] = useState<string>('');
    const [holdsScoutsPvg, setHoldsScoutsPvg] = useState<VolunteerPvgStatus | ''>('');
    const [permitsQualifications, setPermitsQualifications] = useState<string[]>([]);
    const [permitsOtherDetails, setPermitsOtherDetails] = useState<string>('');
    const [availabilityByEventId, setAvailabilityByEventId] = useState<
        Record<number, VolunteerAvailabilityEntryDTO>
    >({});

    const [validationErrors, setValidationErrors] = useState<string[]>([]);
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
            setPathway(p.pathway || 'expeditions');
            setSelectedNonEventRoles(p.nonEventRoles || []);
            setFirstName(p.firstName || '');
            setLastName(p.lastName || '');
            setEmail(p.email || '');
            setPhone(p.phone || '');
            setHoldsAdultRole(typeof p.holdsAdultRole === 'boolean' ? p.holdsAdultRole : null);
            setScoutsMembershipNumber(p.scoutsMembershipNumber || '');
            setHoldsScoutsPvg(p.holdsScoutsPvg || '');
            setPermitsQualifications(p.permitsQualifications || []);
            setPermitsOtherDetails(p.permitsOtherDetails || '');
        }
        const map: Record<number, VolunteerAvailabilityEntryDTO> = {};
        (state.availability || []).forEach((entry) => {
            map[entry.expeditionPostId] = {
                expeditionPostId: entry.expeditionPostId,
                status: entry.status,
                attendanceScope: entry.attendanceScope || 'full',
                partialNotes: entry.status === 'no' ? '' : entry.partialNotes || '',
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
                        partialNotes: '',
                    };
                }
            });
            return next;
        });
    };

    const validateForm = (): string[] => {
        const errs: string[] = [];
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
        if (pathway === 'non_event' && selectedNonEventRoles.length === 0) {
            errs.push('Please select at least one non-event support role.');
        }
        return errs;
    };

    const handleSubmit = async (e: React.FormEvent) => {
        e.preventDefault();
        setSubmitError('');
        const errs = validateForm();
        if (errs.length > 0) {
            setValidationErrors(errs);
            return;
        }
        setValidationErrors([]);
        setSubmitting(true);

        const availabilityList: VolunteerAvailabilityEntryDTO[] =
            pathway === 'non_event'
                ? []
                : Object.values(availabilityByEventId).map((entry) => ({
                      expeditionPostId: entry.expeditionPostId,
                      status: entry.status,
                      attendanceScope: entry.status === 'no' ? 'full' : entry.attendanceScope,
                      partialNotes:
                          entry.status === 'no' || entry.attendanceScope !== 'partial'
                              ? ''
                              : (entry.partialNotes || '').trim(),
                  }));

        const payload: VolunteerSignupPayloadDTO = {
            pathway,
            firstName: firstName.trim(),
            lastName: lastName.trim(),
            email: email.trim(),
            phone: phone.trim(),
            holdsAdultRole: Boolean(holdsAdultRole),
            scoutsMembershipNumber: scoutsMembershipNumber.trim(),
            holdsScoutsPvg: holdsAdultRole === false ? (holdsScoutsPvg as VolunteerPvgStatus) : null,
            permitsQualifications,
            permitsOtherDetails: permitsQualifications.includes('other')
                ? permitsOtherDetails.trim()
                : '',
            nonEventRoles: selectedNonEventRoles,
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
                            'Your details and availability have been recorded, and a confirmation email has been sent.'}
                    </p>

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

    const showExpeditionMatrix = pathway === 'expeditions' || pathway === 'both';

    return (
        <div className="ems-vp-container">
            {!config.currentUser && !isEditingReturning && (
                <div className="ems-vp-login-banner">
                    <span>
                        Already volunteered before?{' '}
                        <a href={config.loginUrl} className="ems-vp-inline-link">
                            Sign in
                        </a>{' '}
                        to load your saved profile, or continue below without signing in.
                    </span>
                </div>
            )}

            <header className="ems-vp-header">
                <h1 className="ems-vp-title">Volunteer Sign-Up &amp; Availability</h1>
                <p className="ems-vp-subtitle">
                    Support South East Scotland Scouts DofE &amp; Expedition weekends or behind-the-scenes roles.
                </p>
            </header>

            <form onSubmit={handleSubmit} className="ems-vp-form" noValidate>
                <PathwaySelector value={pathway} onChange={setPathway} />

                <NonEventRolesPicker
                    roles={nonEventRoles}
                    selectedSlugs={selectedNonEventRoles}
                    onToggle={handleToggleNonEventRole}
                    required={pathway === 'non_event'}
                />

                {showExpeditionMatrix && (
                    <AvailabilityMatrix
                        events={events}
                        availabilityByEventId={availabilityByEventId}
                        onChangeEntry={handleChangeEntry}
                        onBulkMarkRemainingNo={handleBulkMarkRemainingNo}
                    />
                )}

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
