export type BiFormat =
    | 'money'
    | 'number'
    | 'percent'
    | 'quantity'
    | 'decimal'
    | 'days';

export type BiMetric = {
    key: string;
    label: string;
    value: number | string | null;
    previous: number | string | null;
    format: BiFormat;
    direction: 'up' | 'down' | 'neutral';
    href: string | null;
    hint: string | null;
    highlight: boolean;
};

export type BiPoint = {
    key: string;
    label: string;
    value: string;
    previous: string | null;
};

export type BiSeries = {
    key: string;
    label: string;
    format: BiFormat;
    points: BiPoint[];
    secondary: { primary: string; label: string; points: BiPoint[] } | null;
};

export type BiRanking = {
    key: string;
    label: string;
    format: BiFormat;
    style: 'list' | 'bars';
    rows: {
        label: string;
        detail: string | null;
        value: number | string;
        href: string | null;
    }[];
    empty: string;
    hint: string | null;
};

export type BiAlert = {
    level: 'info' | 'warning' | 'danger';
    message: string;
    href: string | null;
    module: string;
};

export type BiSection = {
    module: string;
    title: string;
    href: string;
    bi_href: string;
    has_data: boolean;
    metrics: BiMetric[];
    series: BiSeries[];
    rankings: BiRanking[];
    alerts: BiAlert[];
    notes: string[];
};

export type BiPeriod = {
    preset: string;
    from: string;
    until: string;
    previous_from: string;
    previous_until: string;
    label: string;
    granularity: 'day' | 'month';
    days: number;
};
