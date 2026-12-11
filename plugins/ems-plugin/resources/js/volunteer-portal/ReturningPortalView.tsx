import React, { useState } from 'react';
import type {
    VolunteerAvailabilityEntryDTO,
    VolunteerPortalConfigDTO,
    VolunteerPortalEventDTO,
    VolunteerPortalStateDTO,
} from '@seee/contracts';

import {
    formatAwardLevel,
    formatExpeditionDateRange,
    formatExpeditionDateTimeRange,
    formatStageLabel,
    getAwardKey,
    getStageKey,
} from './dateUtils';

export interface ReturningPortalViewProps {
    state: VolunteerPortalStateDTO;
    config: VolunteerPortalConfigDTO;
    onStartEditing: () => void;
    onStartFresh: () => void;
}

export const ReturningPortalView: React.FC<ReturningPortalViewProps> = ({
    state,
    config,
    onStartEditing,
    onStartFresh,
}) => {
    const [showOtherExpeditions, setShowOtherExpeditions] = useState<boolean>(false);

    if (state.mode === 'invalid_token') {
        return (
            <div className="ems-vp-returning">
                <div className="ems-vp-alert ems-vp-alert-error" role="alert">
                    <h2>Invalid or Expired Link</h2>
                    <p>
                        {state.error ||
                            'This volunteer portal link is invalid, tampered with, or has expired.'}
                    </p>
                    <div className="ems-vp-alert-actions">
                        {config.loginUrl && (
                            <a href={config.loginUrl} className="ems-vp-btn ems-vp-btn-primary">
                                Sign In
                            </a>
                        )}
                        <button
                            type="button"
                            className="ems-vp-btn ems-vp-btn-secondary"
                            onClick={onStartFresh}
                        >
                            Submit New Volunteer Form
                        </button>
                    </div>
                </div>
            </div>
        );
    }

    const profile = state.profile;
    const eventsById = new Map<number, VolunteerPortalEventDTO>();
    state.events.forEach((ev) => eventsById.set(ev.id, ev));

    const availabilityByEventId = new Map<number, VolunteerAvailabilityEntryDTO>();
    state.availability.forEach((entry) =>
        availabilityByEventId.set(entry.expeditionPostId, entry)
    );

    const availableEntries: Array<{
        entry: VolunteerAvailabilityEntryDTO;
        event: VolunteerPortalEventDTO | undefined;
    }> = state.availability
        .filter((entry) => entry.status === 'yes' || entry.status === 'if_needed')
        .map((entry) => ({
            entry,
            event: eventsById.get(entry.expeditionPostId),
        }));

    const availableEventIds = new Set(
        availableEntries.map((item) => item.entry.expeditionPostId)
    );
    const otherEvents = state.events.filter((ev) => !availableEventIds.has(ev.id));
    const enabledNonEventRoles = state.nonEventRoles.filter((role) => role.enabled !== false);

    const signedUpCount = availableEntries.length;
    const otherCount = otherEvents.length;
    const supportRolesCount = enabledNonEventRoles.length;
    const expeditionNoun = signedUpCount === 1 ? 'expedition' : 'expeditions';
    const otherNoun = otherCount === 1 ? 'expedition' : 'expeditions';
    const supportRolesLabel =
        supportRolesCount > 0
            ? `${supportRolesCount} behind-the-scenes support ${supportRolesCount === 1 ? 'role' : 'roles'}`
            : 'behind-the-scenes support roles';

    return (
        <div className="ems-vp-returning">
            {state.emailMismatch && (
                <div className="ems-vp-alert ems-vp-alert-warning" role="alert">
                    <strong>Separate Account Notice:</strong> You are currently signed in as{' '}
                    <strong>{config.currentUser?.email}</strong>, which does not match this
                    volunteer record ({profile?.email}). These records are treated as separate users
                    and will not be merged automatically.
                </div>
            )}

            {!config.currentUser && (
                <div className="ems-vp-alert ems-vp-alert-info">
                    {state.accountExists ? (
                        <>
                            <strong>Account Found:</strong> An account already exists for{' '}
                            <strong>{profile?.email}</strong>.{' '}
                            <a href={config.loginUrl} className="ems-vp-inline-link">
                                Sign in to manage your profile
                            </a>
                            .
                        </>
                    ) : (
                        <>
                            <strong>Create an Account:</strong> You do not have a portal account yet
                            for <strong>{profile?.email}</strong>.{' '}
                            <a href={config.registerUrl} className="ems-vp-inline-link">
                                Create an account
                            </a>{' '}
                            to access your availability anytime without needing a magic link.
                        </>
                    )}
                </div>
            )}

            <section className="ems-vp-section">
                <div className="ems-vp-returning-header">
                    <div>
                        <h2 className="ems-vp-section-title">Welcome back</h2>
                        <p className="ems-vp-section-help ems-vp-returning-summary">
                            You&apos;re signed up for {signedUpCount} {expeditionNoun} ·{' '}
                            {otherCount > 0
                                ? `${otherCount} other upcoming ${otherNoun} and ${supportRolesLabel} are also available`
                                : `${supportRolesLabel.charAt(0).toUpperCase() + supportRolesLabel.slice(1)} are also available`}
                        </p>
                    </div>
                    <button
                        type="button"
                        className="ems-vp-btn ems-vp-btn-primary"
                        onClick={onStartEditing}
                    >
                        Edit &amp; Update Availability
                    </button>
                </div>

                {profile &&
                    (profile.maxPracticeEvents != null ||
                        profile.maxQualifierEvents != null ||
                        profile.maxTotalEvents != null) && (
                        <div className="ems-vp-summary-block">
                            <h3 className="ems-vp-subsection-title">Event Limit Preferences</h3>
                            <ul className="ems-vp-summary-list">
                                {profile.maxPracticeEvents != null && (
                                    <li>
                                        <strong>Max Practice events:</strong>{' '}
                                        {profile.maxPracticeEvents}
                                    </li>
                                )}
                                {profile.maxQualifierEvents != null && (
                                    <li>
                                        <strong>Max Qualifier events:</strong>{' '}
                                        {profile.maxQualifierEvents}
                                    </li>
                                )}
                                {profile.maxTotalEvents != null && (
                                    <li>
                                        <strong>Max Total events:</strong>{' '}
                                        {profile.maxTotalEvents}
                                    </li>
                                )}
                            </ul>
                        </div>
                    )}

                {profile && profile.nonEventRoles.length > 0 && (
                    <div className="ems-vp-summary-block">
                        <h3 className="ems-vp-subsection-title">Selected Non-Event Roles</h3>
                        <ul className="ems-vp-summary-list">
                            {profile.nonEventRoles.map((slug) => {
                                const role = state.nonEventRoles.find((r) => r.slug === slug);
                                return <li key={slug}>{role ? role.label : slug}</li>;
                            })}
                        </ul>
                    </div>
                )}

                <div className="ems-vp-summary-block">
                    <h3 className="ems-vp-subsection-title">
                        Your Available / If-Needed Expeditions
                    </h3>
                    {availableEntries.length === 0 ? (
                        <p className="ems-vp-empty">
                            You have not marked any upcoming expeditions as Yes or If Needed.
                        </p>
                    ) : (
                        <div className="ems-vp-event-details-list">
                            {availableEntries.map(({ entry, event }) => {
                                const awardKey = getAwardKey(event?.awardLevel);
                                const awardLabel = formatAwardLevel(event?.awardLevel);
                                const dateTimeRange = event
                                    ? formatExpeditionDateTimeRange(
                                          event.startDate,
                                          event.startTime,
                                          event.endDate,
                                          event.endTime
                                      )
                                    : '';
                                const displayLocation = event
                                    ? (event.generalLocation || event.location || '').trim()
                                    : '';
                                const selectedNights =
                                    entry.partialNights ?? entry.partialDetails?.nights ?? [];
                                const overnightPref =
                                    entry.partialOvernight ??
                                    entry.partialDetails?.canStayOvernight ??
                                    '';
                                const overnightLabel =
                                    overnightPref === 'yes'
                                        ? 'Yes, can stay overnight'
                                        : overnightPref === 'no'
                                        ? 'No, daytime only'
                                        : overnightPref === 'unsure'
                                        ? 'Unsure'
                                        : '';
                                const stageKey = getStageKey(event?.stage);
                                const stageLabel = formatStageLabel(event?.stage);
                                return (
                                    <article
                                        key={entry.expeditionPostId}
                                        className={`ems-vp-event-detail-card${
                                            stageKey !== 'default' ? ` ems-vp-stage--${stageKey}` : ''
                                        }`}
                                    >
                                        {event && (
                                            <div className={`ems-vp-event-date-panel ems-vp-award--${awardKey}`}>
                                                <div className="ems-vp-award-header">
                                                    {awardLabel && (
                                                        <span className={`ems-vp-award-pill ems-vp-award-pill--${awardKey}`}>
                                                            {awardLabel}
                                                        </span>
                                                    )}
                                                </div>
                                                <strong className="ems-vp-event-date-range">
                                                    {formatExpeditionDateRange(
                                                        event.startDate,
                                                        event.endDate
                                                    )}
                                                </strong>
                                            </div>
                                        )}
                                        <div className="ems-vp-event-detail-body">
                                            <div className="ems-vp-event-header">
                                                {stageLabel && (
                                                    <span
                                                        className={`ems-vp-badge ems-vp-badge-stage ems-vp-badge-stage--${stageKey}`}
                                                    >
                                                        {stageLabel}
                                                    </span>
                                                )}
                                                {event?.code && (
                                                    <span className="ems-vp-badge ems-vp-badge-code">
                                                        {event.code}
                                                    </span>
                                                )}
                                                <span
                                                    className={`ems-vp-badge ems-vp-badge-status-${entry.status}`}
                                                >
                                                    {entry.status === 'yes' ? 'Yes' : 'If Needed'},{' '}
                                                    {entry.attendanceScope === 'partial'
                                                        ? 'some of it'
                                                        : 'entire event'}
                                                </span>
                                            </div>
                                            <h4 className="ems-vp-event-title">
                                                {event ? event.title : `Expedition #${entry.expeditionPostId}`}
                                            </h4>
                                            {event && (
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
                                                    {event.transportMode && (
                                                        <span>{event.transportMode}</span>
                                                    )}
                                                </div>
                                            )}
                                            {event?.details && (
                                                <p className="ems-vp-event-description">{event.details}</p>
                                            )}
                                            {entry.attendanceScope === 'partial' &&
                                                ((entry.partialDays && entry.partialDays.length > 0) ||
                                                    selectedNights.length > 0 ||
                                                    overnightLabel ||
                                                    entry.partialNotes) && (
                                                    <div className="ems-vp-partial-note-display">
                                                        {entry.partialDays && entry.partialDays.length > 0 && (
                                                            <p>
                                                                <strong>Selected days:</strong>{' '}
                                                                {entry.partialDays.join(', ')}
                                                            </p>
                                                        )}
                                                        {selectedNights.length > 0 && (
                                                            <p>
                                                                <strong>Selected nights:</strong>{' '}
                                                                {selectedNights.join(', ')}
                                                            </p>
                                                        )}
                                                        {overnightLabel && (
                                                            <p>
                                                                <strong>Overnight availability:</strong>{' '}
                                                                {overnightLabel}
                                                            </p>
                                                        )}
                                                        {entry.partialNotes && (
                                                            <p>
                                                                <strong>Partial attendance note:</strong>{' '}
                                                                {entry.partialNotes}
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
                </div>

                {otherEvents.length > 0 && (
                    <div className="ems-vp-summary-block ems-vp-other-expeditions">
                        <button
                            type="button"
                            className="ems-vp-other-toggle"
                            aria-expanded={showOtherExpeditions}
                            aria-controls="ems-vp-other-expeditions-list"
                            onClick={() => setShowOtherExpeditions((prev) => !prev)}
                        >
                            <span className="ems-vp-other-toggle-title">
                                Other Upcoming Expeditions ({otherEvents.length})
                            </span>
                            <span className="ems-vp-other-toggle-hint">
                                {showOtherExpeditions ? 'Hide' : 'Show'}
                            </span>
                        </button>
                        {showOtherExpeditions && (
                            <div
                                id="ems-vp-other-expeditions-list"
                                className="ems-vp-event-details-list ems-vp-other-list"
                            >
                                {otherEvents.map((event) => {
                                    const savedEntry = availabilityByEventId.get(event.id);
                                    const statusLabel =
                                        savedEntry?.status === 'no' ? 'No' : 'Not selected';
                                    const awardKey = getAwardKey(event.awardLevel);
                                    const awardLabel = formatAwardLevel(event.awardLevel);
                                    const dateTimeRange = formatExpeditionDateTimeRange(
                                        event.startDate,
                                        event.startTime,
                                        event.endDate,
                                        event.endTime
                                    );
                                    const displayLocation = (
                                        event.generalLocation ||
                                        event.location ||
                                        ''
                                    ).trim();
                                    const stageKey = getStageKey(event.stage);
                                    const stageLabel = formatStageLabel(event.stage);
                                    return (
                                        <article
                                            key={event.id}
                                            className={`ems-vp-event-detail-card ems-vp-other-event-card${
                                                stageKey !== 'default'
                                                    ? ` ems-vp-stage--${stageKey}`
                                                    : ''
                                            }`}
                                        >
                                            <div
                                                className={`ems-vp-event-date-panel ems-vp-award--${awardKey} is-muted`}
                                            >
                                                <div className="ems-vp-award-header">
                                                    {awardLabel && (
                                                        <span
                                                            className={`ems-vp-award-pill ems-vp-award-pill--${awardKey}`}
                                                        >
                                                            {awardLabel}
                                                        </span>
                                                    )}
                                                </div>
                                                <strong className="ems-vp-event-date-range">
                                                    {formatExpeditionDateRange(
                                                        event.startDate,
                                                        event.endDate
                                                    )}
                                                </strong>
                                            </div>
                                            <div className="ems-vp-event-detail-body">
                                                <div className="ems-vp-event-header">
                                                    {stageLabel && (
                                                        <span
                                                            className={`ems-vp-badge ems-vp-badge-stage ems-vp-badge-stage--${stageKey}`}
                                                        >
                                                            {stageLabel}
                                                        </span>
                                                    )}
                                                    {event.code && (
                                                        <span className="ems-vp-badge ems-vp-badge-code">
                                                            {event.code}
                                                        </span>
                                                    )}
                                                    <span className="ems-vp-badge ems-vp-badge-muted">
                                                        {statusLabel}
                                                    </span>
                                                </div>
                                                <h4 className="ems-vp-event-title">{event.title}</h4>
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
                                                    {event.transportMode && (
                                                        <span>{event.transportMode}</span>
                                                    )}
                                                </div>
                                            </div>
                                        </article>
                                    );
                                })}
                            </div>
                        )}
                    </div>
                )}

                <div className="ems-vp-summary-block ems-vp-support-roles-prompt">
                    <p className="ems-vp-support-roles-prompt-text">
                        <strong>Non-Expedition &amp; Support Roles:</strong>{' '}
                        {supportRolesCount > 0
                            ? `${supportRolesCount} behind-the-scenes ${supportRolesCount === 1 ? 'role is' : 'roles are'} available across the season.`
                            : 'Behind-the-scenes support roles are also available across the season.'}{' '}
                        <button
                            type="button"
                            className="ems-vp-inline-link-btn"
                            onClick={onStartEditing}
                        >
                            Explore via Edit &amp; Update Availability →
                        </button>
                    </p>
                </div>
            </section>
        </div>
    );
};
