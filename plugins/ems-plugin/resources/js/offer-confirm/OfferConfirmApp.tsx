import React, { useEffect, useState } from 'react';
import {
    CodeTokens,
    formatChangeResponseNotice,
    formatOrdinalDate,
    RichTextContent,
} from '../shared/offerFormatUtils';
import { OfferAction, OfferConfirmConfig, OfferRespondResponseDTO, PublicOfferTokenDTO } from './types';

function getConfig(): OfferConfirmConfig {
    const win = window as unknown as { emsOfferConfirmConfig?: Partial<OfferConfirmConfig> };
    return {
        restUrl: win.emsOfferConfirmConfig?.restUrl || '/wp-json/ems/v1',
        portalUrl: win.emsOfferConfirmConfig?.portalUrl || '/expedition-portal/',
    };
}

function parseQueryParams(): { token: string; initialAction: OfferAction | null } {
    const params = new URLSearchParams(window.location.search);
    const token = (params.get('t') || '').trim();
    const rawAction = (params.get('action') || '').trim().toLowerCase();
    const initialAction: OfferAction | null =
        rawAction === 'accept' || rawAction === 'query' || rawAction === 'decline'
            ? rawAction
            : null;
    return { token, initialAction };
}

function formatOfferStatus(status: string): string {
    switch ((status || '').toLowerCase()) {
        case 'accepted':
            return 'Accepted';
        case 'queried':
            return 'Query Sent';
        case 'declined':
            return 'Declined';
        default:
            return 'Pending Response';
    }
}

function formatCapitalized(val?: string | null): string {
    const s = (val || '').trim();
    if (!s) return 'Not specified';
    if (s.toLowerCase() === 'foot' || s.toLowerCase() === 'hillwalking') return 'Hillwalking';
    return s.charAt(0).toUpperCase() + s.slice(1).toLowerCase();
}

