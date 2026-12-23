const PATHS = {
    overview: 'M4 13h6V4H4zM14 20h6v-9h-6zM4 20h6v-3H4zM14 7h6V4h-6z',
    globe: 'M12 21a9 9 0 1 0 0-18 9 9 0 0 0 0 18M3 12h18M12 3c2.5 2.5 3.8 5.7 3.8 9S14.500 18.500 12 21c-2.500-2.500-3.800-5.700-3.800-9S9.500 5.500 12 3',
    plug: 'M9 3v5M15 3v5M6 8h12v3a6 6 0 0 1-12 0zM12 17v4',
    key: 'M8 19a4 4 0 1 0 0-8 4 4 0 0 0 0 8M11 12l8-8M16 7l3 3',
    bolt: 'M13 3 5 14h6l-1 7 8-11h-6z',
    list: 'M8 6h12M8 12h12M8 18h12M4 6h.01M4 12h.01M4 18h.01',
    flask: 'M9 3h6M10 3v6l-5 9a2 2 0 0 0 1.800 3h10.400a2 2 0 0 0 1.800-3l-5-9V3M7.500 15h9',
    shuffle: 'M4 7h4l8 10h4M4 17h4l2-2.500M14 9.500 16 7h4M18 5l2 2-2 2M18 15l2 2-2 2',
    pointer: 'M5 4l6 16 2.500-6.500L20 11z',
    chart: 'M4 20V4M4 20h16M8 16v-4M12 16V8M16 16v-6',
    alert: 'M12 4 3 19h18zM12 10v4M12 16.500v.01',
    layers: 'M12 4 3 9l9 5 9-5zM3 14l9 5 9-5',
    book: 'M5 4h11a3 3 0 0 1 3 3v13H8a3 3 0 0 1-3-3zM5 17a3 3 0 0 1 3-3h11',
    settings: 'M4 7h10M18 7h2M4 17h2M10 17h10M16 9a2 2 0 1 0 0-4 2 2 0 0 0 0 4M8 19a2 2 0 1 0 0-4 2 2 0 0 0 0 4',
    menu: 'M4 7h16M4 12h16M4 17h16',
    close: 'M6 6l12 12M18 6 6 18',
    sun: 'M12 16a4 4 0 1 0 0-8 4 4 0 0 0 0 8M12 2v2M12 20v2M2 12h2M20 12h2M5 5l1.400 1.400M17.600 17.600 19 19M5 19l1.400-1.400M17.600 6.400 19 5',
    moon: 'M20 14.500A8 8 0 0 1 9.500 4 8 8 0 1 0 20 14.500',
    copy: 'M9 9h11v11H9zM5 15H4V4h11v1',
    check: 'M5 12.500 10 17l9-10',
    plus: 'M12 5v14M5 12h14',
    refresh: 'M20 11a8 8 0 1 0-1.500 6M20 5v6h-6',
    clock: 'M12 21a9 9 0 1 0 0-18 9 9 0 0 0 0 18M12 7v5l3 2',
    minus: 'M6 12h12',
    download: 'M12 4v11M7 11l5 5 5-5M5 20h14',
    users: 'M9 11a3.5 3.5 0 1 0 0-7 3.5 3.5 0 0 0 0 7M3 20a6 6 0 0 1 12 0M16 4.300a3.500 3.500 0 0 1 0 6.400M18 14.500A6 6 0 0 1 21 20',
    coins: 'M9 13a6 3 0 1 0 0-6 6 3 0 0 0 0 6M3 10v5c0 1.700 2.700 3 6 3s6-1.300 6-3v-5M15 9.500c3.300 0 6 1.300 6 3s-2.700 3-6 3M21 12.500v4c0 1.700-2.700 3-6 3-1.500 0-3-.300-4-.800',
    lock: 'M6 11h12v9H6zM8 11V8a4 4 0 0 1 8 0v3',
};

export type IconName = keyof typeof PATHS;

export function Icon({ name, className = 'size-4' }: { name: IconName; className?: string }) {
    return (
        <svg viewBox="0 0 24 24" fill="none" stroke="currentColor" strokeWidth="1.75" strokeLinecap="round" strokeLinejoin="round" aria-hidden="true" className={`shrink-0 ${className}`}>
            <path d={PATHS[name]} />
        </svg>
    );
}
