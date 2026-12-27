export class HttpError extends Error {
    constructor(
        public status: number,
        message: string,
    ) {
        super(message);
    }
}

function xsrfToken(): string {
    const match = document.cookie.match(/(?:^|; )XSRF-TOKEN=([^;]+)/);
    return match ? decodeURIComponent(match[1]) : '';
}

/** Anfragen, die keinen Seitenwechsel auslösen (Nachrichten, Likes, Nachladen). */
export async function http<T>(method: 'GET' | 'POST' | 'PUT' | 'DELETE', url: string, body?: object | FormData): Promise<T> {
    const headers: Record<string, string> = { Accept: 'application/json', 'X-Requested-With': 'XMLHttpRequest' };
    let payload: BodyInit | undefined;

    if (method !== 'GET') {
        headers['X-XSRF-TOKEN'] = xsrfToken();
    }
    if (body instanceof FormData) {
        payload = body;
    } else if (body) {
        headers['Content-Type'] = 'application/json';
        payload = JSON.stringify(body);
    }

    let response: Response;
    try {
        response = await fetch(url, { method, headers, body: payload, credentials: 'same-origin' });
    } catch {
        throw new HttpError(0, 'Keine Verbindung. Bitte prüfe dein Internet und versuche es noch einmal.');
    }

    if (response.ok) {
        return (response.status === 204 ? undefined : await response.json()) as T;
    }

    // Sitzung abgelaufen: Der Server leitet nach dem Neuladen zur Anmeldung.
    if (response.status === 401 || response.status === 419) {
        window.location.reload();
    }

    throw new HttpError(response.status, await errorMessage(response));
}

async function errorMessage(response: Response): Promise<string> {
    if (response.status === 413) {
        return 'Die Datei ist zu groß.';
    }
    if (response.status === 429) {
        return 'Das ging etwas zu schnell. Bitte warte kurz.';
    }
    if (response.status === 422) {
        const data = (await response.json().catch(() => null)) as { errors?: Record<string, string[]> } | null;
        return Object.values(data?.errors ?? {})[0]?.[0] ?? 'Bitte prüfe deine Eingabe.';
    }
    if (response.status === 403 || response.status === 404) {
        return 'Das ist nicht mehr verfügbar.';
    }
    return 'Das hat nicht geklappt. Bitte versuche es noch einmal.';
}
