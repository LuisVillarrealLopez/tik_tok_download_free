/**
 * downloader.js
 * Lógica del formulario de búsqueda, preview, descarga y modal de progreso.
 *
 * Las rutas de Laravel se leen desde data-* attributes del elemento #downloader-root
 * que Blade inyecta en el HTML, evitando tener lógica PHP dentro del JS.
 */

// ── Inicialización ─────────────────────────────────────────────────────────────
const root = document.getElementById('downloader-root');

// Este módulo solo corre en la página del descargador.
// Si el elemento raíz no existe (p.ej. en welcome), salimos sin error.
if (root) {
    initDownloader(root);
}

function initDownloader(root) {

const fetchRoute    = root.dataset.fetchRoute;
const streamRoute   = root.dataset.streamRoute;
const downloadRoute = root.dataset.downloadRoute;
const csrfToken     = document.querySelector('meta[name="csrf-token"]').content;

// ── Referencias al DOM ────────────────────────────────────────────────────────
const form             = document.getElementById('search-form');
const urlInput         = document.getElementById('url-input');
const inputWrapper     = document.getElementById('input-wrapper');
const urlHint          = document.getElementById('url-hint');
const btnSearch        = document.getElementById('btn-search');
const searchLabel      = document.getElementById('search-label');
const btnPaste         = document.getElementById('btn-paste');
const tiktokChip       = document.getElementById('tiktok-chip');
const chipUsername     = document.getElementById('chip-username');
const inputIconValid   = document.getElementById('input-icon-valid');
const inputIconInvalid = document.getElementById('input-icon-invalid');

const searchingState   = document.getElementById('searching-state');
const searchingMsg     = document.getElementById('searching-msg');

const errorBox         = document.getElementById('error-box');
const errorText        = document.getElementById('error-text');

const preview          = document.getElementById('preview');
const previewBg        = document.getElementById('preview-bg');
const previewVideo     = document.getElementById('preview-video');
const previewAvatar    = document.getElementById('preview-avatar');
const previewAvatarFb  = document.getElementById('preview-avatar-fallback');
const previewAuthor    = document.getElementById('preview-author');
const previewDuration  = document.getElementById('preview-duration');
const previewTitle     = document.getElementById('preview-title');

const btnDownloadSd    = document.getElementById('btn-download-sd');
const btnDownloadHd    = document.getElementById('btn-download-hd');
const btnCancel        = document.getElementById('btn-cancel');

const modal            = document.getElementById('progress-modal');
const modalIconLoad    = document.getElementById('modal-icon-loading');
const modalIconDone    = document.getElementById('modal-icon-done');
const progressBar      = document.getElementById('progress-bar');
const progressPercent  = document.getElementById('progress-percent');
const progressSize     = document.getElementById('progress-size');
const progressTitle    = document.getElementById('progress-title');
const progressClose    = document.getElementById('progress-close');
const progressCancel   = document.getElementById('progress-cancel');

const toast            = document.getElementById('toast');

// ── Estado ────────────────────────────────────────────────────────────────────
let currentVideo           = null;
let currentAbortController = null;

// ── Helpers ───────────────────────────────────────────────────────────────────
function formatDuration(s) {
    if (s == null) return '';
    return `${Math.floor(s / 60)}:${String(s % 60).padStart(2, '0')} min`;
}

function formatBytes(b) {
    if (!b) return '';
    return `${(b / 1024 / 1024).toFixed(1)} MB`;
}

function sanitizeName(n) {
    return (n || 'tiktok').replace(/[^\w\- ]+/g, '').trim() || 'tiktok';
}

function isTikTokUrl(val) {
    try {
        const h = new URL(val).hostname;
        return h === 'tiktok.com'   || h.endsWith('.tiktok.com')
            || h === 'vm.tiktok.com'                               // links cortos
            || h === 'douyin.com'   || h.endsWith('.douyin.com');
    } catch {
        return false;
    }
}

function extractUsername(val) {
    const m = val.match(/tiktok\.com\/@([\w.]+)/);
    return m ? '@' + m[1] : 'TikTok';
}

// ── Helpers de ícono de validación ───────────────────────────────────────────
function showInputIcon(state) {
    // state: 'valid' | 'invalid' | 'none'
    inputIconValid.classList.toggle('opacity-100', state === 'valid');
    inputIconValid.classList.toggle('opacity-0',   state !== 'valid');
    inputIconInvalid.classList.toggle('opacity-100', state === 'invalid');
    inputIconInvalid.classList.toggle('opacity-0',   state !== 'invalid');
}

// ── Validación visual en tiempo real ─────────────────────────────────────────
urlInput.addEventListener('input', () => {
    const val = urlInput.value.trim();

    if (!val) {
        inputWrapper.classList.remove('border-red-600/60', 'border-emerald-600/60');
        inputWrapper.classList.add('border-neutral-800');
        urlHint.classList.add('hidden');
        tiktokChip.classList.add('hidden');
        tiktokChip.classList.remove('flex');
        showInputIcon('none');
        return;
    }

    if (isTikTokUrl(val)) {
        inputWrapper.classList.remove('border-neutral-800', 'border-red-600/60');
        inputWrapper.classList.add('border-emerald-600/60');
        urlHint.classList.add('hidden');
        chipUsername.textContent = extractUsername(val);
        tiktokChip.classList.remove('hidden');
        tiktokChip.classList.add('flex');
        showInputIcon('valid');
    } else {
        tiktokChip.classList.add('hidden');
        tiktokChip.classList.remove('flex');
        try {
            new URL(val);
            inputWrapper.classList.remove('border-neutral-800', 'border-emerald-600/60');
            inputWrapper.classList.add('border-red-600/60');
            urlHint.textContent  = 'El enlace no parece ser de TikTok';
            urlHint.className    = 'mt-2 pl-5 text-xs text-red-500/70';
            urlHint.classList.remove('hidden');
            showInputIcon('invalid');
        } catch {
            inputWrapper.classList.remove('border-emerald-600/60', 'border-red-600/60');
            inputWrapper.classList.add('border-neutral-800');
            urlHint.classList.add('hidden');
            showInputIcon('none');
        }
    }
});

// ── Pegar del portapapeles ────────────────────────────────────────────────────
btnPaste.addEventListener('click', async () => {
    if (!navigator.clipboard?.readText) {
        urlHint.textContent = 'Tu navegador no permite leer el portapapeles. Pega el enlace manualmente (Ctrl+V).';
        urlHint.className   = 'mt-2 pl-5 text-xs text-neutral-500';
        urlHint.classList.remove('hidden');
        urlInput.focus();
        return;
    }
    try {
        const text = await navigator.clipboard.readText();
        if (text) {
            urlInput.value = text.trim();
            urlInput.dispatchEvent(new Event('input'));
            urlInput.focus();
        }
    } catch {
        urlHint.textContent = 'No se pudo acceder al portapapeles. Pega el enlace manualmente (Ctrl+V).';
        urlHint.className   = 'mt-2 pl-5 text-xs text-neutral-500';
        urlHint.classList.remove('hidden');
        urlInput.focus();
    }
});

// ── Error ─────────────────────────────────────────────────────────────────────
function showError(msg) {
    errorText.textContent = msg;
    errorBox.classList.remove('hidden');
    errorBox.classList.add('flex');
}

function hideError() {
    errorBox.classList.add('hidden');
    errorBox.classList.remove('flex');
}

// ── Estado de búsqueda ────────────────────────────────────────────────────────
const searchMsgs = [
    'Analizando el enlace...',
    'Contactando el servidor...',
    'Obteniendo datos del video...',
    'Casi listo...',
];
let msgTimer = null;

function startSearchingState() {
    btnSearch.disabled     = true;
    searchLabel.textContent = 'Buscando';
    form.style.display     = 'none';
    searchingState.style.display = 'flex';
    requestAnimationFrame(() => {
        searchingState.classList.remove('opacity-0');
        searchingState.classList.add('opacity-100');
    });
    let i = 0;
    searchingMsg.textContent = searchMsgs[0];
    msgTimer = setInterval(() => {
        searchingMsg.textContent = searchMsgs[++i % searchMsgs.length];
    }, 4000);
}

function stopSearchingState() {
    btnSearch.disabled      = false;
    searchLabel.textContent = 'Buscar';
    if (msgTimer) { clearInterval(msgTimer); msgTimer = null; }
    searchingState.classList.remove('opacity-100');
    searchingState.classList.add('opacity-0');
    setTimeout(() => { searchingState.style.display = 'none'; }, 200);
}

// ── Preview ───────────────────────────────────────────────────────────────────
function showPreview(data) {
    currentVideo = data;

    previewVideo.src    = `${streamRoute}?file=${encodeURIComponent(data.video_url)}`;
    previewVideo.poster = data.thumbnail || '';

    // Avatar con fallback de iniciales si el CDN bloquea hotlinking.
    previewAvatar.style.display = '';
    previewAvatarFb.style.display = 'none';
    if (data.author_avatar) {
        previewAvatar.src = data.author_avatar;
    } else {
        previewAvatar.style.display = 'none';
        previewAvatarFb.style.display = 'flex';
    }
    previewAvatarFb.textContent = (data.author || '?').trim().charAt(0).toUpperCase();

    previewAuthor.textContent   = data.author   || 'Desconocido';
    previewDuration.textContent = formatDuration(data.duration);
    previewTitle.textContent    = data.title    || '';

    if (data.thumbnail) {
        previewBg.style.backgroundImage = `url('${data.thumbnail}')`;
    }

    btnDownloadHd.classList.toggle('hidden', !data.video_url_hd);

    preview.style.display = 'block';
    requestAnimationFrame(() => {
        preview.classList.remove('opacity-0', 'translate-y-2');
        preview.classList.add('opacity-100', 'translate-y-0');
    });
    hideError();
}

function resetToSearch() {
    preview.classList.remove('opacity-100', 'translate-y-0');
    preview.classList.add('opacity-0', 'translate-y-2');
    setTimeout(() => { preview.style.display = 'none'; }, 300);

    previewVideo.pause();
    previewVideo.removeAttribute('src');
    previewVideo.load();
    previewBg.style.backgroundImage = 'none';
    previewAvatar.src              = '';
    previewAvatar.style.display    = '';
    previewAvatarFb.style.display  = 'none';
    currentVideo = null;

    inputWrapper.classList.remove('border-emerald-600/60', 'border-red-600/60');
    inputWrapper.classList.add('border-neutral-800');
    urlHint.classList.add('hidden');
    tiktokChip.classList.add('hidden');
    tiktokChip.classList.remove('flex');
    showInputIcon('none');

    form.style.display = '';
    urlInput.value     = '';
    urlInput.focus();
}

// ── Formulario ────────────────────────────────────────────────────────────────
form.addEventListener('submit', async (e) => {
    e.preventDefault();
    hideError();
    startSearchingState();

    try {
        const res = await fetch(fetchRoute, {
            method: 'POST',
            headers: {
                'Content-Type': 'application/json',
                'Accept':       'application/json',
                'X-CSRF-TOKEN': csrfToken,
            },
            body: JSON.stringify({ url: urlInput.value.trim() }),
        });
        const payload = await res.json();
        if (!res.ok) {
            form.style.display = '';
            showError(
                payload.message
                || (payload.errors && Object.values(payload.errors)[0][0])
                || 'No se pudo procesar el enlace.'
            );
            return;
        }
        showPreview(payload.data);
    } catch {
        form.style.display = '';
        showError('Ocurrió un error de conexión. Intenta de nuevo.');
    } finally {
        stopSearchingState();
    }
});

btnCancel.addEventListener('click', resetToSearch);

// ── Descarga ──────────────────────────────────────────────────────────────────
async function startDownload(videoUrl, isHd = false) {
    if (!currentVideo) return;

    const name   = sanitizeName(currentVideo.author);
    const suffix = isHd ? '-hd' : '';
    const params = new URLSearchParams({ file: videoUrl, name: name + suffix, type: 'video' });

    if (currentAbortController) currentAbortController.abort();
    currentAbortController = new AbortController();
    const signal = currentAbortController.signal;

    openModal();

    try {
        const res = await fetch(`${downloadRoute}?${params}`, { signal });
        if (!res.ok) throw new Error('http_error');

        const total  = Number(res.headers.get('Content-Length')) || 0;
        const reader = res.body.getReader();
        const chunks = [];
        let received = 0;

        progressBar.classList.add('progress-shimmer');
        progressBar.classList.remove('transition-[width]');

        while (true) {
            const { done, value } = await reader.read();
            if (done) break;
            chunks.push(value);
            received += value.length;
            if (total) {
                setProgress(Math.round((received / total) * 100), received, total);
            } else {
                setProgressIndeterminate(received);
            }
        }

        const blob = new Blob(chunks, { type: 'video/mp4' });
        const url  = URL.createObjectURL(blob);
        const a    = document.createElement('a');
        a.href     = url;
        a.download = `${name}${suffix}.mp4`;
        document.body.appendChild(a);
        a.click();
        a.remove();
        URL.revokeObjectURL(url);

        currentAbortController = null;
        finishModal();
    } catch (err) {
        if (err.name === 'AbortError') return;
        progressTitle.textContent = 'Error en la descarga';
        modalIconLoad.classList.add('hidden');
        progressClose.classList.remove('hidden');
        progressBar.classList.remove('progress-shimmer');
        progressBar.classList.add('transition-[width]');
    }
}

btnDownloadSd.addEventListener('click', () => {
    if (currentVideo) startDownload(currentVideo.video_url, false);
});
btnDownloadHd.addEventListener('click', () => {
    if (currentVideo?.video_url_hd) startDownload(currentVideo.video_url_hd, true);
});

// ── Modal de progreso ─────────────────────────────────────────────────────────
function openModal() {
    setProgress(0, 0, 0);
    progressTitle.textContent = 'Descargando video';
    progressClose.classList.add('hidden');
    progressCancel.classList.remove('hidden');
    modalIconLoad.classList.remove('hidden');
    modalIconDone.classList.add('hidden');
    progressBar.classList.remove('progress-shimmer', 'bg-emerald-500');
    progressBar.classList.add('bg-red-600', 'transition-[width]');
    modal.classList.remove('hidden');
    modal.classList.add('flex');
}

function setProgress(pct, received, total) {
    progressBar.style.width         = `${pct}%`;
    progressPercent.textContent     = `${pct}%`;
    progressSize.textContent        = total
        ? `${formatBytes(received)} / ${formatBytes(total)}`
        : '';
}

function setProgressIndeterminate(received) {
    progressBar.style.width     = '100%';
    progressPercent.textContent = 'Descargando';
    progressSize.textContent    = formatBytes(received);
}

function finishModal() {
    progressBar.classList.remove('progress-shimmer', 'bg-red-600');
    progressBar.classList.add('bg-emerald-500', 'transition-[width]');
    progressBar.style.width         = '100%';
    progressPercent.textContent     = '100%';
    progressTitle.textContent       = 'Descarga completada';
    modalIconLoad.classList.add('hidden');
    modalIconDone.classList.remove('hidden');
    progressCancel.classList.add('hidden');
    progressClose.classList.remove('hidden');

    setTimeout(() => {
        modal.classList.add('hidden');
        modal.classList.remove('flex');
        showToast();
    }, 1200);
}

progressClose.addEventListener('click', () => {
    modal.classList.add('hidden');
    modal.classList.remove('flex');
});

progressCancel.addEventListener('click', () => {
    if (currentAbortController) {
        currentAbortController.abort();
        currentAbortController = null;
    }
    modal.classList.add('hidden');
    modal.classList.remove('flex');
});

// ── Toast ─────────────────────────────────────────────────────────────────────
let toastTimer = null;

function showToast() {
    if (toastTimer) clearTimeout(toastTimer);
    toast.classList.remove('opacity-0', 'translate-y-4');
    toast.classList.add('opacity-100', 'translate-y-0');
    toastTimer = setTimeout(() => {
        toast.classList.remove('opacity-100', 'translate-y-0');
        toast.classList.add('opacity-0', 'translate-y-4');
    }, 3000);
}

} // fin initDownloader
