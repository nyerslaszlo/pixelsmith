import { trans } from 'laravel-vue-i18n';
import type {
    DailyRow,
    ReconciliationStatus,
    TokenTotals,
} from '@/types/financial-report';

export function formatReportDate(date: string): string {
    return new Date(`${date}T00:00:00Z`).toLocaleDateString('en', {
        month: 'short',
        day: 'numeric',
        year: 'numeric',
        timeZone: 'UTC',
    });
}

export function formatReportAmount(value: string | null): string {
    if (value === null) {
        return '—';
    }

    const negative = value.startsWith('-');
    const unsigned = negative ? value.slice(1) : value;
    const [whole, fraction = ''] = unsigned.split('.');
    const decimals = fraction.replace(/0+$/, '');

    return `${negative ? '-' : ''}$${whole}.${decimals || '0'}`;
}

export function formatReportNumber(value: number | null): string {
    return value === null ? '—' : new Intl.NumberFormat('en').format(value);
}

export function tokenTotal(tokens: TokenTotals): number {
    return (
        tokens.input_text_tokens +
        tokens.input_image_tokens +
        tokens.output_tokens +
        tokens.reasoning_tokens
    );
}

export function tokenDifference(day: DailyRow): number | null {
    if (
        day.provider === null ||
        day.reconciliation.token_differences === null
    ) {
        return null;
    }

    return tokenTotal(day.reconciliation.token_differences);
}

export function reconciliationStatusColor(
    status: ReconciliationStatus,
): 'success' | 'error' | 'neutral' {
    if (status === 'match') {
        return 'success';
    }

    return status === 'mismatch' ? 'error' : 'neutral';
}

export function reconciliationStatusLabel(
    status: ReconciliationStatus,
): string {
    return trans(status.charAt(0).toUpperCase() + status.slice(1));
}
