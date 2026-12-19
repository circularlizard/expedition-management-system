export interface TrainingSummary {
    total: number;
    complete: number;
    percent: number;
}

export type FirstAidLevel = 'none' | 'first_response' | 'full_first_aid';

export interface Member {
    id?: number;
    user_id: number;
    first_name: string;
    last_name: string;
    scout_id?: number;
    patrol?: string;
    unit?: string;
    first_aid_level?: FirstAidLevel;
    training?: TrainingSummary;
    has_asn?: boolean;
}

export interface Team {
    ID: number;
    post_title: string;
    ems_team_code: string;
    ems_team_number: number;
    event_id: number;
    member_count?: number;
    size_warning?: boolean;
    members?: Member[];
}

export interface RouteWaypoint {
    id: string;
    label: string;
    lat: number | null;
    lng: number | null;
    notes?: string;
}

export interface ExpeditionRouteDay {
    day_number: number;
    date?: string;
    start: RouteWaypoint;
    checkpoints: RouteWaypoint[];
    end: RouteWaypoint;
}

export interface Expedition {
    ID: number;
    post_title: string;
    season_id?: number;
    ems_event_code: string;
    ems_expedition_code?: string;
    ems_type: 'training' | 'practice' | 'qualifying';
    ems_transport?: 'hillwalking' | 'biking' | 'paddling';
    ems_level: 'bronze' | 'silver' | 'gold' | 'multiple';
    ems_start_date: string;
    ems_end_date: string;
    ems_start_time?: string;
    ems_end_time?: string;
    ems_lic_name?: string;
    ems_lic_email?: string;
    ems_lic_phone?: string;
    ems_lic_private_email?: string;
    ems_lic_private_phone?: string;
    ems_lic_id?: string;
    ems_start_location?: string;
    ems_end_location?: string;
    ems_route_info?: string;
    ems_joining_instructions?: string;
    ems_route_days?: ExpeditionRouteDay[];
    ems_route_deadline?: string;
    ems_route_not_required?: string | boolean;
    _ems_exclude_from_volunteer_portal?: string | boolean;
    ems_volunteer_scopes?: string;
    _ems_cost_display?: string;
    ems_osm_event_id?: number | string;
    ems_status?: string;
    ems_route_status?: string;
    ems_req_assessors?: number | string;
    ems_req_volunteers?: number | string;
    ems_max_teams?: number | string;
    assigned_volunteers?: number;
    assigned_assessors?: number;
    routes_approved?: number;
    ems_first_aid_level?: 'none' | 'first_response' | 'full_first_aid';
    ems_expedition_whatsapp_explorers?: string;
    ems_expedition_whatsapp_parents?: string;
    ems_first_aid_requirements?: string;
    teams: Team[];
    member_count?: number;
    pool_count?: number;
}

export interface Season {
    ID: number;
    post_title: string;
    ems_season_year: string;
    ems_season_status: 'active' | 'archived';
    events: Expedition[];
}

export interface BoardData {
    seasons: Season[];
    explorers?: Explorer[];
    last_sync?: string | null;
}

export interface BoardConfig {
    root_url: string;
    nonce: string;
    admin_url?: string;
    plugin_url?: string;
    units?: any[];
}

export interface Explorer {
    scout_id: number;
    first_name: string;
    last_name: string;
    wp_user_id?: number;
    patrol?: string;
    first_aid_level?: FirstAidLevel;
    synced_at?: string | null;
    last_local_update_at?: string | null;
}

export interface OSMEvent {
    id: number;
    event_id: number;
    section_id: number;
    name: string;
    start_date?: string;
    end_date?: string;
    location?: string;
}


declare global {
    interface Window {
        emsExpeditionBoard: BoardConfig;
    }
}

