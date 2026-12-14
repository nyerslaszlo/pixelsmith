import type { CreditReservation } from './credit';
import type { QuoteEstimate, TokenUsage } from './pricing';

export type GenerationStatus = 'queued' | 'processing' | 'succeeded' | 'failed';
export type BackgroundJobStatus =
    | 'pending'
    | 'running'
    | 'completed'
    | 'failed';

export type GenerationJob = {
    type: 'submission' | 'reconciliation';
    status: BackgroundJobStatus;
    queued_at: string;
    available_at: string | null;
    started_at: string | null;
    finished_at: string | null;
};

export type WebhookReceipt = {
    id: number;
    provider_event_id: string;
    type: string;
    processing_state:
        | 'processed'
        | 'unknown_generation'
        | 'terminal_conflict'
        | 'failed';
    processing_error: string | null;
    delivery_attempt: number | null;
    signature_timestamp: string;
    received_at: string;
    processed_at: string | null;
};

export type GenerationFailureType =
    | 'ambiguous'
    | 'service_unavailable'
    | 'content_policy'
    | 'invalid_request'
    | 'submission_conflict'
    | 'daily_limit'
    | 'provider_unavailable'
    | 'generation_failed';

export type GenerationJobDiagnostics = GenerationJob & {
    progress: string | null;
    queue_uuid: string | null;
    attempts: number;
    failure_code: string | null;
    failure_message: string | null;
    last_attempt_at: string | null;
    failed_at: string | null;
};

export type GenerationDiagnostics = {
    owner: {
        name: string;
        email: string;
    };
    provider_id: string | null;
    provider_error_code: string | null;
    actual_provider_cost: string | null;
    jobs: GenerationJobDiagnostics[];
    webhook_events: WebhookReceipt[];
    unmatched_webhook_events: WebhookReceipt[];
};

export type Generation = {
    uuid: string;
    prompt: string;
    size: string;
    quality: string;
    reference_images: string[];
    status: GenerationStatus;
    stalled: boolean;
    failure: { type: GenerationFailureType } | null;
    can_retry: boolean;
    diagnostics?: GenerationDiagnostics;
    quote: {
        rates: Record<string, string>;
        markup_percentage: string;
        estimates: {
            minimum: QuoteEstimate;
            nominal: QuoteEstimate;
            maximum: QuoteEstimate;
        };
    };
    usage: (TokenUsage & { total_tokens?: number }) | null;
    actual_user_charge: string | null;
    reservation: CreditReservation | null;
    image_url: string | null;
    image_url_expires_at: string | null;
    provider_created_at: string | null;
    provider_started_at: string | null;
    provider_completed_at: string | null;
    accepted_at: string | null;
    completed_at: string | null;
    created_at: string;
    retry_of_uuid: string | null;
    job: GenerationJob | null;
};

export type PaginatedGenerations = {
    data: Generation[];
    current_page: number;
    last_page: number;
    total: number;
    prev_page_url: string | null;
    next_page_url: string | null;
};
