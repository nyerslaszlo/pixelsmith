export type TokenTotals = {
    input_text_tokens: number;
    input_image_tokens: number;
    output_tokens: number;
    reasoning_tokens: number;
};

export type ProviderTotals = TokenTotals & {
    generations: number;
    cost_usd: string;
};

export type ProviderDay = ProviderTotals & {
    date: string;
};

export type LocalTotals = {
    generation_count: number;
    credit_spend: string;
    provider_cost: string;
    profit: string;
};

export type LocalRange = LocalTotals & {
    tokens: TokenTotals;
    tokens_complete: boolean;
};

export type ReconciliationStatus = 'match' | 'mismatch' | 'unavailable';

export type DailyReconciliation = {
    status: ReconciliationStatus;
    generation_count_difference: number | null;
    provider_cost_difference: string | null;
    token_differences: TokenTotals | null;
    tokens_status: 'available' | 'incomplete' | 'unavailable';
};

export type DailyRow = LocalTotals & {
    date: string;
    tokens: TokenTotals;
    tokens_complete: boolean;
    discrepancy_count: number;
    provider: ProviderDay | null;
    reconciliation: DailyReconciliation;
};

export type FinancialRow = LocalTotals & {
    date: string;
    user: { id: number; name: string; email: string };
};

export type RangeDifference = {
    generation_count: number;
    provider_cost: string;
    tokens: TokenTotals;
    tokens_status: 'available' | 'incomplete';
};

export type RangeReconciliation = {
    status: ReconciliationStatus;
    local: LocalRange;
    provider_total: ProviderTotals | null;
    provider_daily_total: ProviderTotals | null;
    provider_total_difference: RangeDifference | null;
    provider_daily_difference: RangeDifference | null;
};

export type ProviderAttribution = {
    fingerprint: string;
    included_generation_count: number;
    excluded_generation_count: number;
    different_fingerprint_count: number;
    legacy_generation_count: number;
};

export type FinancialDiscrepancy = {
    generation_uuid: string;
    user: { id: number; name: string };
    date: string | null;
    type: string;
    message: string;
};
