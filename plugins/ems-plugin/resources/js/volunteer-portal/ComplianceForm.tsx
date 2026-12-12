import React from 'react';
import type { VolunteerPvgStatus } from '@seee/contracts';
import {
    CANONICAL_PERMIT_OPTIONS,
    hasOtherPermitSelected,
    PERMIT_CATEGORIES,
} from './constants';

export interface ComplianceFormProps {
    firstName: string;
    lastName: string;
    email: string;
    phone: string;
    holdsAdultRole: boolean | null;
    scoutsMembershipNumber: string;
    holdsScoutsPvg: VolunteerPvgStatus | '';
    permitsQualifications: string[];
    permitsOtherDetails: string;
    onChangeField: (
        field:
            | 'firstName'
            | 'lastName'
            | 'email'
            | 'phone'
            | 'scoutsMembershipNumber'
            | 'permitsOtherDetails',
        value: string
    ) => void;
    onChangeAdultRole: (holdsAdultRole: boolean) => void;
    onChangePvg: (pvg: VolunteerPvgStatus) => void;
    onTogglePermit: (slug: string) => void;
    emailReadOnly?: boolean;
    stepNumber?: number;
}

export const ComplianceForm: React.FC<ComplianceFormProps> = ({
    firstName,
    lastName,
    email,
    phone,
    holdsAdultRole,
    scoutsMembershipNumber,
    holdsScoutsPvg,
    permitsQualifications,
    permitsOtherDetails,
    onChangeField,
    onChangeAdultRole,
    onChangePvg,
    onTogglePermit,
    emailReadOnly = false,
    stepNumber = 4,
}) => {
    const hasOtherPermit = hasOtherPermitSelected(permitsQualifications);

    return (
        <section className="ems-vp-section" aria-labelledby="ems-vp-compliance-heading">
            <h2 id="ems-vp-compliance-heading" className="ems-vp-section-title">
                {stepNumber}. Your Details, Scouts Role &amp; Permits
            </h2>

            <div className="ems-vp-form-grid">
                <div className="ems-vp-field">
                    <label htmlFor="ems-vp-first-name" className="ems-vp-label">
                        First Name <span aria-hidden="true">*</span>
                    </label>
                    <input
                        id="ems-vp-first-name"
                        type="text"
                        required
                        value={firstName}
                        onChange={(e) => onChangeField('firstName', e.target.value)}
                        className="ems-vp-input"
                    />
                </div>

                <div className="ems-vp-field">
                    <label htmlFor="ems-vp-last-name" className="ems-vp-label">
                        Last Name <span aria-hidden="true">*</span>
                    </label>
                    <input
                        id="ems-vp-last-name"
                        type="text"
                        required
                        value={lastName}
                        onChange={(e) => onChangeField('lastName', e.target.value)}
                        className="ems-vp-input"
                    />
                </div>

                <div className="ems-vp-field">
                    <label htmlFor="ems-vp-email" className="ems-vp-label">
                        Email Address <span aria-hidden="true">*</span>
                    </label>
                    <input
                        id="ems-vp-email"
                        type="email"
                        required
                        readOnly={emailReadOnly}
                        value={email}
                        onChange={(e) => onChangeField('email', e.target.value)}
                        className="ems-vp-input"
                    />
                </div>

                <div className="ems-vp-field">
                    <label htmlFor="ems-vp-phone" className="ems-vp-label">
                        Phone Number (Optional)
                    </label>
                    <input
                        id="ems-vp-phone"
                        type="tel"
                        value={phone}
                        onChange={(e) => onChangeField('phone', e.target.value)}
                        className="ems-vp-input"
                    />
                </div>
            </div>

            <div className="ems-vp-compliance-block">
                <fieldset className="ems-vp-fieldset">
                    <legend className="ems-vp-label">
                        Do you currently hold an adult role in Scouts? <span aria-hidden="true">*</span>
                    </legend>
                    <div className="ems-vp-radio-row">
                        <label className="ems-vp-radio-pill">
                            <input
                                type="radio"
                                name="ems_vp_adult_role"
                                checked={holdsAdultRole === true}
                                onChange={() => onChangeAdultRole(true)}
                            />
                            <span>Yes</span>
                        </label>
                        <label className="ems-vp-radio-pill">
                            <input
                                type="radio"
                                name="ems_vp_adult_role"
                                checked={holdsAdultRole === false}
                                onChange={() => onChangeAdultRole(false)}
                            />
                            <span>No</span>
                        </label>
                    </div>
                </fieldset>

                <div className="ems-vp-field">
                    <label htmlFor="ems-vp-membership-number" className="ems-vp-label">
                        Scouts Membership Number{' '}
                        {holdsAdultRole === true ? '(Required) *' : '(Optional)'}
                    </label>
                    <input
                        id="ems-vp-membership-number"
                        type="text"
                        required={holdsAdultRole === true}
                        value={scoutsMembershipNumber}
                        onChange={(e) => onChangeField('scoutsMembershipNumber', e.target.value)}
                        className="ems-vp-input"
                        placeholder="e.g. 1234567"
                    />
                </div>

                {holdsAdultRole === false && (
                    <fieldset className="ems-vp-fieldset">
                        <legend className="ems-vp-label">
                            Do you hold a Scouts PVG? <span aria-hidden="true">*</span>
                        </legend>
                        <div className="ems-vp-radio-row">
                            <label className="ems-vp-radio-pill">
                                <input
                                    type="radio"
                                    name="ems_vp_scouts_pvg"
                                    value="yes"
                                    checked={holdsScoutsPvg === 'yes'}
                                    onChange={() => onChangePvg('yes')}
                                />
                                <span>Yes</span>
                            </label>
                            <label className="ems-vp-radio-pill">
                                <input
                                    type="radio"
                                    name="ems_vp_scouts_pvg"
                                    value="no"
                                    checked={holdsScoutsPvg === 'no'}
                                    onChange={() => onChangePvg('no')}
                                />
                                <span>No</span>
                            </label>
                            <label className="ems-vp-radio-pill">
                                <input
                                    type="radio"
                                    name="ems_vp_scouts_pvg"
                                    value="in_progress"
                                    checked={holdsScoutsPvg === 'in_progress'}
                                    onChange={() => onChangePvg('in_progress')}
                                />
                                <span>In progress</span>
                            </label>
                        </div>
                        <p className="ems-vp-field-help">
                            No PVG yet? You can still submit your availability — we can help arrange
                            one if needed.
                        </p>
                    </fieldset>
                )}
            </div>

            <div className="ems-vp-permits-block">
                <h3 className="ems-vp-subsection-title">
                    Scouts Permits, Qualifications &amp; Operational Licences
                </h3>
                <p className="ems-vp-section-help">
                    Select any current permits, qualifications, or operational licences you hold.
                </p>
                <p className="ems-vp-section-note">
                    Permits and qualifications are not mandatory at all to volunteer — general and
                    event helpers are always welcome. If you do hold any, sharing them helps us
                    with operational planning and matching you to suitable roles.
                </p>

                <div className="ems-vp-permits-groups">
                    {PERMIT_CATEGORIES.map((category) => {
                        const options = CANONICAL_PERMIT_OPTIONS.filter(
                            (opt) => opt.category === category
                        );
                        return (
                            <div key={category} className="ems-vp-permit-group">
                                <h4 className="ems-vp-permit-category">{category}</h4>
                                <div className="ems-vp-permit-list">
                                    {options.map((opt) => (
                                        <label key={opt.slug} className="ems-vp-checkbox-row">
                                            <input
                                                type="checkbox"
                                                checked={permitsQualifications.includes(opt.slug)}
                                                onChange={() => onTogglePermit(opt.slug)}
                                            />
                                            <span>{opt.label}</span>
                                        </label>
                                    ))}
                                </div>
                            </div>
                        );
                    })}
                </div>

                {hasOtherPermit && (
                    <div className="ems-vp-field ems-vp-other-notes">
                        <label htmlFor="ems-vp-other-permit-details" className="ems-vp-label">
                            Other Permit / Qualification Details
                        </label>
                        <input
                            id="ems-vp-other-permit-details"
                            type="text"
                            value={permitsOtherDetails}
                            onChange={(e) => onChangeField('permitsOtherDetails', e.target.value)}
                            className="ems-vp-input"
                            placeholder="Please specify any other relevant permits or qualifications"
                        />
                    </div>
                )}
            </div>
        </section>
    );
};
