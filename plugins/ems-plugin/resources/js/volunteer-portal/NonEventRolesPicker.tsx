import React from 'react';
import type { VolunteerNonEventRoleDTO } from '@seee/contracts';

export interface NonEventRolesPickerProps {
    roles: VolunteerNonEventRoleDTO[];
    selectedSlugs: string[];
    onToggle: (slug: string) => void;
    isExpanded: boolean;
    onToggleExpand: () => void;
    sectionRef?: React.RefObject<HTMLElement>;
    stepNumber?: number;
}

export const NonEventRolesPicker: React.FC<NonEventRolesPickerProps> = ({
    roles,
    selectedSlugs,
    onToggle,
    isExpanded,
    onToggleExpand,
    sectionRef,
    stepNumber = 3,
}) => {
    const enabledRoles = roles.filter((role) => role.enabled !== false);
    const selectedLabels = enabledRoles
        .filter((role) => selectedSlugs.includes(role.slug))
        .map((role) => role.label);
    const collapsedSummary =
        selectedSlugs.length > 0
            ? `${selectedSlugs.length} ${
                  selectedSlugs.length === 1 ? 'role' : 'roles'
              } selected${selectedLabels.length > 0 ? `: ${selectedLabels.join(', ')}` : ''}`
            : `No support roles selected · ${enabledRoles.length} available`;

    return (
        <section
            id="ems-vp-non-event-roles"
            ref={sectionRef}
            className="ems-vp-section"
            aria-labelledby="ems-vp-roles-heading"
            tabIndex={-1}
        >
            <div className="ems-vp-collapsible-header">
                <div>
                    <h2 id="ems-vp-roles-heading" className="ems-vp-section-title">
                        {stepNumber}. Non-Expedition &amp; Support Roles (Optional)
                        {selectedSlugs.length > 0 && (
                            <span className="ems-vp-badge ems-vp-badge-count">
                                {selectedSlugs.length} selected
                            </span>
                        )}
                    </h2>
                    <p className="ems-vp-section-help">
                        Interested in behind-the-scenes kit, transport, route card, or admin support?
                    </p>
                    {!isExpanded && (
                        <p className="ems-vp-collapsed-summary">{collapsedSummary}</p>
                    )}
                </div>
                <button
                    type="button"
                    className="ems-vp-btn ems-vp-btn-secondary ems-vp-collapse-btn"
                    aria-expanded={isExpanded}
                    aria-controls="ems-vp-roles-body"
                    onClick={onToggleExpand}
                >
                    {isExpanded ? 'Hide support roles' : 'Show support roles'}
                </button>
            </div>

            {isExpanded && (
                <div id="ems-vp-roles-body" className="ems-vp-roles-body">
                    {enabledRoles.length === 0 ? (
                        <p className="ems-vp-empty">
                            No non-event support roles are currently configured.
                        </p>
                    ) : (
                        <div className="ems-vp-roles-list">
                            {enabledRoles.map((role) => {
                                const checked = selectedSlugs.includes(role.slug);
                                const infoUrl =
                                    role.infoUrl ||
                                    (role as VolunteerNonEventRoleDTO & { info_url?: string })
                                        .info_url ||
                                    '';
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
                                        {infoUrl && (
                                            <a
                                                href={infoUrl}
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
                </div>
            )}
        </section>
    );
};
