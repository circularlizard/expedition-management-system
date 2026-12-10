import React, { useState } from 'react';

export interface LoggedOutLoginGateProps {
    loginUrl: string;
    osmLogoUrl?: string;
    onSkipLogin: () => void;
    compact?: boolean;
}

const DEFAULT_OSM_LOGO_URL = '/wp-content/uploads/2026/02/osm-logo-wo.webp';

export const LoggedOutLoginGate: React.FC<LoggedOutLoginGateProps> = ({
    loginUrl,
    osmLogoUrl,
    onSkipLogin,
    compact = false,
}) => {
    const [logoFailed, setLogoFailed] = useState<boolean>(false);
    const resolvedLogoUrl = osmLogoUrl || DEFAULT_OSM_LOGO_URL;

    const osmButton = (
        <a
            href={loginUrl}
            className="ems-vp-osm-btn oauth-login-button oauth-login-button--osm"
        >
            {!logoFailed && resolvedLogoUrl ? (
                <img
                    className="ems-vp-osm-btn-icon oauth-login-button__icon"
                    src={resolvedLogoUrl}
                    alt="OSM"
                    onError={() => setLogoFailed(true)}
                />
            ) : (
                <span className="ems-vp-osm-btn-fallback" aria-hidden="true">
                    OSM
                </span>
            )}
            <span className="ems-vp-osm-btn-text oauth-login-button__text">
                Sign in with OSM
            </span>
        </a>
    );

    if (compact) {
        return (
            <div className="ems-vp-login-banner ems-vp-login-banner--osm" role="region" aria-label="Sign in with OSM">
                <div className="ems-vp-login-banner-content">
                    <span>
                        <strong>Have an Online Scout Manager (OSM) account?</strong>{' '}
                        Sign in to load your saved profile and pre-fill your details, or
                        complete the form below without signing in.
                    </span>
                </div>
                <div className="oauth-login-button-container">
                    {osmButton}
                </div>
            </div>
        );
    }

    return (
        <section
            className="ems-vp-login-gate"
            aria-labelledby="ems-vp-login-gate-heading"
        >
            <div className="ems-vp-login-gate-body">
                <h2 id="ems-vp-login-gate-heading" className="ems-vp-login-gate-title">
                    Sign in to load your profile
                </h2>
                <p className="ems-vp-login-gate-desc">
                    Use your <strong>Online Scout Manager (OSM)</strong> account to pre-fill your
                    details and view or update your saved availability.
                    <br />
                    <strong>Don&apos;t have an OSM account?</strong> Click{' '}
                    <strong>Continue without signing in</strong> to submit your details and
                    availability directly — your confirmation email includes a personal link to
                    update your response anytime, with no account signup needed.
                </p>
                <div className="ems-vp-login-gate-actions">
                    <div className="oauth-login-button-container">
                        {osmButton}
                    </div>
                    <button
                        type="button"
                        className="ems-vp-btn ems-vp-btn-secondary ems-vp-skip-login-btn"
                        onClick={onSkipLogin}
                    >
                        Continue without signing in
                    </button>
                </div>
            </div>
        </section>
    );
};
