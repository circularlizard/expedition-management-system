import React, { useState, useEffect } from 'react';
import { Expedition, OSMEvent } from './types';
import { RouteDeadlineInput, isRouteNotRequired } from './RouteDeadlineInput';

export interface EventFormNavigation {
    currentIndex: number;
    totalCount: number;
    hasPrevious: boolean;
    hasNext: boolean;
    onPrevious?: () => void;
    onSaveAndNext?: (savedEvent: Expedition) => void;
}

interface EventFormProps {
    seasonId: number;
    initialEvent?: Expedition | null;
    osmEvents?: OSMEvent[];
    onSaved?: (savedEvent: Expedition) => void;
    onCancel?: () => void;
    navigation?: EventFormNavigation;
}

const calculateDefaultRouteDeadline = (startDateStr: string): string => {
    if (!startDateStr) return '';
    const startDate = new Date(startDateStr);
    if (isNaN(startDate.getTime())) return '';
    
    // Subtract 14 days (2 weeks)
    const deadlineDate = new Date(startDate.getTime() - 14 * 24 * 60 * 60 * 1000);
    const today = new Date();
    today.setHours(0, 0, 0, 0);
    
    const finalDate = deadlineDate > today ? deadlineDate : today;
    return finalDate.toISOString().split('T')[0];
};

