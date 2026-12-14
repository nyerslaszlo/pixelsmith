import { trans } from 'laravel-vue-i18n';
import { dashboard } from '@/routes';
import { index as financialReport } from '@/routes/admin/financial-report';
import { edit as editPricing } from '@/routes/admin/pricing';

export type AppNavigationItem = {
    key: string;
    label: string;
    to: string;
    icon: string;
    target?: string;
};

export function adminNavigation(): AppNavigationItem[] {
    return [
        {
            key: 'studio',
            label: trans('Studio'),
            to: dashboard().url,
            icon: 'i-lucide-sparkles',
        },
        {
            key: 'financial-report',
            label: trans('Financial report'),
            to: financialReport().url,
            icon: 'i-lucide-chart-no-axes-combined',
        },
        {
            key: 'pricing',
            label: trans('Pricing settings'),
            to: editPricing().url,
            icon: 'i-lucide-badge-percent',
        },
    ];
}
