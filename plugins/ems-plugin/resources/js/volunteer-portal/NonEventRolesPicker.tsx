import React from 'react';
import type { VolunteerNonEventRoleDTO } from '@seee/contracts';

export interface NonEventRolesPickerProps {
    roles: VolunteerNonEventRoleDTO[];
    selectedSlugs: string[];
    onToggle: (slug: string) => void;
    required?: boolean;
}

export const NonEventRolesPicker: React.FC<NonEventRolesPickerProps> = ({
    roles,
    selectedSlugs,
    onToggle,
    required = false,
}) => {
    const enabledRoles = roles.filter((role) => role.enabled !== false);

    return (
        <section className="ems-vp-section" aria-labelledby="ems-vp-roles-heading">
            <h2 id="ems-vp-roles-heading" className="ems-vp-section-title">
                Non-Event &amp; Support Roles{required ? ' *' : ' (Optional)'}
            </h2>
            <p className="ems-vp-section-help">
                Select any behind-the-scenes support roles you are interested in helping with.
            </p>

            {enabledRoles.length === 0 ? (
                <p className="ems-vp-empty">No non-event support roles are currently configured.</p>
            ) : (
                <div className="ems-vp-roles-list">
                    {enabledRoles.map((role) => {
                        const checked = selectedSlugs.includes(role.slug);
                        return (
                            <div
                                key={role.slug}
                                className={`ems-vp-role-card${checked ? ' is-selected' : ''}`}
                            >
                                <label className="ems-vp-role-label">
                                    <input
                                        type="checkbox"
                                        checked={checked}
                                        onChange={() => onToggle(role.slug)}
                                    />
                                    <span className="ems-vp-role-title">{role.label}</span>
                                </label>
                                {role.description && (
                                    <p className="ems-vp-role-desc">{role.description}</p>
                                )}
                                {role.infoUrl && (
                                    <a
                                        href={role.infoUrl}
                                        target="_blank"
                                        rel="noopener noreferrer"
                                        className="ems-vp-role-link"
                                    >
                                        Read role description ↗
                                    </a>
                                )}
                            </div>
                        );
                    })}
                </div>
            )}
        </section>
    );
};
