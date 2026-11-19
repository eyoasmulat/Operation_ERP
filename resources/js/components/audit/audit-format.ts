const DATA_SCOPE_LABELS: Record<string, string> = {
    own: 'Own records only',
    unit: 'Department only',
    unit_tree: 'Department & sub-units',
    all: 'Entire company',
};

const RETENTION_LABELS: Record<string, string> = {
    security: 'Security & compliance log',
    hr: 'HR record',
    operational: 'Operational activity',
    access_noise: 'Sign-in / session activity',
};

const SOURCE_LABELS: Record<string, string> = {
    web: 'Web browser',
    api: 'API request',
    console: 'CLI command',
    job: 'Background job',
    system: 'System',
};

const OUTCOME_LABELS: Record<string, string> = {
    success: 'Success',
    denied: 'Denied',
    failed: 'Failed',
};

/** Turns `snake_case`, `kebab-case`, or `dot.case` slugs into readable Title Case words. */
export function titleCase(value: string | null | undefined): string {
    if (!value) {
        return '';
    }

    return value
        .replace(/[._-]+/g, ' ')
        .replace(/([a-z])([A-Z])/g, '$1 $2')
        .trim()
        .replace(/\b\w/g, (ch) => ch.toUpperCase());
}

/** Formats an audit subject into a human label, returning `—` when no record is attached. */
export function formatSubject(subject: { type?: string | null; id?: number | string | null }): string {
    const type = titleCase(subject.type);
    const hasId = subject.id !== null && subject.id !== undefined && String(subject.id) !== '';

    if (type && hasId) {
        return `${type} #${subject.id}`;
    }

    if (type) {
        return type;
    }

    return hasId ? `Record #${subject.id}` : '—';
}

/** Formats an event code (e.g. `account.invited` -> `Account: Invited`) when no registry label is available. */
export function formatActionName(action: string | null | undefined): string {
    if (!action) {
        return '—';
    }

    const dotIndex = action.indexOf('.');
    if (dotIndex === -1) {
        return titleCase(action);
    }

    const mod = titleCase(action.slice(0, dotIndex));
    const event = titleCase(action.slice(dotIndex + 1));

    return mod && event ? `${mod}: ${event}` : titleCase(action);
}

export function formatRetention(retention: string | null | undefined): string {
    if (!retention) {
        return '—';
    }

    return RETENTION_LABELS[retention] ?? titleCase(retention);
}

export function formatSource(
    source: string | null | undefined,
    method: string | null | undefined,
    routeName: string | null | undefined,
): { label: string; technical: string | null } {
    const label = source ? (SOURCE_LABELS[source] ?? titleCase(source)) : '';
    const technical = [method, routeName].filter(Boolean).join(' ') || null;

    return {
        label: label || (technical ? 'Application request' : '—'),
        technical,
    };
}

export function formatDataScope(scope: string | null | undefined): string {
    if (!scope) {
        return '—';
    }

    return DATA_SCOPE_LABELS[scope] ?? titleCase(scope);
}

export function formatOutcome(outcome: string | null | undefined): string {
    if (!outcome) {
        return '—';
    }

    return OUTCOME_LABELS[outcome] ?? titleCase(outcome);
}

/** Extracts Device type, OS, and Browser from a raw User-Agent string, preserving the full raw string. */
export function parseUserAgent(userAgent: string | null | undefined): { label: string; raw: string | null } {
    if (!userAgent) {
        return { label: '—', raw: null };
    }

    const isCli = /curl|postman|insomnia/i.test(userAgent);
    const deviceType = isCli
        ? 'API / CLI'
        : userAgent.includes('iPad') || userAgent.includes('Tablet') || (userAgent.includes('Android') && !userAgent.includes('Mobile'))
          ? 'Tablet'
          : userAgent.includes('iPhone') || userAgent.includes('Android') || userAgent.includes('Mobile')
            ? 'Mobile'
            : /Windows|Macintosh|Mac OS|Linux|CrOS/.test(userAgent)
              ? 'Desktop'
              : 'Device';

    const os = userAgent.includes('Windows NT 10.0')
        ? 'Windows 10/11'
        : userAgent.includes('Windows')
          ? 'Windows'
          : userAgent.includes('iPhone')
            ? 'iPhone (iOS)'
            : userAgent.includes('iPad')
              ? 'iPad (iPadOS)'
              : userAgent.includes('Android')
                ? 'Android'
                : userAgent.includes('CrOS')
                  ? 'ChromeOS'
                  : userAgent.includes('Mac OS') || userAgent.includes('Macintosh')
                    ? 'Mac (macOS)'
                    : userAgent.includes('Linux')
                      ? 'Linux'
                      : isCli
                        ? 'CLI client'
                        : 'Unknown OS';

    const edge = userAgent.match(/Edg\/(\d+)/);
    const opera = userAgent.match(/(?:OPR|Opera)\/(\d+)/);
    const chrome = userAgent.match(/Chrome\/(\d+)/);
    const firefox = userAgent.match(/Firefox\/(\d+)/);
    const safariVersion = userAgent.includes('Safari/') ? userAgent.match(/Version\/(\d+(?:\.\d+)?)/) : null;

    const browser = edge
        ? `Edge ${edge[1]}`
        : opera
          ? `Opera ${opera[1]}`
          : chrome
            ? `Chrome ${chrome[1]}`
            : firefox
              ? `Firefox ${firefox[1]}`
              : safariVersion
                ? `Safari ${safariVersion[1]}`
                : userAgent.includes('Safari/')
                  ? 'Safari'
                  : /curl/i.test(userAgent)
                    ? 'cURL'
                    : userAgent.includes('Postman')
                      ? 'Postman'
                      : null;

    return {
        label: browser ? `${deviceType} (${os}) · ${browser}` : `${deviceType} (${os})`,
        raw: userAgent,
    };
}

