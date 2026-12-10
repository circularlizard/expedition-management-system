import '../../css/ems-portal.css';
import React from 'react';
import { createRoot } from 'react-dom/client';
import { ModuleErrorBoundary } from '../shared/ModuleErrorBoundary';
import { VolunteerPortalApp } from './VolunteerPortalApp';

const rootEl = document.getElementById('ems-volunteer-portal-root');

if (rootEl) {
    createRoot(rootEl).render(
        <div className="ems-volunteer-root">
            <ModuleErrorBoundary moduleName="Volunteer Portal">
                <VolunteerPortalApp />
            </ModuleErrorBoundary>
        </div>
    );
}
