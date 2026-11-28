import React, { useEffect, useState } from 'react';
import { createRoot } from 'react-dom/client';
import {
  TeamEmailDispatchModal,
  DispatchModalRecipient,
  DispatchModalSampleEmail,
  DispatchModalResult,
} from '../../shared/TeamEmailDispatchModal';

declare global {
  interface Window {
    emsLeaderInviteConfig?: {
      restUrl: string;
      nonce: string;
    };
  }
}

const LeaderInviteBridge: React.FC = () => {
  const cfg = window.emsLeaderInviteConfig;
  const rootUrl = (cfg?.restUrl || '/wp-json/ems/v1').replace(/\/+$/, '');
  const nonce = cfg?.nonce || '';

  const [isOpen, setIsOpen] = useState(false);
  const [targetEmail, setTargetEmail] = useState<string>('');
  const [loadingPreview, setLoadingPreview] = useState(false);
  const [previewError, setPreviewError] = useState<string | null>(null);
  const [recipients, setRecipients] = useState<DispatchModalRecipient[]>([]);
  const [selectedIds, setSelectedIds] = useState<number[]>([]);
  const [sampleEmail, setSampleEmail] = useState<DispatchModalSampleEmail | null>(null);
  const [dispatching, setDispatching] = useState(false);
  const [dispatchError, setDispatchError] = useState<string | null>(null);
  const [dispatchResult, setDispatchResult] = useState<DispatchModalResult | null>(null);

  const openModal = async (email: string) => {
    setTargetEmail(email);
    setIsOpen(true);
    setLoadingPreview(true);
    setPreviewError(null);
    setDispatchError(null);
    setDispatchResult(null);
    try {
      const res = await fetch(`${rootUrl}/notifications/leader-invite/preview`, {
        method: 'POST',
        headers: {
          'Content-Type': 'application/json',
          'X-WP-Nonce': nonce,
        },
        body: JSON.stringify({ leader_email: email }),
      });
      const data = await res.json();
      if (!res.ok) {
        throw new Error(data?.message || 'Failed to load leader invitation preview.');
      }
      const list: DispatchModalRecipient[] = Array.isArray(data?.recipients) ? data.recipients : [];
      setRecipients(list);
      setSelectedIds(list.map((r) => r.expedition_signup_id));
      setSampleEmail(data?.sample_email || null);
    } catch (err: any) {
      setPreviewError(err?.message || 'Failed to load leader invitation preview.');
      setRecipients([]);
      setSelectedIds([]);
    } finally {
      setLoadingPreview(false);
    }
  };

  useEffect(() => {
    const handleClick = (e: MouseEvent) => {
      const target = e.target as HTMLElement | null;
      const btn = target?.closest('button[data-ems-leader-invite]') as HTMLButtonElement | null;
      if (!btn) return;
      e.preventDefault();
      const email = btn.getAttribute('data-leader-email') || '';
      void openModal(email);
    };
    document.addEventListener('click', handleClick);
    return () => document.removeEventListener('click', handleClick);
  }, [rootUrl, nonce]);

  const handleToggleRecipient = (id: number) => {
    setSelectedIds((prev) => (prev.includes(id) ? prev.filter((x) => x !== id) : [...prev, id]));
  };

  const handleToggleSelectAll = () => {
    if (selectedIds.length === recipients.length) {
      setSelectedIds([]);
    } else {
      setSelectedIds(recipients.map((r) => r.expedition_signup_id));
    }
  };

  const handleDispatch = async () => {
    const selectedEmails = recipients
      .filter((r) => selectedIds.includes(r.expedition_signup_id))
      .map((r) => r.recipient_to || r.explorer_email)
      .filter(Boolean);

    if (selectedEmails.length === 0) return;

    setDispatching(true);
    setDispatchError(null);
    try {
      const res = await fetch(`${rootUrl}/notifications/leader-invite/dispatch`, {
        method: 'POST',
        headers: {
          'Content-Type': 'application/json',
          'X-WP-Nonce': nonce,
        },
        body: JSON.stringify({ emails: selectedEmails }),
      });
      const data = await res.json();
      if (!res.ok) {
        throw new Error(data?.message || 'Failed to dispatch leader invitations.');
      }
      setDispatchResult(data);
      setIsOpen(false);
    } catch (err: any) {
      setDispatchError(err?.message || 'Failed to dispatch leader invitations.');
    } finally {
      setDispatching(false);
    }
  };

  const handleClose = () => {
    const shouldReload = Boolean(dispatchResult && (dispatchResult.sent_count || 0) > 0);
    setIsOpen(false);
    if (shouldReload) {
      window.location.reload();
    }
  };

  return (
    <>
      {dispatchResult && (
        <div className="notice notice-success is-dismissible" role="status" style={{ marginTop: '12px' }}>
          <p>
            Sent <strong>{dispatchResult.sent_count ?? 0}</strong> leader invitation email(s).
            {(dispatchResult.failed_count ?? 0) > 0 ? ` Failed: ${dispatchResult.failed_count}.` : ''}
          </p>
        </div>
      )}
      <TeamEmailDispatchModal
        isOpen={isOpen}
        onClose={handleClose}
        mode="leader_invite"
        title={targetEmail ? `Send Leader Invitation — ${targetEmail}` : 'Invite All Uninvited Unit Leaders'}
        subtitle="Uses the Unit Leader Invitation template & addressing policy"
        recipients={recipients}
        loadingPreview={loadingPreview}
        previewError={previewError}
        sampleEmail={sampleEmail}
        selectedIds={selectedIds}
        onToggleRecipient={handleToggleRecipient}
        onToggleSelectAll={handleToggleSelectAll}
        dispatching={dispatching}
        dispatchError={dispatchError}
        dispatchResult={dispatchResult}
        onDispatch={handleDispatch}
        emptyMessage="All unit leaders with valid emails have already been invited or logged in."
      />
    </>
  );
};

const mountEl = document.getElementById('ems-leader-invite-root');
if (mountEl) {
  createRoot(mountEl).render(<LeaderInviteBridge />);
}
