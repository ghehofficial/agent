export type PaginationLink = {
    url: string | null;
    label: string;
    active: boolean;
};

/** Laravel's length-aware paginator, as Inertia receives it. */
export type Paginated<T> = {
    data: T[];
    current_page: number;
    last_page: number;
    per_page: number;
    total: number;
    from: number | null;
    to: number | null;
    links: PaginationLink[];
    prev_page_url: string | null;
    next_page_url: string | null;
};

export type NotificationTone = 'info' | 'success' | 'warning' | 'error';

export type PortalNotification = {
    id: string;
    title: string;
    body: string;
    url: string | null;
    icon: string;
    tone: NotificationTone;
    read_at: string | null;
    created_at: string | null;
};

export type NotificationFeed = {
    unread: number;
    items: PortalNotification[];
};

export type Severity = 'info' | 'warning' | 'critical';

export type RoleOption = {
    id: number;
    name: string;
    slug?: string;
};
