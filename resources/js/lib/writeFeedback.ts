type WriteRequest = { id: string; key: string; timer: number; element?: HTMLElement; message?: HTMLElement; button?: HTMLButtonElement };

export function initializeWriteFeedback(): void {
    const originalFetch = window.fetch.bind(window);
    const uncertain = new Map<string, string>();
    const inFlight = new Map<string, WriteRequest>();
    const methods = new Set(['POST', 'PUT', 'PATCH', 'DELETE']);
    let container: HTMLElement | undefined;

    function requestKey(method: string, url: string): string | null {
        const target = new URL(url, window.location.href);
        if (!methods.has(method.toUpperCase()) || target.origin !== window.location.origin
            || ['/login', '/api/login', '/logout', '/api/logout'].includes(target.pathname)) return null;
        return `${method.toUpperCase()} ${target.pathname}`;
    }

    function showNotice(request: WriteRequest, message: string, check = false): void {
        if (!container) {
            container = document.createElement('div');
            container.className = 'fixed bottom-4 right-4 z-[9999] flex w-[min(24rem,calc(100vw-2rem))] flex-col gap-2';
            document.body.appendChild(container);
        }
        if (!request.element) {
            request.element = document.createElement('div');
            request.element.className = 'rounded-xl border border-slate-500 bg-slate-900 p-3 text-sm text-white shadow-lg';
            request.element.setAttribute('role', 'status');
            request.message = document.createElement('p');
            request.element.appendChild(request.message);
            container.appendChild(request.element);
        }
        request.message!.textContent = message;
        request.element.querySelectorAll('button').forEach(button => button.remove());
        const addButton = (label: string, action: () => void) => {
            const button = document.createElement('button');
            button.type = 'button';
            button.className = 'mr-3 mt-2 text-xs font-semibold text-indigo-300 underline';
            button.textContent = label;
            button.onclick = action;
            request.element!.appendChild(button);
        };
        if (check) addButton('Durumu kontrol et', () => { void checkStatus(request); });
        if (uncertain.has(request.key)) {
            addButton('Sayfayı yenile', () => window.location.reload());
            addButton('Kapat', () => request.element?.remove());
        }
    }

    async function checkStatus(request: WriteRequest): Promise<void> {
        try {
            const response = await originalFetch(`/api/write-status/${request.id}`, { headers: { Accept: 'application/json' }, cache: 'no-store' });
            if (!response.ok) throw new Error('status unavailable');
            const data = await response.json();
            if (data.state === 'responded') {
                showNotice(request, 'Sunucu işlem için yanıt vermiş. Tekrar göndermeden önce sayfayı yenileyip kaydı kontrol edin.');
            } else if (data.state === 'running') {
                showNotice(request, 'İşlem sunucuda devam ediyor. Lütfen tekrar göndermeyin.', true);
            } else {
                showNotice(request, 'İşlemin sonucu doğrulanamadı. Tekrar göndermeden önce listeyi kontrol edin.', true);
            }
        } catch {
            showNotice(request, 'Bağlantı kurulamadı. İşlem sonucu henüz doğrulanamadı.', true);
        }
    }

    function start(key: string): WriteRequest {
        const id = typeof crypto.randomUUID === 'function' ? crypto.randomUUID() :
            'xxxxxxxx-xxxx-4xxx-yxxx-xxxxxxxxxxxx'.replace(/[xy]/g, character => {
                const random = crypto.getRandomValues(new Uint8Array(1))[0] & 15;
                return (character === 'x' ? random : (random & 3) | 8).toString(16);
            });
        const request: WriteRequest = { id, key, timer: 0 };
        const active = document.activeElement;
        if (active instanceof HTMLButtonElement && !active.disabled) {
            request.button = active;
            active.disabled = true;
            active.setAttribute('aria-busy', 'true');
            if (active.textContent?.trim() && active.getBoundingClientRect().width >= 95) active.dataset.writePending = 'true';
        }
        inFlight.set(key, request);
        request.timer = window.setTimeout(() => {
            showNotice(request, 'Kaydediliyor… Lütfen işlemi tekrar göndermeyin.');
            request.timer = window.setTimeout(() => showNotice(request, 'İşlem beklenenden uzun sürüyor. Durumunu kontrol edebilirsiniz.', true), 14000);
        }, 1000);
        return request;
    }

    function finish(request: WriteRequest, failed: boolean): void {
        clearTimeout(request.timer);
        inFlight.delete(request.key);
        if (request.button) {
            request.button.disabled = false;
            request.button.removeAttribute('aria-busy');
            delete request.button.dataset.writePending;
        }
        if (failed) {
            uncertain.set(request.key, request.id);
            showNotice(request, 'Bağlantı kesildi. Kaydın sonucu kontrol ediliyor…', true);
            void checkStatus(request);
        } else {
            request.element?.remove();
        }
    }

    function blocked(key: string): boolean {
        const active = inFlight.get(key);
        if (active) {
            showNotice(active, 'Bu işlem zaten devam ediyor. Lütfen bekleyin.');
            return true;
        }
        const id = uncertain.get(key);
        if (!id) return false;
        const request: WriteRequest = { id, key, timer: 0 };
        showNotice(request, 'Önceki işlemin sonucu belirsiz. Tekrar göndermeden önce kaydı kontrol edin.', true);
        void checkStatus(request);
        return true;
    }

    window.fetch = async (input: RequestInfo | URL, init?: RequestInit): Promise<Response> => {
        const url = input instanceof Request ? input.url : String(input);
        const method = init?.method || (input instanceof Request ? input.method : 'GET');
        const key = requestKey(method, url);
        if (!key) return originalFetch(input, init);
        if (blocked(key)) throw new Error('Önceki işlemin sonucunu kontrol edin.');
        const request = start(key);
        const headers = new Headers(init?.headers ?? (input instanceof Request ? input.headers : undefined));
        headers.set('X-Write-Request-ID', request.id);
        try {
            const response = await originalFetch(input, { ...init, headers });
            finish(request, response.status === 408 || response.status >= 500);
            return response;
        } catch (error) {
            finish(request, true);
            throw error;
        }
    };

    // Inertia uses XMLHttpRequest for form submissions.
    const originalOpen = XMLHttpRequest.prototype.open;
    const originalSend = XMLHttpRequest.prototype.send;
    const xhrKeys = new WeakMap<XMLHttpRequest, string>();
    XMLHttpRequest.prototype.open = function (method: string, url: string | URL, ...args: any[]) {
        const key = requestKey(method, String(url));
        if (key) xhrKeys.set(this, key); else xhrKeys.delete(this);
        return (originalOpen as any).call(this, method, url, ...args);
    };
    XMLHttpRequest.prototype.send = function (body?: Document | XMLHttpRequestBodyInit | null) {
        const key = xhrKeys.get(this);
        if (!key) return originalSend.call(this, body);
        if (blocked(key)) throw new Error('Önceki işlemin sonucunu kontrol edin.');
        const request = start(key);
        this.setRequestHeader('X-Write-Request-ID', request.id);
        this.addEventListener('loadend', () => finish(request, this.status === 0 || this.status === 408 || this.status >= 500), { once: true });
        try { return originalSend.call(this, body); }
        catch (error) { finish(request, true); throw error; }
    };
}
