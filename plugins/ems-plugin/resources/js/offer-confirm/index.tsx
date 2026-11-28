import '../../css/ems-portal.css';
import React from 'react';
import { createRoot } from 'react-dom/client';
import { ModuleErrorBoundary } from '../shared/ModuleErrorBoundary';
import { OfferConfirmApp } from './OfferConfirmApp';

const container = document.getElementById('ems-offer-confirm-root');
if (container) {
    createRoot(container).render(
        <ModuleErrorBoundary moduleName="Expedition Place Offer">
            <OfferConfirmApp />
        </ModuleErrorBoundary>
    );
}
