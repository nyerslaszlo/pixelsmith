import type { Generation } from '@/types';

export type GenerationChargeSelection = {
    kind: 'actual' | 'reservation' | 'estimate';
    amount: string;
};

export function generationCharge(
    generation: Generation,
): GenerationChargeSelection {
    if (generation.actual_user_charge !== null) {
        return {
            kind: 'actual',
            amount: generation.actual_user_charge,
        };
    }

    if (generation.reservation?.state === 'active') {
        return {
            kind: 'reservation',
            amount: generation.reservation.maximum_amount,
        };
    }

    return {
        kind: 'estimate',
        amount: generation.quote.estimates.nominal.user_charge,
    };
}
