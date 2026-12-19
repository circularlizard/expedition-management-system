export interface RouteContextDTO {
  expeditionId: number;
  expeditionTitle?: string;
  teamId?: number;
  teamName?: string;
  assignedSupervisors?: string[];
  assignedAssessors?: string[];
}

export interface RouteCardSubmissionDTO {
  submissionId: number;
  expeditionId: number;
  teamId: number;
  routeData: Record<string, unknown>;
  status: ApprovalStatus;
  submittedAt?: string;
}

export type ApprovalStatus = 'draft' | 'submitted' | 'approved' | 'rejected' | 'changes_requested';

export type NotificationStatus = 'draft' | 'notified' | 're_notify_needed';

export type OfferStatus = 'pending' | 'accepted' | 'queried' | 'declined';

export type MemberResolutionAction = 'assign_pending' | 'split_date' | 'remove_from_cohort';

export interface DateIntersectionSummary {
  expeditionId: number;
  eventCode?: string;
  title?: string;
  startDate?: string;
  endDate?: string;
  totalMembers: number;
  availableCount: number;
  unavailableCount: number;
  unavailableMemberIds: number[];
  isFullMatch: boolean;
  teamSizeValid: boolean;
  firstAidQualifiedCount: number;
  ruleOfTwoMet: boolean;
}

export interface CohortMemberDTO {
  id: number;
  cohortId: number;
  expeditionSignupId: number;
  scoutId: number;
  firstName: string;
  lastName: string;
  unitName?: string;
  district?: string;
  firstAidLevel?: string;
  firstAidValidUntil?: string | null;
  hasAsn?: boolean;
  availableEventCodes?: string[];
  practiceStatus?: NotificationStatus;
  qualifierStatus?: NotificationStatus;
  resolutionAction?: MemberResolutionAction | null;
  createdAt?: string;
  updatedAt?: string;
}

export interface CohortDTO {
  id: number;
  name: string;
  dofeLevel: string;
  transportMode: string;
  practiceExpeditionId: number | null;
  qualifierExpeditionId: number | null;
  practiceTeamPostId: number | null;
  qualifierTeamPostId: number | null;
  cohortStatus: string;
  notes?: string | null;
  createdBy: number;
  createdAt: string;
  updatedAt: string;
  members?: CohortMemberDTO[];
  practiceDateIntersection?: DateIntersectionSummary | null;
  qualifierDateIntersection?: DateIntersectionSummary | null;
}

export interface NotificationPreviewRecipientDTO {
  expeditionSignupId: number;
  scoutId: number;
  name: string;
  email?: string;
  currentStatus: NotificationStatus;
}

export interface NotificationPreviewDTO {
  cohortId: number;
  expeditionId: number;
  stage: 'practice' | 'qualifier';
  teamPostId?: number | null;
  recipientCount: number;
  recipients: NotificationPreviewRecipientDTO[];
  subject: string;
  bodyPreview: string;
  canSend: boolean;
  warnings?: string[];
}

export interface TeamReadinessRowDTO {
  teamId: number;
  teamName: string;
  teamCode: string;
  cohortId?: number | null;
  expeditionId: number;
  eventCode: string;
  eventTitle: string;
  stage: 'practice' | 'qualifier' | 'training';
  dofeLevel: string;
  transportMode: string;
  startDate?: string;
  endDate?: string;
  memberCount: number;
  teamSizeValid: boolean;
  offerCounts: Record<NotificationStatus, number>;
  firstAidQualifiedCount: number;
  ruleOfTwoMet: boolean;
  earliestFirstAidExpiry?: string | null;
  trainingCompletionPercent: number;
  routeCardStatus: ApprovalStatus | 'not_started';
  routeCardSubmissionId?: number | null;
}

export type TeammatePreferenceType = 'prefer' | 'avoid';

export type TeammateMatchStatus =
  | 'auto_matched'
  | 'confirmed'
  | 'ambiguous'
  | 'cross_bucket'
  | 'unit_preference'
  | 'not_found'
  | 'ignored';

export type ExplorerGender = 'male' | 'female' | 'other' | '';

