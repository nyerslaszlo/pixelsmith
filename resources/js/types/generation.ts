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
    progress: string | null;
    queued_at: string;
    available_at: string | null;
    started_at: string | null;
    finished_at: string | null;
};

export type Generation = {
    uuid: string;
    prompt: string;
    size: string;
    quality: string;
    reference_images: string[];
    status: GenerationStatus;
    stalled: boolean;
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
    actual_provider_cost: string | null;
    actual_user_charge: string | null;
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
