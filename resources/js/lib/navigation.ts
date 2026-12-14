import { trans } from 'laravel-vue-i18n';
import { dashboard } from '@/routes';
import { index as financialReport } from '@/routes/admin/financial-report';
import { edit as editPricing } from '@/routes/admin/pricing';
import { create, index } from '@/routes/generations';

export type AppNavigationItem = {
    key: string;
    label: string;
    to: string;
    icon: string;
    target?: string;
};

export function mainNavigation(isAdmin: boolean): AppNavigationItem[] {
    return [
        {
            key: 'dashboard',
            label: trans('Dashboard'),
            to: dashboard().url,
            icon: 'i-lucide-layout-grid',
        },
        {
            key: 'generate',
            label: trans('Generate'),
            to: create().url,
            icon: 'i-lucide-sparkles',
        },
        {
            key: 'history',
            label: trans('History'),
            to: index().url,
            icon: 'i-lucide-history',
        },
        ...(isAdmin
            ? [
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
              ]
            : []),
    ];
}

export function externalNavigation(): AppNavigationItem[] {
    return [
        {
            key: 'repository',
            label: trans('Repository'),
            to: 'https://github.com/laravel/vue-starter-kit',
            target: '_blank',
            icon: 'i-lucide-folder-git-2',
        },
        {
            key: 'documentation',
            label: trans('Documentation'),
            to: 'https://laravel.com/docs/starter-kits#vue',
            target: '_blank',
            icon: 'i-lucide-book-open',
        },
    ];
}