export const EventForm: React.FC<EventFormProps> = ({
    seasonId,
    initialEvent,
    osmEvents = [],
    onSaved,
    onCancel,
    navigation,
}) => {
    const config = window.emsExpeditionBoard;
    const [formData, setFormData] = useState<Record<string, string>>({
        post_title: '',
        ems_event_code: '',
        ems_type: 'practice',
        ems_transport: 'hillwalking',
        ems_level: 'silver',
        ems_first_aid_level: 'none',
        _ems_cost_display: '',
        ems_start_date: '',
        ems_end_date: '',
        ems_start_time: '',
        ems_end_time: '',
        ems_lic_name: '',
        ems_lic_email: '',
        ems_lic_phone: '',
        ems_lic_private_email: '',
        ems_lic_private_phone: '',
        ems_lic_id: '',
        ems_req_assessors: '',
        ems_req_volunteers: '',
        ems_max_teams: '',
        ems_start_location: '',
        ems_end_location: '',
        ems_route_info: '',
        ems_joining_instructions: '',
        ems_route_deadline: '',
        ems_route_not_required: '0',
        _ems_exclude_from_volunteer_portal: '0',
        ems_volunteer_scopes: '',
        ems_status: 'active',
        ems_route_status: 'draft',
        ems_osm_event_id: '',
        ems_expedition_whatsapp_explorers: '',
        ems_expedition_whatsapp_parents: '',
    });
    const [errors, setErrors] = useState<Record<string, string>>({});
    const [saving, setSaving] = useState(false);
    const [initialFormData, setInitialFormData] = useState<Record<string, string> | null>(null);
    const [routeOverrideManual, setRouteOverrideManual] = useState(false);

    useEffect(() => {
        if (initialEvent) {
            const routeNotRequired = isRouteNotRequired(initialEvent);
            const populated: Record<string, string> = {
                post_title: initialEvent.post_title || '',
                ems_event_code: initialEvent.ems_event_code || '',
                ems_type: initialEvent.ems_type || 'practice',
                ems_transport: initialEvent.ems_transport || 'hillwalking',
                ems_level: initialEvent.ems_level || 'silver',
                ems_first_aid_level: initialEvent.ems_first_aid_level || 'none',
                _ems_cost_display: initialEvent._ems_cost_display || '',
                ems_start_date: initialEvent.ems_start_date || '',
                ems_end_date: initialEvent.ems_end_date || '',
                ems_start_time: initialEvent.ems_start_time || '',
                ems_end_time: initialEvent.ems_end_time || '',
                ems_lic_name: initialEvent.ems_lic_name || '',
                ems_lic_email: initialEvent.ems_lic_email || '',
                ems_lic_phone: initialEvent.ems_lic_phone || '',
                ems_lic_private_email: initialEvent.ems_lic_private_email || '',
                ems_lic_private_phone: initialEvent.ems_lic_private_phone || '',
                ems_lic_id: initialEvent.ems_lic_id || '',
                ems_req_assessors: String(initialEvent.ems_req_assessors || ''),
                ems_req_volunteers: String(initialEvent.ems_req_volunteers || ''),
                ems_max_teams: String(initialEvent.ems_max_teams || ''),
                ems_start_location: initialEvent.ems_start_location || '',
                ems_end_location: initialEvent.ems_end_location || '',
                ems_route_info: initialEvent.ems_route_info || '',
                ems_joining_instructions: initialEvent.ems_joining_instructions || '',
                ems_route_deadline: routeNotRequired ? '' : initialEvent.ems_route_deadline || '',
                ems_route_not_required: routeNotRequired ? '1' : '0',
                _ems_exclude_from_volunteer_portal:
                    initialEvent._ems_exclude_from_volunteer_portal === true ||
                    initialEvent._ems_exclude_from_volunteer_portal === '1'
                        ? '1'
                        : '0',
                ems_volunteer_scopes: initialEvent.ems_volunteer_scopes || '',
                ems_status: initialEvent.ems_status || 'active',
                ems_route_status: initialEvent.ems_route_status || 'draft',
                ems_osm_event_id: String(initialEvent.ems_osm_event_id || ''),
                ems_expedition_whatsapp_explorers: initialEvent.ems_expedition_whatsapp_explorers || '',
                ems_expedition_whatsapp_parents: initialEvent.ems_expedition_whatsapp_parents || '',
            };
            setFormData(populated);
            setInitialFormData(populated);
            setErrors({});
            setRouteOverrideManual(false);
        }
    }, [initialEvent]);

    const isDirty = Boolean(
        initialEvent &&
        initialFormData &&
        Object.keys(initialFormData).some((k) => formData[k] !== initialFormData[k])
    );

    const handleChange = (e: React.ChangeEvent<HTMLInputElement | HTMLSelectElement | HTMLTextAreaElement>) => {
        const { name, value } = e.target;
        
        if (name === 'ems_type' && !routeOverrideManual) {
            const isTraining = value === 'training';
            setFormData((prev) => ({
                ...prev,
                ems_type: value,
                ems_route_not_required: isTraining ? '1' : '0',
                ems_route_deadline: isTraining
                    ? ''
                    : prev.ems_route_deadline || (prev.ems_start_date ? calculateDefaultRouteDeadline(prev.ems_start_date) : ''),
            }));
            setErrors((prev) => ({ ...prev, ems_type: '' }));
        } else if (name === 'ems_start_date' && value) {
            const defaultDeadline = calculateDefaultRouteDeadline(value);
            setFormData((prev) => ({
                ...prev,
                ems_start_date: value,
                ems_route_deadline: prev.ems_route_not_required === '1' ? '' : prev.ems_route_deadline || defaultDeadline
            }));
            setErrors((prev) => ({ ...prev, ems_start_date: '' }));
        } else {
            setFormData((prev) => ({ ...prev, [name]: value }));
            setErrors((prev) => ({ ...prev, [name]: '' }));
        }
    };

    const validate = (): boolean => {
        const next: Record<string, string> = {};
        if (!formData.ems_event_code.trim()) next.ems_event_code = 'Event code is required';
        if (!formData.ems_start_date) next.ems_start_date = 'Start date is required';
        if (!formData.ems_end_date) next.ems_end_date = 'End date is required';
        if (formData.ems_lic_email && !/^[^\s@]+@[^\s@]+\.[^\s@]+$/.test(formData.ems_lic_email)) {
            next.ems_lic_email = 'Enter a valid email address';
        }
        if (formData.ems_lic_private_email && !/^[^\s@]+@[^\s@]+\.[^\s@]+$/.test(formData.ems_lic_private_email)) {
            next.ems_lic_private_email = 'Enter a valid email address';
        }
        setErrors(next);
        return Object.keys(next).length === 0;
    };

    const submitEvent = async (mode: 'save' | 'save_and_next') => {
        if (!validate()) return;

        setSaving(true);
        setErrors((prev) => {
            if (!prev.form) return prev;
            const copy = { ...prev };
            delete copy.form;
            return copy;
        });

        const payload: Record<string, unknown> = {
            ...formData,
            season_id: seasonId,
            ems_osm_event_id: formData.ems_osm_event_id ? Number(formData.ems_osm_event_id) : '',
        };

        if (formData.ems_type !== 'qualifying') {
            delete payload._ems_cost_display;
        }

        if (payload.season_id === 0) {
            delete payload.season_id;
        }

        if (mode === 'save_and_next') {
            payload.suppress_notifications = true;
        }

        const url = initialEvent ? `${config.root_url}/events/${initialEvent.ID}` : `${config.root_url}/events`;
        const method = initialEvent ? 'PATCH' : 'POST';

        try {
            const response = await fetch(url, {
                method,
                headers: {
                    'Content-Type': 'application/json',
                    'X-WP-Nonce': config.nonce,
                },
                body: JSON.stringify(payload),
            });

            const body = await response.json().catch(() => ({}));

            if (!response.ok || (body && typeof body === 'object' && body.code && body.message)) {
                if (body?.code === 'ems_event_code_exists') {
                    setErrors((prev) => ({ ...prev, ems_event_code: 'Event code already exists' }));
                    return;
                }
                throw new Error(typeof body?.message === 'string' && body.message ? body.message : `HTTP ${response.status}`);
            }

            if (mode === 'save_and_next' && navigation?.onSaveAndNext) {
                navigation.onSaveAndNext(body as Expedition);
            } else {
                onSaved?.(body as Expedition);
            }
        } catch (err) {
            setErrors((prev) => ({ ...prev, form: err instanceof Error ? err.message : 'Failed to save' }));
        } finally {
            setSaving(false);
        }
    };

    const handleSubmit = async (e: React.FormEvent) => {
        e.preventDefault();
        await submitEvent('save');
    };

    const todayStr = new Date().toISOString().split('T')[0];

    return (
        <form onSubmit={handleSubmit} noValidate className="ems-event-form ems-form-wrapper--lg">
            {initialEvent && (
                <div className="ems-event-form__header">
                    <div className="ems-event-form__header-meta">
                        <h2 className="ems-event-form__header-title">Edit Event</h2>
                        {navigation && navigation.totalCount > 0 && (
                            <span className="ems-event-form__position" aria-label="Event position">
                                {navigation.currentIndex + 1} of {navigation.totalCount}
                            </span>
                        )}
                    </div>
                    <div className="ems-event-form__header-actions">
                        {navigation?.onPrevious && (
                            <button
                                type="button"
                                className="button"
                                onClick={navigation.onPrevious}
                                disabled={saving || !navigation.hasPrevious}
                            >
                                ← Previous
                            </button>
                        )}
                        {onCancel && (
                            <button type="button" className="button ems-btn-cancel" onClick={onCancel} disabled={saving}>
                                Cancel
                            </button>
                        )}
                        <button type="submit" className="button button-primary" disabled={saving}>
                            {saving ? 'Saving…' : 'Save Changes'}
                        </button>
                        {navigation?.onSaveAndNext && (
                            <button
                                type="button"
                                className="button ems-btn-save-next"
                                onClick={() => void submitEvent('save_and_next')}
                                disabled={saving || !navigation.hasNext}
                                title={
                                    navigation.hasNext
                                        ? 'Save all fields silently (no update emails) and open next event'
                                        : 'You are on the last event in this list'
                                }
                            >
                                {saving
                                    ? 'Saving…'
                                    : navigation.hasNext
                                    ? 'Save & Next →'
                                    : 'Save & Next (Last)'}
                            </button>
                        )}
                    </div>
                </div>
            )}

            {errors.form && <div className="notice notice-error"><p>{errors.form}</p></div>}

            <div className="ems-form-section ems-form-section--compact">
                <div className="ems-form-grid-title-code">
                    <label className="ems-form-group">
                        <div className="ems-form-label">Expedition Title</div>
                        <input name="post_title" value={formData.post_title} onChange={handleChange} className="ems-form-input ems-form-input--title" placeholder="Enter expedition title..." />
                    </label>
                    <label className="ems-form-group">
                        <div className="ems-form-label">Event Code *</div>
                        <input name="ems_event_code" value={formData.ems_event_code} onChange={handleChange} className="ems-form-input" />
                        {errors.ems_event_code && <span className="ems-field-error">{errors.ems_event_code}</span>}
                    </label>
                </div>
            </div>

            <div className="ems-overview-cards ems-overview-cards--compact">
                {/* Card 1: Event Details */}
                <div className="ems-overview-card">
                    <h3 className="ems-overview-card__title">Event Details</h3>
                    <div className="ems-form-grid-2">
                        <label className="ems-form-group">
                            <div className="ems-form-label">Type</div>
                            <select name="ems_type" value={formData.ems_type} onChange={handleChange} className="ems-form-input">
                                <option value="training">Training</option>
                                <option value="practice">Practice</option>
                                <option value="qualifying">Qualifying</option>
                            </select>
                        </label>
                        <label className="ems-form-group">
                            <div className="ems-form-label">Level</div>
                            <select name="ems_level" value={formData.ems_level} onChange={handleChange} className="ems-form-input">
                                <option value="bronze">Bronze</option>
                                <option value="silver">Silver</option>
                                <option value="gold">Gold</option>
                                <option value="multiple">Multiple</option>
                            </select>
                        </label>
                        <label className="ems-form-group">
                            <div className="ems-form-label">Transport</div>
                            <select name="ems_transport" value={formData.ems_transport} onChange={handleChange} className="ems-form-input">
                                <option value="hillwalking">Hillwalking</option>
                                <option value="biking">Biking</option>
                                <option value="paddling">Paddling</option>
                            </select>
                        </label>
                        <label className="ems-form-group">
                            <div className="ems-form-label">First Aid Required</div>
                            <select name="ems_first_aid_level" value={formData.ems_first_aid_level} onChange={handleChange} className="ems-form-input">
                                <option value="none">None</option>
                                <option value="first_response">First Response</option>
                                <option value="full_first_aid">Full First Aid</option>
                            </select>
                        </label>
                        {formData.ems_type === 'qualifying' && (
                            <label className="ems-form-group ems-form-group--span2">
                                <div className="ems-form-label">Expedition Cost</div>
                                <input
                                    type="text"
                                    name="_ems_cost_display"
                                    value={formData._ems_cost_display}
                                    onChange={handleChange}
                                    className="ems-form-input"
                                    placeholder="e.g. £120–150 or TBC"
                                />
                                <span className="ems-form-help">
                                    Programme cost stored on the Qualifying expedition only; used by <code>&#123;&#123;expedition_cost&#125;&#125;</code> in Place Offer emails.
                                </span>
                            </label>
                        )}
                    </div>
                </div>

                {/* Card 2: Schedule */}
                <div className="ems-overview-card">
                    <h3 className="ems-overview-card__title">Schedule</h3>
                    <div className="ems-form-grid-2">
                        <label className="ems-form-group">
                            <div className="ems-form-label">Start Date *</div>
                            <input
                                type="date"
                                name="ems_start_date"
                                value={formData.ems_start_date}
                                onChange={handleChange}
                                className="ems-form-input"
                                min={initialEvent ? undefined : todayStr}
                            />
                            {errors.ems_start_date && <span className="ems-field-error">{errors.ems_start_date}</span>}
                        </label>
                        <label className="ems-form-group">
                            <div className="ems-form-label">Start Time</div>
                            <input type="time" name="ems_start_time" value={formData.ems_start_time} onChange={handleChange} className="ems-form-input" />
                        </label>
                        <label className="ems-form-group">
                            <div className="ems-form-label">End Date *</div>
                            <input type="date" name="ems_end_date" value={formData.ems_end_date} onChange={handleChange} className="ems-form-input" />
                            {errors.ems_end_date && <span className="ems-field-error">{errors.ems_end_date}</span>}
                        </label>
                        <label className="ems-form-group">
                            <div className="ems-form-label">End Time</div>
                            <input type="time" name="ems_end_time" value={formData.ems_end_time} onChange={handleChange} className="ems-form-input" />
                        </label>
                        <RouteDeadlineInput
                            startDate={formData.ems_start_date}
                            deadline={formData.ems_route_deadline}
                            noRouteRequired={formData.ems_route_not_required === '1'}
                            onToggleNoRouteRequired={(checked) => {
                                setRouteOverrideManual(true);
                                setFormData((prev) => ({
                                    ...prev,
                                    ems_route_not_required: checked ? '1' : '0',
                                    ems_route_deadline: checked
                                        ? ''
                                        : prev.ems_route_deadline || (prev.ems_start_date ? calculateDefaultRouteDeadline(prev.ems_start_date) : ''),
                                }));
                            }}
                            onChange={(nextDeadline) =>
                                setFormData((prev) => ({ ...prev, ems_route_deadline: nextDeadline }))
                            }
                            className="ems-form-group--span2"
                        />
                    </div>
                </div>

                {/* Card 3: Leader in Charge */}
                <div className="ems-overview-card">
                    <h3 className="ems-overview-card__title">Leader in Charge</h3>
                    <div className="ems-form-grid-2">
                        <label className="ems-form-group ems-form-group--span2">
                            <div className="ems-form-label">Leader in Charge Name</div>
                            <input name="ems_lic_name" value={formData.ems_lic_name} onChange={handleChange} className="ems-form-input" />
                        </label>
                        <label className="ems-form-group">
                            <div className="ems-form-label">Leader Public Email</div>
                            <input type="email" name="ems_lic_email" value={formData.ems_lic_email} onChange={handleChange} className="ems-form-input" />
                            {errors.ems_lic_email && <span className="ems-field-error">{errors.ems_lic_email}</span>}
                        </label>
                        <label className="ems-form-group">
                            <div className="ems-form-label">Leader Public Phone</div>
                            <input type="tel" name="ems_lic_phone" value={formData.ems_lic_phone} onChange={handleChange} className="ems-form-input" />
                        </label>
                        <label className="ems-form-group">
                            <div className="ems-form-label">Leader Private Email</div>
                            <input type="email" name="ems_lic_private_email" value={formData.ems_lic_private_email} onChange={handleChange} className="ems-form-input" />
                            {errors.ems_lic_private_email && <span className="ems-field-error">{errors.ems_lic_private_email}</span>}
                        </label>
                        <label className="ems-form-group">
                            <div className="ems-form-label">Leader Private Phone</div>
                            <input type="tel" name="ems_lic_private_phone" value={formData.ems_lic_private_phone} onChange={handleChange} className="ems-form-input" />
                        </label>
                    </div>
                </div>

                {/* Card 4: Requirements & OSM Sync */}
                <div className="ems-overview-card">
                    <h3 className="ems-overview-card__title">Requirements &amp; OSM Sync</h3>
                    <div className="ems-form-grid-2">
                        <label className="ems-form-group">
                            <div className="ems-form-label">Required Assessors</div>
                            <input type="number" name="ems_req_assessors" value={formData.ems_req_assessors} onChange={handleChange} className="ems-form-input" min="0" />
                        </label>
                        <label className="ems-form-group">
                            <div className="ems-form-label">Required Volunteers (Supervisors)</div>
                            <input type="number" name="ems_req_volunteers" value={formData.ems_req_volunteers} onChange={handleChange} className="ems-form-input" min="0" />
                        </label>
                        <label className="ems-form-group">
                            <div className="ems-form-label">Max Teams (0 or blank = uncapped)</div>
                            <input type="number" name="ems_max_teams" value={formData.ems_max_teams} onChange={handleChange} className="ems-form-input" min="0" placeholder="Uncapped" />
                        </label>
                        <label className="ems-form-group">
                            <div className="ems-form-label">OSM Event</div>
                            <select name="ems_osm_event_id" value={formData.ems_osm_event_id} onChange={handleChange} className="ems-form-input">
                                <option value="">None</option>
                                {osmEvents.map((event) => (
                                    <option key={event.id} value={event.id}>{event.name}</option>
                                ))}
                            </select>
                        </label>
                        <label className="ems-form-group ems-form-group--span2">
                            <div className="ems-form-label">Volunteer Portal Scope Tags</div>
                            <input
                                name="ems_volunteer_scopes"
                                value={formData.ems_volunteer_scopes}
                                onChange={handleChange}
                                className="ems-form-input"
                                placeholder="e.g. pentland, lothian (comma-separated for ?scope= links)"
                            />
                        </label>
                        <label className="ems-form-group ems-form-group--span2">
                            <div className="ems-form-checkbox-row">
                                <input
                                    type="checkbox"
                                    name="_ems_exclude_from_volunteer_portal"
                                    checked={formData._ems_exclude_from_volunteer_portal === '1'}
                                    onChange={(e) => {
                                        const checked = e.target.checked;
                                        setFormData((prev) => ({
                                            ...prev,
                                            _ems_exclude_from_volunteer_portal: checked ? '1' : '0',
                                        }));
                                    }}
                                />
                                <span>Exclude from Volunteer Portal (hide minor or internal events from [ems-volunteer-portal])</span>
                            </div>
                        </label>
                    </div>
                </div>
            </div>

            <div className="ems-overview-card ems-mt-16">
                <h3 className="ems-overview-card__title">Joining Instructions &amp; Notes</h3>
                <label className="ems-form-group">
                    <div className="ems-form-label">Joining Instructions &amp; Operational Notes</div>
                    <textarea
                        name="ems_joining_instructions"
                        rows={3}
                        value={formData.ems_joining_instructions}
                        onChange={handleChange}
                        className="ems-form-input"
                        placeholder="Meeting times, kit notes, transport details, or coordinator reminders…"
                    />
                </label>
            </div>

            {!initialEvent && (
                <div className="ems-form-actions ems-mt-24">
                    <button type="submit" className="button button-primary" disabled={saving}>
                        {saving ? 'Saving…' : 'Create Event'}
                    </button>
                    {onCancel && <button type="button" className="button ems-btn-cancel" onClick={onCancel}>Cancel</button>}
                </div>
            )}

            {isDirty && (
                <div className="ems-event-form__sticky-bar" role="region" aria-label="Unsaved changes">
                    <span className="ems-event-form__dirty-label">You have unsaved changes.</span>
                    <div className="ems-event-form__header-actions">
                        {onCancel && (
                            <button type="button" className="button ems-btn-cancel" onClick={onCancel} disabled={saving}>
                                Cancel
                            </button>
                        )}
                        <button type="submit" className="button button-primary" disabled={saving}>
                            {saving ? 'Saving…' : 'Save Changes'}
                        </button>
                        {navigation?.onSaveAndNext && (
                            <button
                                type="button"
                                className="button ems-btn-save-next"
                                onClick={() => void submitEvent('save_and_next')}
                                disabled={saving || !navigation.hasNext}
                            >
                                {saving
                                    ? 'Saving…'
                                    : navigation.hasNext
                                    ? 'Save & Next →'
                                    : 'Save & Next (Last)'}
                            </button>
                        )}
                    </div>
                </div>
            )}
        </form>
    );
};

export default EventForm;