export interface PreferenceCandidateDTO {
  signup_id: number;
  explorer_name: string;
  unit_name: string;
  dofe_level: string;
  transport_mode: string;
  shared_code_count: number;
  gender?: ExplorerGender;
  score?: number;
  reason?: string;
}

export interface PreferenceTokenDTO {
  id: number;
  source_signup_id: number;
  target_signup_id: number | null;
  wishlist_hash: string;
  raw_token: string;
  unit_hint: string | null;
  preference_type: TeammatePreferenceType;
  match_status: TeammateMatchStatus;
  confidence_score: number;
  flag_negation: boolean;
  candidates: PreferenceCandidateDTO[];
  resolved_target_name?: string | null;
  resolved_target_unit?: string | null;
}

export interface PreferenceQueueItemDTO {
  source_signup_id: number;
  explorer_name: string;
  unit_name: string;
  unit_short_code?: string;
  dofe_level: string;
  transport_mode: string;
  gender?: ExplorerGender;
  wishlist_raw: string;
  wishlist_hash: string;
  tokens: PreferenceTokenDTO[];
}

export interface SelectableExpeditionDTO {
  expedition_id: number;
  event_code: string;
  title: string;
  stage: 'practice' | 'qualifier';
  dofe_level: string;
  transport_mode: string;
  start_date?: string;
  end_date?: string;
  available_count: number;
  cost_display?: string;
}

export interface DuplicateSignupWarningDTO {
  explorer_name: string;
  scout_id: number;
  signup_ids: number[];
}

export interface PreferenceQueueResponseDTO {
  items: PreferenceQueueItemDTO[];
  summary: {
    total: number;
    needs_review: number;
    auto_matched: number;
    confirmed: number;
    ignored: number;
    bucket_signups_count?: number;
    full_season_signups_count?: number;
    duplicate_signups?: DuplicateSignupWarningDTO[];
  };
}

export interface PreferenceDecisionItemDTO {
  id?: number;
  target_signup_id: number | null;
  preference_type: TeammatePreferenceType;
  match_status: 'confirmed' | 'ignored';
  raw_token?: string;
}

export interface SolverWeightsDTO {
  avoid_exclusion: number;
  cross_stage_continuity: number;
  code_availability: number;
  mutual_wishlist: number;
  one_way_wishlist: number;
  solo_gender_penalty: number;
  solo_unit_district_penalty: number;
  small_team_penalty: number;
  same_unit: number;
  same_district: number;
  first_aid_presence: number;
}

export interface ProposedTeamMemberDTO {
  expedition_signup_id: number;
  scout_id: number;
  name: string;
  unit_name: string;
  gender?: ExplorerGender;
  has_first_aid: boolean;
  practice_available: boolean;
  qualifier_available: boolean;
  resolution_status: 'ok' | 'date_conflict_pending' | 'split_date';
}

export interface ProposedTeamDTO {
  temp_id: string;
  team_name: string;
  dofe_level: string;
  transport_mode: string;
  practice_expedition_id: number | null;
  practice_code: string;
  qualifier_expedition_id: number | null;
  qualifier_code: string;
  members: ProposedTeamMemberDTO[];
  friend_match_count: number;
  has_first_aid: boolean;
  score: number;
}

export interface ExpeditionCapacitySummaryDTO {
  expedition_id: number;
  event_code: string;
  title: string;
  stage: 'practice' | 'qualifier';
  locked_teams: number;
  proposed_teams: number;
  total_teams: number;
  max_teams: number | null;
}

export interface SolverCompromisesDTO {
  date_conflict_pending: Array<{
    expedition_signup_id: number;
    explorer_name: string;
    team_name: string;
    stage: 'practice' | 'qualifier';
    event_code: string;
  }>;
  split_date: Array<{
    expedition_signup_id: number;
    explorer_name: string;
    practice_team: string;
    qualifier_team: string;
  }>;
  unfulfilled_mutual_pairs: Array<{
    source_signup_id: number;
    source_name: string;
    target_signup_id: number;
    target_name: string;
  }>;
  solo_gender_teams?: Array<{
    team_name: string;
    stage: string;
    solo_gender: 'male' | 'female';
    explorer_name: string;
  }>;
}

