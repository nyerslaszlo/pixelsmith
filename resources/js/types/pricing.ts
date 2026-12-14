export type TokenUsage = {
    input_text_tokens: number;
    input_image_tokens: number;
    output_tokens: number;
    reasoning_tokens: number;
};

export type QuoteEstimate = {
    tokens: TokenUsage;
    provider_cost: string;
    user_charge: string;
};

export type GenerationQuote = {
    quote_token: string;
    available_credits: string;
    reserved_credits: string;
    required_maximum_credits: string;
    affordable: boolean;
    currency: 'usd';
    markup_percentage: string;
    rates: {
        input_text_tokens: string;
        input_image_tokens: string;
        output_tokens: string;
        reasoning_tokens: string;
    };
    estimates: {
        minimum: QuoteEstimate;
        nominal: QuoteEstimate;
        maximum: QuoteEstimate;
    };
};
