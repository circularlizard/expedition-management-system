export type OfferAction = 'accept' | 'query' | 'decline';

export interface PublicOfferTokenDTO {
    explorer_display_name: string;
    dofe_level: string;
    transport_mode: string;
    team_code: string;
    practice_dates: string | null;
    qualifier_dates: string | null;
    date_conflict_pending: boolean;
    offer_status: 'pending' | 'accepted' | 'queried' | 'declined' | string;
    actor_role: 'parent' | 'networker' | string;
    communicated_deadline: string | null;
    offer_acceptance_declaration: string;
    is_expired: boolean;
    is_superseded: boolean;
    can_respond: boolean;
    block_reason: string | null;
}

export interface OfferRespondResponseDTO {
    offer_status: 'accepted' | 'queried' | 'declined' | string;
    offer_responded_at?: string | null;
    message?: string;
}

export interface OfferConfirmConfig {
    restUrl: string;
    portalUrl: string;
}