export interface SolverProposalDTO {
  scope: 'bucket' | 'full_season';
  buckets_solved: Array<{ dofe_level: string; transport_mode: string }>;
  proposed_teams: ProposedTeamDTO[];
  expedition_capacity: ExpeditionCapacitySummaryDTO[];
  compromises: SolverCompromisesDTO;
  warnings: string[];
  stats: {
    total_explorers: number;
    total_teams: number;
    mutual_pairs_fulfilled: number;
    mutual_pairs_total: number;
    first_aid_teams_covered: number;
  };
}

export interface SolverApplyRequestDTO {
  proposed_teams: ProposedTeamDTO[];
  replace_existing_drafts: boolean;
  buckets: Array<{ dofe_level: string; transport_mode: string }>;
}

export interface SolverApplyResponseDTO {
  created_teams: number;
  created_members: number;
  cleared_draft_teams: number;
  preserved_notified_teams: number;
}

export type AddressingPolicyPrimaryTo = 'explorer' | 'parent' | 'unit_leader' | 'lic' | 'admin';

export type AddressingPolicyLeaderCopyMode = 'single_digest' | 'per_email_bcc';

export interface AddressingPolicy {
  primary_to: AddressingPolicyPrimaryTo;
  cc_rules: {
    linked_parents: boolean;
    second_parent: boolean;
    unit_leader: boolean;
    assigned_lic: boolean;
    custom_emails: string[];
  };
  bcc_rules: {
    unit_leader: boolean;
    assigned_lic: boolean;
    shared_mailbox: boolean;
    custom_emails: string[];
  };
  leader_copy_mode: AddressingPolicyLeaderCopyMode;
  allow_dispatch_override: boolean;
  reply_to: string;
}

export interface BroadcastPreviewWarningDTO {
  code: string;
  severity?: 'warning' | 'error' | 'info' | string;
  message: string;
  count?: number;
}

export interface BroadcastPreviewRecipientDTO {
  expedition_signup_id: number;
  scout_id?: number;
  explorer_name: string;
  explorer_email: string;
  parent_email?: string;
  second_parent_email?: string;
  recipient_to: string;
  recipient_cc: string[];
  recipient_bcc?: string[];
  has_valid_email: boolean;
  notification_status: string;
  dofe_level?: string;
  transport_mode?: string;
  unit_name?: string;
  team_code?: string | null;
  cohort_id?: number | null;
  cohort_name?: string | null;
  is_networker?: boolean;
  shared_parent_email?: boolean;
  missing_parent_email?: boolean;
  warnings?: string[];
  gaps?: string[];
}

export interface BroadcastPreviewDTO {
  audience_summary: {
    matched_count: number;
    parent_cc_count: number;
    no_email_count: number;
    deduplicated_merged_count: number;
    blocker_count?: number;
  };
  warnings: BroadcastPreviewWarningDTO[];
  blockers: BroadcastPreviewWarningDTO[];
  recipients: BroadcastPreviewRecipientDTO[];
  sample_preview: {
    explorer_name?: string;
    to: string;
    cc: string[];
    bcc?: string[];
    subject: string;
    html: string;
  } | null;
}

export interface BroadcastDispatchResultDTO {
  batch_id: string;
  queued_count: number;
  digest_queued: boolean;
  status: 'queued' | 'processing' | 'completed' | 'failed';
}

export interface BatchProgressDTO {
  batch_id: string;
  total: number;
  queued: number;
  sent: number;
  failed: number;
  skipped_no_email: number;
  status: 'queued' | 'processing' | 'completed' | 'failed';
}

export interface PublicOfferTokenDTO {
  explorer_display_name: string;
  dofe_level: string;
  transport_mode: string;
  team_code: string;
  training_dates?: string | null;
  practice_dates: string | null;
  qualifier_dates: string | null;
  expedition_cost?: string;
  date_conflict_pending: boolean;
  offer_status: OfferStatus | string;
  actor_role: 'parent' | 'networker' | 'explorer' | string;
  communicated_deadline: string | null;
  offer_acceptance_declaration: string;
  offer_decline_disclaimer?: string | null;
  offer_change_response_notice?: string | null;
  is_expired: boolean;
  is_superseded: boolean;
  can_respond: boolean;
  block_reason: string | null;
}

