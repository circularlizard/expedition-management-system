import React from 'react';
import { createRoot } from 'react-dom/client';
import { LeaderAccessApp, LeaderRecord } from './LeaderAccessApp';
import { ModuleErrorBoundary } from '../../shared/ModuleErrorBoundary';

declare global {
  interface Window {
    emsLeaderInviteConfig?: {
      restUrl: string;
      nonce: string;
      formAction?: string;
      formNonce?: string;
      leaders?: LeaderRecord[];
    };
  }
}

const mountEl = document.getElementById('ems-leader-invite-root');
if (mountEl) {
  const cfg = window.emsLeaderInviteConfig;
  createRoot(mountEl).render(
    <ModuleErrorBoundary moduleName="Leader Access">
      <LeaderAccessApp
        leaders={Array.isArray(cfg?.leaders) ? cfg.leaders : []}
        restUrl={cfg?.restUrl || '/wp-json/ems/v1'}
        nonce={cfg?.nonce || ''}
        formAction={cfg?.formAction || 'admin.php?page=ems-units-sync&tab=leaders'}
        formNonce={cfg?.formNonce || ''}
      />
    </ModuleErrorBoundary>,
  );
}
