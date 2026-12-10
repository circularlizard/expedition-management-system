import React, { useEffect, useState } from 'react';
import type { VolunteerNonEventRoleDTO } from '@seee/contracts';

export interface VolunteerSetupTabProps {
    rootUrl: string;
    nonce: string;
}

interface EditableRole extends VolunteerNonEventRoleDTO {
    slugEdited?: boolean;
}

interface PortalSettingsResponse {
    nonEventRoles: VolunteerNonEventRoleDTO[];
    defaultRoles?: VolunteerNonEventRoleDTO[];
    adminEmail: string;
    portalUrl: string;
    message?: string;
}

function toRoleSlug(value: string): string {
    return value
        .trim()
        .toLowerCase()
        .replace(/[^a-z0-9]+/g, '_')
        .replace(/^_+|_+$/g, '');
}

export const VolunteerSetupTab: React.FC<VolunteerSetupTabProps> = ({ rootUrl, nonce }) => {
    const [loading, setLoading] = useState(true);
    const [saving, setSaving] = useState(false);
    const [loadError, setLoadError] = useState('');
    const [saveError, setSaveError] = useState('');
    const [saveSuccess, setSaveSuccess] = useState('');

    const [roles, setRoles] = useState<EditableRole[]>([]);
    const [defaultRoles, setDefaultRoles] = useState<VolunteerNonEventRoleDTO[]>([]);
    const [adminEmail, setAdminEmail] = useState('');
    const [portalUrl, setPortalUrl] = useState('');

    useEffect(() => {
        let cancelled = false;

        async function loadSettings() {
            setLoading(true);
            setLoadError('');
            try {
                const base = rootUrl.replace(/\/+$/, '');
                const res = await fetch(`${base}/volunteers/settings`, {
                    headers: { 'X-WP-Nonce': nonce },
                });
                const data = (await res.json()) as PortalSettingsResponse;
                if (!res.ok) {
                    throw new Error(data?.message || 'Unable to load volunteer portal setup.');
                }
                if (!cancelled) {
                    setRoles((data.nonEventRoles || []).map((r) => ({ ...r, slugEdited: true })));
                    setDefaultRoles(data.defaultRoles || []);
                    setAdminEmail(data.adminEmail || '');
                    setPortalUrl(data.portalUrl || '');
                }
            } catch (err) {
                if (!cancelled) {
                    setLoadError(
                        err instanceof Error ? err.message : 'Unable to load volunteer portal setup.'
                    );
                }
            } finally {
                if (!cancelled) {
                    setLoading(false);
                }
            }
        }

        loadSettings();
        return () => {
            cancelled = true;
        };
    }, [rootUrl, nonce]);

    const handleRoleChange = (
        index: number,
        field: keyof VolunteerNonEventRoleDTO,
        value: string | boolean
    ) => {
        setSaveSuccess('');
        setSaveError('');
        setRoles((prev) =>
            prev.map((role, idx) => {
                if (idx !== index) return role;
                if (field === 'label' && typeof value === 'string') {
                    return {
                        ...role,
                        label: value,
                        slug: role.slugEdited ? role.slug : toRoleSlug(value),
                    };
                }
                if (field === 'slug' && typeof value === 'string') {
                    return {
                        ...role,
                        slug: toRoleSlug(value),
                        slugEdited: true,
                    };
                }
                return { ...role, [field]: value };
            })
        );
    };

    const handleAddRole = () => {
        setSaveSuccess('');
        setSaveError('');
        setRoles((prev) => [
            ...prev,
            {
                slug: '',
                label: '',
                description: '',
                infoUrl: '',
                enabled: true,
                slugEdited: false,
            },
        ]);
    };

    const handleMoveRole = (index: number, direction: -1 | 1) => {
        const target = index + direction;
        if (target < 0 || target >= roles.length) return;
        setSaveSuccess('');
        setSaveError('');
        setRoles((prev) => {
            const next = [...prev];
            const [item] = next.splice(index, 1);
            next.splice(target, 0, item);
            return next;
        });
    };

    const handleRemoveRole = (index: number) => {
        setSaveSuccess('');
        setSaveError('');
        setRoles((prev) => prev.filter((_, idx) => idx !== index));
    };

    const handleResetDefaults = () => {
        if (defaultRoles.length === 0) return;
        setSaveSuccess('');
        setSaveError('');
        setRoles(defaultRoles.map((r) => ({ ...r, slugEdited: true })));
    };

    const validateBeforeSave = (): string => {
        const trimmedEmail = adminEmail.trim();
        if (!trimmedEmail || !/^[^\s@]+@[^\s@]+\.[^\s@]+$/.test(trimmedEmail)) {
            return 'Please enter a valid coordinator notification email address.';
        }
        const seenSlugs = new Set<string>();
        for (let i = 0; i < roles.length; i += 1) {
            const role = roles[i];
            const label = role.label.trim();
            const slug = toRoleSlug(role.slug || label);
            if (!label) {
                return `Support role #${i + 1} requires a label.`;
            }
            if (!slug) {
                return `Support role "${label}" requires a valid slug.`;
            }
            if (seenSlugs.has(slug)) {
                return `Duplicate support role slug "${slug}".`;
            }
            seenSlugs.add(slug);
            const url = (role.infoUrl || '').trim();
            if (url !== '' && !/^https?:\/\//i.test(url)) {
                return `Role description URL for "${label}" must start with http:// or https://.`;
            }
        }
        return '';
    };

    const handleSave = async (e: React.FormEvent) => {
        e.preventDefault();
        setSaveError('');
        setSaveSuccess('');

        const validationMsg = validateBeforeSave();
        if (validationMsg) {
            setSaveError(validationMsg);
            return;
        }

        setSaving(true);
        try {
            const base = rootUrl.replace(/\/+$/, '');
            const payload = {
                adminEmail: adminEmail.trim(),
                nonEventRoles: roles.map((role) => ({
                    slug: toRoleSlug(role.slug || role.label),
                    label: role.label.trim(),
                    description: (role.description || '').trim(),
                    infoUrl: (role.infoUrl || '').trim(),
                    enabled: role.enabled !== false,
                })),
            };
            const res = await fetch(`${base}/volunteers/settings`, {
                method: 'POST',
                headers: {
                    'Content-Type': 'application/json',
                    'X-WP-Nonce': nonce,
                },
                body: JSON.stringify(payload),
            });
            const data = (await res.json()) as PortalSettingsResponse;
            if (!res.ok) {
                throw new Error(data?.message || 'Unable to save volunteer portal setup.');
            }
            setRoles((data.nonEventRoles || []).map((r) => ({ ...r, slugEdited: true })));
            setAdminEmail(data.adminEmail || adminEmail.trim());
            setPortalUrl(data.portalUrl || portalUrl);
            setSaveSuccess('Volunteer portal setup saved.');
        } catch (err) {
            setSaveError(
                err instanceof Error ? err.message : 'Unable to save volunteer portal setup.'
            );
        } finally {
            setSaving(false);
        }
    };

    if (loading) {
        return <div className="ems-panel ems-p-20">Loading volunteer portal setup...</div>;
    }

    if (loadError) {
        return (
            <div className="notice notice-error">
                <p>{loadError}</p>
            </div>
        );
    }

    return (
        <form onSubmit={handleSave} style={{ display: 'flex', flexDirection: 'column', gap: '20px' }}>
            <div className="ems-panel" style={{ padding: '16px 20px' }}>
                <h2 style={{ marginTop: 0 }}>Volunteer Portal Status</h2>
                <p style={{ margin: '6px 0 0', color: '#50575e' }}>
                    Shortcode: <code>[ems-volunteer-portal]</code>{' '}
                    {portalUrl ? (
                        <>
                            — Detected on{' '}
                            <a href={portalUrl} target="_blank" rel="noopener noreferrer">
                                {portalUrl}
                            </a>
                        </>
                    ) : (
                        <>— No published page with this shortcode was detected yet.</>
                    )}
                </p>
            </div>

            <div className="ems-panel" style={{ padding: '16px 20px' }}>
                <h2 style={{ marginTop: 0 }}>Coordinator Notification Email</h2>
                <p style={{ marginTop: 0, color: '#50575e' }}>
                    Admin copy notifications for new and updated volunteer signups are sent to this address.
                </p>
                <label htmlFor="ems-vp-admin-email" style={{ display: 'block', fontWeight: 600, marginBottom: '6px' }}>
                    Coordinator Email Address
                </label>
                <input
                    id="ems-vp-admin-email"
                    type="email"
                    className="regular-text"
                    value={adminEmail}
                    onChange={(e) => {
                        setAdminEmail(e.target.value);
                        setSaveSuccess('');
                        setSaveError('');
                    }}
                    placeholder="expeditions@sesscouts.org.uk"
                />
            </div>

            <div className="ems-panel" style={{ padding: '16px 20px' }}>
                <div
                    style={{
                        display: 'flex',
                        justifyContent: 'space-between',
                        alignItems: 'center',
                        flexWrap: 'wrap',
                        gap: '12px',
                        marginBottom: '12px',
                    }}
                >
                    <div>
                        <h2 style={{ margin: 0 }}>Non-Event &amp; Support Roles</h2>
                        <p style={{ margin: '4px 0 0', color: '#50575e' }}>
                            Configure the optional support roles, descriptions, and external role links shown in Section 2 of <code>[ems-volunteer-portal]</code>.
                        </p>
                    </div>
                    <div style={{ display: 'flex', gap: '8px' }}>
                        {defaultRoles.length > 0 && (
                            <button
                                type="button"
                                className="button button-secondary"
                                onClick={handleResetDefaults}
                            >
                                Reset to Defaults
                            </button>
                        )}
                        <button
                            type="button"
                            className="button button-secondary"
                            onClick={handleAddRole}
                        >
                            + Add Support Role
                        </button>
                    </div>
                </div>

                {roles.length === 0 ? (
                    <p style={{ color: '#646970', fontStyle: 'italic' }}>
                        No support roles configured. Add a role or reset to defaults.
                    </p>
                ) : (
                    <div style={{ display: 'flex', flexDirection: 'column', gap: '12px' }}>
                        {roles.map((role, index) => (
                            <div
                                key={`${index}-${role.slug || 'new'}`}
                                style={{
                                    border: '1px solid #dcdcde',
                                    borderRadius: '6px',
                                    padding: '14px',
                                    background: role.enabled === false ? '#f6f7f7' : '#ffffff',
                                }}
                            >
                                <div
                                    style={{
                                        display: 'grid',
                                        gridTemplateColumns: 'repeat(auto-fit, minmax(220px, 1fr))',
                                        gap: '12px',
                                        marginBottom: '10px',
                                    }}
                                >
                                    <div>
                                        <label
                                            htmlFor={`ems-role-label-${index}`}
                                            style={{ display: 'block', fontWeight: 600, marginBottom: '4px' }}
                                        >
                                            Role Label
                                        </label>
                                        <input
                                            id={`ems-role-label-${index}`}
                                            type="text"
                                            className="widefat"
                                            value={role.label}
                                            onChange={(e) =>
                                                handleRoleChange(index, 'label', e.target.value)
                                            }
                                            placeholder="e.g. Equipment & Kit Support"
                                        />
                                    </div>
                                    <div>
                                        <label
                                            htmlFor={`ems-role-slug-${index}`}
                                            style={{ display: 'block', fontWeight: 600, marginBottom: '4px' }}
                                        >
                                            Role Slug
                                        </label>
                                        <input
                                            id={`ems-role-slug-${index}`}
                                            type="text"
                                            className="widefat"
                                            value={role.slug}
                                            onChange={(e) =>
                                                handleRoleChange(index, 'slug', e.target.value)
                                            }
                                            placeholder="e.g. equipment_kit_support"
                                        />
                                    </div>
                                    <div>
                                        <label
                                            htmlFor={`ems-role-url-${index}`}
                                            style={{ display: 'block', fontWeight: 600, marginBottom: '4px' }}
                                        >
                                            Role Description URL
                                        </label>
                                        <input
                                            id={`ems-role-url-${index}`}
                                            type="url"
                                            className="widefat"
                                            value={role.infoUrl || ''}
                                            onChange={(e) =>
                                                handleRoleChange(index, 'infoUrl', e.target.value)
                                            }
                                            placeholder="https://sesscouts.org.uk/expeditions/"
                                        />
                                    </div>
                                </div>

                                <div style={{ marginBottom: '10px' }}>
                                    <label
                                        htmlFor={`ems-role-desc-${index}`}
                                        style={{ display: 'block', fontWeight: 600, marginBottom: '4px' }}
                                    >
                                        Description
                                    </label>
                                    <textarea
                                        id={`ems-role-desc-${index}`}
                                        rows={2}
                                        className="widefat"
                                        value={role.description || ''}
                                        onChange={(e) =>
                                            handleRoleChange(index, 'description', e.target.value)
                                        }
                                        placeholder="Short explanation shown under the role title."
                                    />
                                </div>

                                <div
                                    style={{
                                        display: 'flex',
                                        justifyContent: 'space-between',
                                        alignItems: 'center',
                                        flexWrap: 'wrap',
                                        gap: '8px',
                                    }}
                                >
                                    <label style={{ display: 'inline-flex', alignItems: 'center', gap: '6px', fontWeight: 600 }}>
                                        <input
                                            type="checkbox"
                                            checked={role.enabled !== false}
                                            onChange={(e) =>
                                                handleRoleChange(index, 'enabled', e.target.checked)
                                            }
                                        />
                                        Enabled on portal
                                    </label>

                                    <div style={{ display: 'flex', gap: '6px' }}>
                                        <button
                                            type="button"
                                            className="button button-small"
                                            disabled={index === 0}
                                            onClick={() => handleMoveRole(index, -1)}
                                        >
                                            Move Up
                                        </button>
                                        <button
                                            type="button"
                                            className="button button-small"
                                            disabled={index === roles.length - 1}
                                            onClick={() => handleMoveRole(index, 1)}
                                        >
                                            Move Down
                                        </button>
                                        <button
                                            type="button"
                                            className="button button-small button-link-delete"
                                            onClick={() => handleRemoveRole(index)}
                                        >
                                            Remove
                                        </button>
                                    </div>
                                </div>
                            </div>
                        ))}
                    </div>
                )}
            </div>

            {saveError && (
                <div className="notice notice-error" role="alert">
                    <p>{saveError}</p>
                </div>
            )}

            {saveSuccess && (
                <div className="notice notice-success" role="status">
                    <p>{saveSuccess}</p>
                </div>
            )}

            <div>
                <button type="submit" className="button button-primary button-large" disabled={saving}>
                    {saving ? 'Saving...' : 'Save Portal Setup'}
                </button>
            </div>
        </form>
    );
};
