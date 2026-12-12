import React, { useEffect, useState } from 'react';
import { formatChangeResponseNotice, RichTextContent } from './offerFormatUtils';

export type OfferAction = 'accept' | 'query' | 'decline';

export const DEFAULT_ACCEPTANCE_DECLARATION =
    'I confirm that the participant will attend both the Practice and Qualifying expeditions, that parent/carer consent is given (where applicable), and that all required OSM payments and medical/consent details will be completed by the stated deadlines.';

export interface OfferResponseControlsProps {
    canRespond: boolean;
    communicatedDeadline?: string | null;
    acceptanceDeclaration?: string | null;
    declineDisclaimer?: string | null;
    changeResponseNotice?: string | null;
    initialAction?: OfferAction | null;
    submitting?: boolean;
    submitError?: string | null;
    idPrefix?: string;
    onSubmit: (payload: {
        action: OfferAction;
        declarationAccepted: boolean;
        note: string;
    }) => Promise<boolean | void> | boolean | void;
    onCancel?: () => void;
    extraFooterLink?: React.ReactNode;
    resetKey?: string | number;
}

export const OfferResponseControls: React.FC<OfferResponseControlsProps> = ({
    canRespond,
    communicatedDeadline,
    acceptanceDeclaration,
    declineDisclaimer,
    changeResponseNotice,
    initialAction = null,
    submitting = false,
    submitError = null,
    idPrefix = 'ems-offer',
    onSubmit,
    onCancel,
    extraFooterLink,
    resetKey,
}) => {
    const [selectedAction, setSelectedAction] = useState<OfferAction | null>(initialAction);
    const [declarationAccepted, setDeclarationAccepted] = useState<boolean>(false);
    const [note, setNote] = useState<string>('');

    useEffect(() => {
        if (resetKey !== undefined) {
            setSelectedAction(null);
            setDeclarationAccepted(false);
            setNote('');
        }
    }, [resetKey]);

    const handleActionChange = (next: OfferAction) => {
        setSelectedAction(next);
        if (next !== 'accept') {
            setDeclarationAccepted(false);
        }
    };

    const canSubmit = (): boolean => {
        if (!canRespond || !selectedAction || submitting) {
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
        const result = await onSubmit({
            action: selectedAction,
            declarationAccepted: selectedAction === 'accept' ? declarationAccepted : false,
            note: note.trim(),
        });
        if (result !== false) {
            setSelectedAction(null);
            setDeclarationAccepted(false);
            setNote('');
        }
    };

    const queryTextareaId = `${idPrefix}-query-note`;
    const declineTextareaId = `${idPrefix}-decline-note`;

    return (
        <form onSubmit={handleSubmit} className="ems-offer-confirm-form">
            <div className="ems-offer-confirm-mode-group" role="group" aria-label="Choose your response">
                <button
                    type="button"
                    className={`ems-offer-mode-btn ${canRespond && selectedAction === 'accept' ? 'is-selected is-accept' : ''}`}
                    aria-pressed={canRespond && selectedAction === 'accept'}
                    disabled={!canRespond}
                    onClick={() => handleActionChange('accept')}
                >
                    Accept
                </button>
                <button
                    type="button"
                    className={`ems-offer-mode-btn ${canRespond && selectedAction === 'query' ? 'is-selected is-query' : ''}`}
                    aria-pressed={canRespond && selectedAction === 'query'}
                    disabled={!canRespond}
                    onClick={() => handleActionChange('query')}
                >
                    Query
                </button>
                <button
                    type="button"
                    className={`ems-offer-mode-btn ${canRespond && selectedAction === 'decline' ? 'is-selected is-decline' : ''}`}
                    aria-pressed={canRespond && selectedAction === 'decline'}
                    disabled={!canRespond}
                    onClick={() => handleActionChange('decline')}
                >
                    Decline
                </button>
            </div>

            {canRespond && selectedAction === 'accept' && (
                <div className="ems-offer-declaration-box">
                    <div className="ems-offer-declaration-box__title">Acceptance Declaration</div>
                    <RichTextContent
                        html={acceptanceDeclaration || DEFAULT_ACCEPTANCE_DECLARATION}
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

            {canRespond && selectedAction === 'query' && (
                <div className="ems-portal-query-box">
                    <div style={{ fontSize: '13px', color: '#1e293b', lineHeight: 1.5 }}>
                        <p style={{ margin: '0 0 6px 0' }}>
                            If you cannot make the proposed dates, please provide as much information as possible about your availability.
                        </p>
                        <p style={{ margin: 0, fontSize: '12.5px', color: '#475569' }}>
                            For general enquiries, please email{' '}
                            <a href="mailto:expeditions@sesscouts.org.uk" style={{ color: 'var(--ems-scout-blue)', fontWeight: 600 }}>
                                expeditions@sesscouts.org.uk
                            </a>.
                        </p>
                    </div>
                    <label htmlFor={queryTextareaId} className="ems-offer-note-label">
                        Query / Availability Details <span aria-hidden="true">*</span>
                    </label>
                    <textarea
                        id={queryTextareaId}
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

            {canRespond && selectedAction === 'decline' && (
                <div className="ems-offer-declaration-box ems-offer-decline-notice" role="note">
                    <div className="ems-offer-declaration-box__title">Decline Notice</div>
                    <RichTextContent
                        html={formatChangeResponseNotice(
                            changeResponseNotice || declineDisclaimer,
                            communicatedDeadline
                        )}
                        className="ems-offer-declaration-box__text ems-offer-declaration-box__text--compact"
                    />
                    <label htmlFor={declineTextareaId} className="ems-offer-note-label">
                        Reason for declining (optional)
                    </label>
                    <textarea
                        id={declineTextareaId}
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

            {(canRespond && selectedAction) || onCancel || extraFooterLink ? (
                <div className="ems-offer-confirm-submit-row">
                    {canRespond && selectedAction === 'accept' && (
                        <button
                            type="submit"
                            className="ems-btn-scout-primary"
                            disabled={!canSubmit()}
                        >
                            {submitting ? 'Submitting…' : 'Confirm Acceptance'}
                        </button>
                    )}
                    {canRespond && selectedAction === 'query' && (
                        <button
                            type="submit"
                            className="ems-btn-scout-secondary"
                            disabled={!canSubmit()}
                        >
                            {submitting ? 'Submitting…' : 'Submit Query'}
                        </button>
                    )}
                    {canRespond && selectedAction === 'decline' && (
                        <button
                            type="submit"
                            className="ems-btn-scout-decline"
                            disabled={!canSubmit()}
                        >
                            {submitting ? 'Submitting…' : 'Confirm Decline'}
                        </button>
                    )}
                    {onCancel && (
                        <button
                            type="button"
                            className="ems-btn-scout-link"
                            disabled={submitting}
                            onClick={onCancel}
                        >
                            Cancel
                        </button>
                    )}
                    {extraFooterLink}
                </div>
            ) : null}
        </form>
    );
};
