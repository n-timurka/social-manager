export function formatFeedType(type: string): string {
    return type.toLowerCase() === 'atom' ? 'Atom' : 'RSS';
}

export function formatFeedDate(value: string | null): string {
    if (!value) {
        return 'Unknown date';
    }

    return new Date(value).toLocaleDateString(undefined, {
        year: 'numeric',
        month: 'short',
        day: 'numeric',
    });
}

export function formatFeedDateTime(value: string | null): string {
    if (!value) {
        return 'Unknown date';
    }

    return new Date(value).toLocaleString(undefined, {
        year: 'numeric',
        month: 'short',
        day: 'numeric',
        hour: '2-digit',
        minute: '2-digit',
    });
}