export type VolunteerPathway = 'expeditions' | 'non_event' | 'both';

export type VolunteerPvgStatus = 'yes' | 'no' | 'in_progress';

export type VolunteerAvailabilityStatus = 'yes' | 'no' | 'if_needed';

export type VolunteerAttendanceScope = 'full' | 'partial';

export interface VolunteerPermitOptionDTO {
  slug: string;
  label: string;
  category: string;
  requiresNotes?: boolean;
}

export interface VolunteerNonEventRoleDTO {
  slug: string;
  label: string;
  description: string;
  infoUrl: string;
  enabled: boolean;
}

export type VolunteerOvernightPreference = 'yes' | 'no' | 'unsure';

export interface VolunteerPortalEventDTO {
  id: number;
  title: string;
  code: string;
  stage: 'training' | 'practice' | 'qualifier' | string;
  awardLevel: string;
  transportMode: string;
  startDate: string;
  endDate: string;
  startTime?: string;
  endTime?: string;
  location: string;
  generalLocation?: string;
  details: string;
  scopes?: string[];
}

export interface VolunteerPartialDetailsDTO {
  days?: string[];
  nights?: string[];
  canStayOvernight?: VolunteerOvernightPreference | '';
}

export interface VolunteerAvailabilityEntryDTO {
  expeditionPostId: number;
  status: VolunteerAvailabilityStatus;
  attendanceScope: VolunteerAttendanceScope;
  partialDays?: string[];
  partialNights?: string[];
  partialOvernight?: VolunteerOvernightPreference | '';
  partialNotes?: string;
  partialDetails?: VolunteerPartialDetailsDTO | null;
}

export interface VolunteerProfileDTO {
  id?: number;
  firstName: string;
  lastName: string;
  email: string;
  phone?: string;
  pathway: VolunteerPathway;
  holdsAdultRole: boolean;
  scoutsMembershipNumber?: string;
  holdsScoutsPvg?: VolunteerPvgStatus | null;
  permitsQualifications: string[];
  permitsOtherDetails?: string;
  nonEventRoles: string[];
  maxPracticeEvents?: number | null;
  maxQualifierEvents?: number | null;
  maxTotalEvents?: number | null;
  updatedAt?: string;
}

export interface VolunteerPortalStateDTO {
  mode: 'new' | 'returning' | 'invalid_token';
  error?: string;
  profile: VolunteerProfileDTO | null;
  availability: VolunteerAvailabilityEntryDTO[];
  events: VolunteerPortalEventDTO[];
  nonEventRoles: VolunteerNonEventRoleDTO[];
  accountExists: boolean;
  emailMismatch: boolean;
  magicTokenValid?: boolean;
}

export interface VolunteerSignupPayloadDTO {
  pathway: VolunteerPathway;
  firstName: string;
  lastName: string;
  email: string;
  phone?: string;
  holdsAdultRole: boolean;
  scoutsMembershipNumber?: string;
  holdsScoutsPvg?: VolunteerPvgStatus | null;
  permitsQualifications: string[];
  permitsOtherDetails?: string;
  nonEventRoles: string[];
  maxPracticeEvents?: number | null;
  maxQualifierEvents?: number | null;
  maxTotalEvents?: number | null;
  availability: VolunteerAvailabilityEntryDTO[];
  magicToken?: string;
}

export interface VolunteerSignupResponseDTO {
  success: boolean;
  volunteerId: number;
  isUpdate: boolean;
  accountExists: boolean;
  magicToken?: string;
  profile?: VolunteerProfileDTO;
  availability?: VolunteerAvailabilityEntryDTO[];
  message?: string;
}

export interface VolunteerPortalConfigDTO {
  restUrl: string;
  nonce: string;
  portalUrl: string;
  loginUrl: string;
  registerUrl: string;
  pluginUrl?: string;
  osmLogoUrl?: string;
  currentUser: {
    id: number;
    email: string;
    firstName: string;
    lastName: string;
    displayName: string;
  } | null;
  magicToken: string;
  scopeFilter?: string;
  nonEventRoles: VolunteerNonEventRoleDTO[];
}
