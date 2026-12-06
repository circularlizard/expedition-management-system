import type { PublicOfferTokenDTO } from '@seee/contracts';

export type { PublicOfferTokenDTO };

export type OfferAction = 'accept' | 'query' | 'decline';

export interface OfferRespondResponseDTO {
    offer_status: 'accepted' | 'queried' | 'declined' | string;
    offer_responded_at?: string | null;
    message?: string;
}

export interface OfferConfirmConfig {
    restUrl: string;
    portalUrl: string;
}
