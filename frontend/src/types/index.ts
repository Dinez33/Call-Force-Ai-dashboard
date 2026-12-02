export type AdminRole = 'super_admin' | 'finance' | 'support';

export interface StaffUser {
  id: number;
  name: string;
  email: string;
  role: AdminRole;
  role_label: string;
  permissions: string[];
  two_factor_enabled: boolean;
  last_login_at: string | null;
}

export interface PaginatedResponse<T> {
  data: T[];
  current_page: number;
  last_page: number;
  per_page: number;
  total: number;
  from: number | null;
  to: number | null;
}

export interface Organization {
  id: number;
  name: string;
  slug: string;
  billing_email: string;
  phone: string | null;
  status: 'active' | 'inactive';
  has_sms: boolean;
  has_call_transfer: boolean;
  has_caller_memory: boolean;
  wallet_balance_credits: number;
  max_concurrent_calls: number;
  notes: string | null;
  created_at: string;
  updated_at: string;
  deleted_at: string | null;
  agents_count?: number;
  campaigns_count?: number;
  total_revenue_cents?: number | null;
  total_profit_cents?: number | null;
}

export interface Agent {
  id: number;
  organization_id: number;
  organization?: { id: number; name: string; status: string };
  name: string;
  phone_number: string;
  voice: string;
  languages: string[];
  direction: 'inbound' | 'outbound' | 'both';
  call_type: 'sip' | 'web';
  status: 'active' | 'inactive';
  sip_uri: string | null;
  system_prompt: string | null;
  transfer_enabled: boolean;
  transfer_number: string | null;
  transfer_condition: string | null;
  transfer_timeout_seconds: number;
  warm_transfer: boolean;
  created_at: string;
}

export interface CreditPackage {
  id: number;
  name: string;
  slug: string;
  description: string | null;
  price_cents: number;
  currency: string;
  credits_given: number;
  status: 'active' | 'inactive';
  sort_order: number;
  purchases_count?: number;
  completed_revenue_cents?: number | null;
}

export interface PackagePurchase {
  id: number;
  organization_id: number;
  package_id: number;
  organization?: { id: number; name: string };
  package?: { id: number; name: string; credits_given?: number; price_cents?: number };
  initiated_by?: { id: number; name: string } | null;
  stripe_session_id: string | null;
  stripe_payment_intent_id: string | null;
  amount_cents: number;
  currency: string;
  credits_given: number;
  status: 'pending' | 'completed' | 'failed' | 'refunded';
  checkout_url: string | null;
  completed_at: string | null;
  created_at: string;
}

export interface GatewayConfig {
  id: number | null;
  provider: string;
  is_active: boolean;
  is_test_mode: boolean;
  publishable_key_masked: string | null;
  secret_key_masked: string | null;
  webhook_secret_masked: string | null;
  has_publishable_key: boolean;
  has_secret_key: boolean;
  has_webhook_secret: boolean;
  updated_at: string | null;
}

export interface CallTransaction {
  id: number;
  organization_id: number;
  agent_id: number;
  campaign_id: number | null;
  call_sid: string;
  direction: 'inbound' | 'outbound';
  call_type: 'sip' | 'web';
  from_number: string;
  to_number: string;
  duration_seconds: number;
  cost_cents: number;
  revenue_cents: number;
  profit_cents: number;
  credits_deducted: number;
  status: string;
  occurred_at: string;
  organization?: { id: number; name: string };
  agent?: { id: number; name: string; phone_number?: string; call_type?: string };
}

export interface OrganizationFinanceRow {
  id: number;
  name: string;
  status: 'active' | 'inactive';
  wallet_balance_credits: number;
  total_calls: number;
  total_duration_seconds: number;
  total_cost_cents: number;
  total_revenue_cents: number;
  total_profit_cents: number;
  margin_pct: number;
}

export type CampaignStatus = 'queued' | 'running' | 'paused' | 'completed' | 'stopped';
export type ContactStatus =
  | 'pending'
  | 'dialing'
  | 'in_progress'
  | 'ended'
  | 'declined'
  | 'unanswered'
  | 'failed'
  | 'cancelled';

export interface Campaign {
  id: number;
  organization_id: number;
  agent_id: number;
  organization?: { id: number; name: string; max_concurrent_calls: number };
  agent?: { id: number; name: string; phone_number: string; call_type: string };
  name: string;
  outbound_number: string;
  status: CampaignStatus;
  total_contacts: number;
  source_filename: string | null;
  custom_columns: string[] | null;
  started_at: string | null;
  paused_at: string | null;
  completed_at: string | null;
  stopped_at: string | null;
  created_at: string;
  pending_count?: number;
  dialing_count?: number;
  in_progress_count?: number;
  ended_count?: number;
  declined_count?: number;
  unanswered_count?: number;
  failed_count?: number;
  cancelled_count?: number;
  total_duration_seconds?: number;
}

export interface CampaignContact {
  id: number;
  campaign_id: number;
  phone_number: string;
  name: string | null;
  context: string | null;
  custom_fields: Record<string, string> | null;
  status: ContactStatus;
  attempts: number;
  duration_seconds: number;
  outcome_reason: string | null;
  last_dialed_at: string | null;
  ended_at: string | null;
}

export interface AuditLog {
  id: number;
  user_id: number | null;
  user_name: string | null;
  user_role: string | null;
  action: string;
  entity_type: string | null;
  entity_id: number | null;
  summary: string;
  old_values: Record<string, unknown> | null;
  new_values: Record<string, unknown> | null;
  ip_address: string | null;
  created_at: string;
}

export interface DashboardData {
  organizations: { total: number; active: number; inactive: number };
  agents: { total: number; active: number; inactive: number };
  calls_this_month: number;
  calls_prev_month: number;
  active_campaigns: number;
  this_month: {
    revenue_cents: number;
    cost_cents: number;
    profit_cents: number;
    margin_pct: number;
  };
  all_time: {
    total_calls: number;
    revenue_cents: number;
    cost_cents: number;
    profit_cents: number;
    margin_pct: number;
  };
  monthly_series: Array<{
    month: string;
    label: string;
    calls_count: number;
    revenue_usd: number;
    cost_usd: number;
    profit_usd: number;
  }>;
  low_balance_organizations: Array<{
    id: number;
    name: string;
    wallet_balance_credits: number;
    status: string;
  }>;
  recent_purchases: PackagePurchase[];
}