export const OfferConfirmApp: React.FC = () => {
    const config = getConfig();
    const [{ token, initialAction }] = useState(() => parseQueryParams());

    const [loading, setLoading] = useState<boolean>(Boolean(token));
    const [fetchError, setFetchError] = useState<string | null>(
        token ? null : 'This offer link is missing a security token. Please use the link from your Place Offer email or sign in to the Expedition Portal.'
    );
    const [offer, setOffer] = useState<PublicOfferTokenDTO | null>(null);
    const [selectedAction, setSelectedAction] = useState<OfferAction | null>(initialAction);
    const [declarationAccepted, setDeclarationAccepted] = useState<boolean>(false);
    const [note, setNote] = useState<string>('');
    const [submitting, setSubmitting] = useState<boolean>(false);
    const [submitError, setSubmitError] = useState<string | null>(null);
    const [submittedResult, setSubmittedResult] = useState<OfferRespondResponseDTO | null>(null);

    useEffect(() => {
        if (!token) {
            return;
        }

        let cancelled = false;
        setLoading(true);
        setFetchError(null);

        fetch(`${config.restUrl}/public/offer-token?t=${encodeURIComponent(token)}`, {
            method: 'GET',
        })
            .then(async (res) => {
                const data = await res.json().catch(() => ({}));
                if (!res.ok) {
                    throw new Error(data?.message || 'Unable to load this expedition place offer.');
                }
                return data as PublicOfferTokenDTO;
            })
            .then((data) => {
                if (!cancelled) {
                    setOffer(data);
                    setLoading(false);
                }
            })
            .catch((err: unknown) => {
                if (!cancelled) {
                    const msg = err instanceof Error ? err.message : 'Unable to load this expedition place offer.';
                    setFetchError(msg);
                    setLoading(false);
                }
            });

        return () => {
            cancelled = true;
        };
    }, [token, config.restUrl]);

    const handleActionChange = (next: OfferAction) => {
        setSelectedAction(next);
        setSubmitError(null);
        if (next !== 'accept') {
            setDeclarationAccepted(false);
        }
    };

    const canRespond = (offerData: PublicOfferTokenDTO): boolean => {
        if (offerData.actor_role === 'explorer') {
            return false;
        }
        return Boolean(offerData.can_respond) && !offerData.is_expired && !offerData.is_superseded;
    };

    const canSubmit = (): boolean => {
        if (!offer || !canRespond(offer) || !selectedAction || submitting) {
            return false;
        }
        if (selectedAction === 'accept') {
            return declarationAccepted;
        }
        if (selectedAction === 'query') {
            return note.trim().length > 0;
        }
        return true;
    };

    const handleSubmit = async (e: React.FormEvent) => {
        e.preventDefault();
        if (!canSubmit() || !selectedAction) return;

        setSubmitting(true);
        setSubmitError(null);

        try {
            const res = await fetch(`${config.restUrl}/public/offer-token/respond`, {
                method: 'POST',
                headers: {
                    'Content-Type': 'application/json',
                },
                body: JSON.stringify({
                    t: token,
                    action: selectedAction,
                    declaration_accepted: selectedAction === 'accept' ? declarationAccepted : false,
                    note: note.trim(),
                }),
            });

            const data = await res.json().catch(() => ({}));
            if (!res.ok) {
                throw new Error(data?.message || 'Failed to record your response. Please try again.');
            }

            const result = data as OfferRespondResponseDTO;
            setSubmittedResult(result);
            setOffer((prev) =>
                prev
                    ? {
                          ...prev,
                          offer_status: result.offer_status || prev.offer_status,
                          can_respond: false,
                      }
                    : prev
            );
        } catch (err: unknown) {
            setSubmitError(err instanceof Error ? err.message : 'Failed to record your response.');
        } finally {
            setSubmitting(false);
        }
    };

    return (
        <div className="ems-portal-root ems-offer-confirm-container">
            <div className="ems-offer-confirm-card">
                <div className="ems-offer-confirm-card__header">
                    <div>
                        <div className="ems-offer-confirm-eyebrow">Scouts Scotland · SEEE DofE Expeditions</div>
                        <h1 className="ems-offer-confirm-title">Expedition Place Offer</h1>
                    </div>
                    {offer && offer.communicated_deadline && (
                        <div className="ems-offer-confirm-badges">
                            <span
                                className="ems-portal-deadline-pill"
                                style={
                                    offer.is_expired
                                        ? { background: '#fee2e2', color: '#991b1b', borderColor: '#fecaca' }
                                        : undefined
                                }
                            >
                                {offer.is_expired
                                    ? `Closed ${formatOrdinalDate(offer.communicated_deadline)}`
                                    : `Respond by ${formatOrdinalDate(offer.communicated_deadline)}`}
                            </span>
                        </div>
                    )}
                </div>

                {loading && (
                    <div className="ems-offer-confirm-state" role="status">
                        <p>Loading your expedition place offer details…</p>
                    </div>
                )}

                {!loading && fetchError && (
                    <div className="ems-offer-confirm-alert ems-offer-confirm-alert--error" role="alert">
                        <strong>Unable to open offer</strong>
                        <p>{fetchError}</p>
                        <a className="ems-btn-scout-primary ems-offer-portal-link" href={config.portalUrl}>
                            Go to Expedition Portal
                        </a>
                    </div>
                )}

                {!loading && !fetchError && offer && (
                    <>
                        <div className="ems-portal-meta-grid ems-offer-confirm-summary">
                            <div>
                                <span className="ems-portal-meta-grid__label">Participant</span>
                                <span className="ems-portal-meta-grid__value">{offer.explorer_display_name}</span>
                            </div>
                            <div>
                                <span className="ems-portal-meta-grid__label">Award Level</span>
                                <span className="ems-portal-meta-grid__value">{formatCapitalized(offer.dofe_level)}</span>
                            </div>
                            <div>
                                <span className="ems-portal-meta-grid__label">Transport Mode</span>
                                <span className="ems-portal-meta-grid__value">{formatCapitalized(offer.transport_mode)}</span>
                            </div>
                            <div>
                                <span className="ems-portal-meta-grid__label">Team Code</span>
                                <span className="ems-portal-meta-grid__value">
                                    <CodeTokens value={offer.team_code || 'Assigned Team'} />
                                </span>
                            </div>
                        </div>

                        {((offer.training_dates && offer.training_dates !== 'TBC') ||
                            offer.practice_dates ||
                            offer.qualifier_dates) && (
                            <div className="ems-offer-dates-list">
                                {offer.training_dates && offer.training_dates !== 'TBC' && (
                                    <div className="ems-offer-dates-row">
                                        <span className="ems-portal-meta-grid__label">Training Dates</span>
                                        <span className="ems-portal-meta-grid__value ems-offer-dates-value">{offer.training_dates}</span>
                                    </div>
                                )}
                                {offer.practice_dates && (
                                    <div className="ems-offer-dates-row">
                                        <span className="ems-portal-meta-grid__label">Practice Dates</span>
                                        <span className="ems-portal-meta-grid__value ems-offer-dates-value">{offer.practice_dates}</span>
                                    </div>
                                )}
                                {offer.qualifier_dates && (
                                    <div className="ems-offer-dates-row">
                                        <span className="ems-portal-meta-grid__label">Qualifier Dates</span>
                                        <span className="ems-portal-meta-grid__value ems-offer-dates-value">{offer.qualifier_dates}</span>
                                    </div>
                                )}
                            </div>
                        )}

                        {offer.date_conflict_pending && (
                            <div className="ems-offer-confirm-alert ems-offer-confirm-alert--warning" role="note">
                                <strong>Date Conflict Flagged</strong>
                                <p>
                                    A potential date conflict has been noted on this allocation and is pending review. If these dates do not work, please select <strong>Query</strong> below to let the Expedition Team know.
                                </p>
                            </div>
                        )}

                        {submittedResult ? (
                            <div className="ems-offer-confirm-alert ems-offer-confirm-alert--success" role="status">
                                <strong>Response Recorded: {formatOfferStatus(submittedResult.offer_status)}</strong>
                                <p>
                                    Thank you. Your response has been saved and a confirmation receipt has been sent to your registered email address.
                                </p>
                                {!offer.is_expired && (
                                    <div className="ems-offer-change-notice" role="note">
                                        <RichTextContent
                                            html={formatChangeResponseNotice(
                                                offer.offer_change_response_notice || offer.offer_decline_disclaimer,
                                                offer.communicated_deadline
                                            )}
                                        />
                                    </div>
                                )}
                                <a className="ems-btn-scout-primary ems-offer-portal-link" href={config.portalUrl}>
                                    Go to Expedition Portal
                                </a>
                            </div>
                        ) : offer.is_superseded ? (
                            <div className="ems-offer-confirm-alert ems-offer-confirm-alert--error" role="alert">
                                <strong>Offer Link Superseded</strong>
                                <p>
                                    {offer.block_reason ||
                                        'This offer link is no longer active because the team allocation has been updated or re-sent. Please check your latest email or log in to the Expedition Portal.'}
                                </p>
                                <a className="ems-btn-scout-primary ems-offer-portal-link" href={config.portalUrl}>
                                    Go to Expedition Portal
                                </a>
                            </div>
                        ) : offer.actor_role === 'explorer' ? (
                            <div className="ems-offer-confirm-alert ems-offer-confirm-alert--info" role="status">
                                <strong>Response Already Recorded ({formatOfferStatus(offer.offer_status)})</strong>
                                <p>
                                    {offer.block_reason ||
                                        'This place offer can no longer be modified via this link. You can view your expedition details in the Expedition Portal.'}
                                </p>
                                <a className="ems-btn-scout-primary ems-offer-portal-link" href={config.portalUrl}>
                                    Go to Expedition Portal
                                </a>
                            </div>
                        ) : (
                            <form onSubmit={handleSubmit} className="ems-offer-confirm-form">
                                {canRespond(offer) ? (
                                    <div className="ems-offer-status-callout ems-offer-status-callout--open" role="status">
                                        <div className="ems-offer-status-callout__header">
                                            Current status:{' '}
                                            <span
                                                className={`ems-offer-status-callout__pill ems-offer-status-callout__pill--${(offer.offer_status || 'pending').toLowerCase()}`}
                                            >
                                                {formatOfferStatus(offer.offer_status)}
                                            </span>
                                        </div>
                                        <RichTextContent
                                            html={formatChangeResponseNotice(
                                                offer.offer_change_response_notice ||
                                                    offer.offer_decline_disclaimer ||
                                                    'You can update your response any time up to {{deadline}}.',
                                                offer.communicated_deadline
                                            )}
                                            className="ems-offer-status-callout__notice"
                                        />
                                    </div>
                                ) : (
                                    <div className="ems-offer-status-callout ems-offer-status-callout--locked" role="alert">
                                        <div className="ems-offer-status-callout__header">
                                            Current status:{' '}
                                            <span
                                                className={`ems-offer-status-callout__pill ems-offer-status-callout__pill--${(offer.offer_status || 'pending').toLowerCase()}`}
                                            >
                                                {formatOfferStatus(offer.offer_status)}
                                            </span>
                                        </div>
                                        <p className="ems-offer-status-callout__notice">
                                            The response deadline
                                            {offer.communicated_deadline
                                                ? ` (${formatOrdinalDate(offer.communicated_deadline)})`
                                                : ''}{' '}
                                            has passed and changes are now locked. Please email{' '}
                                            <a href="mailto:expeditions@sesscouts.org.uk">expeditions@sesscouts.org.uk</a> if you need to request any changes.
                                        </p>
                                    </div>
                                )}

                                <div className="ems-offer-confirm-mode-group" role="group" aria-label="Choose your response">
                                    <button
                                        type="button"
                                        className={`ems-offer-mode-btn ${canRespond(offer) && selectedAction === 'accept' ? 'is-selected is-accept' : ''}`}
                                        aria-pressed={canRespond(offer) && selectedAction === 'accept'}
                                        disabled={!canRespond(offer)}
                                        onClick={() => handleActionChange('accept')}
                                    >
                                        Accept
                                    </button>
                                    <button
                                        type="button"
                                        className={`ems-offer-mode-btn ${canRespond(offer) && selectedAction === 'query' ? 'is-selected is-query' : ''}`}
                                        aria-pressed={canRespond(offer) && selectedAction === 'query'}
                                        disabled={!canRespond(offer)}
                                        onClick={() => handleActionChange('query')}
                                    >
                                        Query
                                    </button>
                                    <button
                                        type="button"
                                        className={`ems-offer-mode-btn ${canRespond(offer) && selectedAction === 'decline' ? 'is-selected is-decline' : ''}`}
                                        aria-pressed={canRespond(offer) && selectedAction === 'decline'}
                                        disabled={!canRespond(offer)}
                                        onClick={() => handleActionChange('decline')}
                                    >
                                        Decline
                                    </button>
                                </div>

                                {canRespond(offer) && selectedAction === 'accept' && (
                                    <div className="ems-offer-declaration-box">
                                        <div className="ems-offer-declaration-box__title">Acceptance Declaration</div>
                                        <RichTextContent
                                            html={
                                                offer.offer_acceptance_declaration ||
                                                'I confirm attendance for both the Practice and Qualifying expeditions, give parent/carer consent where applicable, and agree to complete OSM payment and medical details.'
                                            }
                                            className="ems-offer-declaration-box__text"
                                        />
                                        <label className="ems-offer-declaration-checkbox">
                                            <input
                                                type="checkbox"
                                                checked={declarationAccepted}
                                                onChange={(e) => setDeclarationAccepted(e.target.checked)}
                                            />
                                            <span>I have read and agree to this declaration</span>
                                        </label>
                                    </div>
                                )}

                                {canRespond(offer) && selectedAction === 'query' && (
                                    <div className="ems-portal-query-box">
                                        <label htmlFor="ems-offer-query-note" className="ems-offer-note-label">
                                            Query / Availability Details <span aria-hidden="true">*</span>
                                        </label>
                                        <textarea
                                            id="ems-offer-query-note"
                                            rows={4}
                                            maxLength={1000}
                                            required
                                            placeholder="Please describe your question or alternative date availability..."
                                            value={note}
                                            onChange={(e) => setNote(e.target.value.slice(0, 1000))}
                                        />
                                        <div className="ems-offer-char-count">{note.length} / 1000 characters</div>
                                    </div>
                                )}

                                {canRespond(offer) && selectedAction === 'decline' && (
                                    <div className="ems-portal-query-box">
                                        <div className="ems-offer-decline-notice" role="note">
                                            <RichTextContent
                                                html={formatChangeResponseNotice(
                                                    offer.offer_change_response_notice || offer.offer_decline_disclaimer,
                                                    offer.communicated_deadline
                                                )}
                                            />
                                        </div>
                                        <label htmlFor="ems-offer-decline-note" className="ems-offer-note-label">
                                            Reason for declining (optional)
                                        </label>
                                        <textarea
                                            id="ems-offer-decline-note"
                                            rows={3}
                                            maxLength={1000}
                                            placeholder="Optional note for the Expedition Team..."
                                            value={note}
                                            onChange={(e) => setNote(e.target.value.slice(0, 1000))}
                                        />
                                    </div>
                                )}

                                {submitError && (
                                    <div className="ems-offer-confirm-alert ems-offer-confirm-alert--error" role="alert">
                                        {submitError}
                                    </div>
                                )}

                                <div className="ems-offer-confirm-submit-row">
                                    {canRespond(offer) && selectedAction === 'accept' && (
                                        <button
                                            type="submit"
                                            className="ems-btn-scout-primary"
                                            disabled={!canSubmit()}
                                        >
                                            {submitting ? 'Submitting…' : 'Confirm Acceptance'}
                                        </button>
                                    )}
                                    {canRespond(offer) && selectedAction === 'query' && (
                                        <button
                                            type="submit"
                                            className="ems-btn-scout-secondary"
                                            disabled={!canSubmit()}
                                        >
                                            {submitting ? 'Submitting…' : 'Submit Query'}
                                        </button>
                                    )}
                                    {canRespond(offer) && selectedAction === 'decline' && (
                                        <button
                                            type="submit"
                                            className="ems-btn-scout-decline"
                                            disabled={!canSubmit()}
                                        >
                                            {submitting ? 'Submitting…' : 'Confirm Decline'}
                                        </button>
                                    )}
                                    <a className="ems-btn-scout-link" href={config.portalUrl}>
                                        Go to Expedition Portal
                                    </a>
                                </div>
                            </form>
                        )}
                    </>
                )}
            </div>
        </div>
    );
};
