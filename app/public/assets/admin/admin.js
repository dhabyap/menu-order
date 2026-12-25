// --- Client-side error reporting (admin dashboard) ---
// Same mechanism as the customer catalog: uncaught errors and unhandled
// promise rejections are sent to /api/client-logs so operators can see what
// broke in the dashboard without asking the admin to check dev tools.
(function initAdminErrorReporting() {
  let lastRequestId = null;
  window.addEventListener("error", (event) => {
    reportAdminError(event.error?.message || String(event.error), {
      stack: event.error?.stack,
      line: event.lineno,
      col: event.colno,
    });
  });
  window.addEventListener("unhandledrejection", (event) => {
    const reason = event.reason && (event.reason.message || event.reason);
    reportAdminError(String(reason), { stack: event.reason?.stack });
  });
  window.fetch = (function (originalFetch) {
    return async function (...args) {
      const response = await originalFetch.apply(this, args);
      const header = response.headers.get("X-Request-Id");
      if (header) lastRequestId = header;
      return response;
    };
  })(window.fetch);

  function reportAdminError(message, details = {}) {
    if (lastRequestId) details.request_id = lastRequestId;
    details.url = location.href;
    fetch(`${document.body.dataset.storeBase || ""}/api/client-logs`, {
      method: "POST",
      headers: { "Content-Type": "application/json", Accept: "application/json" },
      body: JSON.stringify({
        message: String(message).slice(0, 1000),
        stack: details.stack ? String(details.stack).slice(0, 4000) : null,
        line: details.line,
        col: details.col,
        source: "admin",
        url: details.url,
        request_id: details.request_id,
      }),
    }).catch(() => {});
  }
})();

// Global toast notification. Bottom-anchored so it stays reachable on
// mobile; click a toast to dismiss it early.
function toast(message, type = 'info') {
    let container = document.getElementById('toast-container');
    if (!container) {
        container = document.createElement('div');
        container.id = 'toast-container';
        container.setAttribute('aria-live', 'polite');
    }
    // An open modal covers the rest of the page, so messages go inside it.
    const host = document.querySelector('dialog[open]') || document.body;
    if (container.parentElement !== host) host.append(container);

    const item = document.createElement('div');
    item.className = 'admin-toast admin-toast--' + type;
    item.setAttribute('role', type === 'error' ? 'alert' : 'status');
    item.textContent = message;

    const dismiss = () => {
        if (!item.isConnected) return;
        item.classList.add('admin-toast--out');
        setTimeout(() => item.remove(), 250);
    };
    item.addEventListener('click', dismiss);

    container.appendChild(item);
    setTimeout(dismiss, type === 'error' ? 6000 : 4000);
}
window.toast = toast;
document.addEventListener('close', (event) => {
    const container = event.target.querySelector?.('#toast-container');
    if (container) document.body.append(container);
}, true);

// Surface server-side flash messages as toasts on page load, and make
// sure a validation error banner is in view even after scroll restore.
const flashSuccess = document.getElementById('flash-success');
if (flashSuccess && flashSuccess.dataset.message) {
    toast(flashSuccess.dataset.message, 'success');
}
const flashErrors = document.getElementById('flash-errors');
if (flashErrors) {
    flashErrors.scrollIntoView({ block: 'center' });
}

document.querySelectorAll('.edit-trigger-button').forEach((button) => {
    button.addEventListener('click', () => {
        const row = button.closest('tr');
        const editRow = row.nextElementSibling;
        if (editRow && editRow.classList.contains('edit-row')) {
            const isHidden = editRow.hidden;
            editRow.hidden = !isHidden;
            button.setAttribute('aria-expanded', String(!isHidden));
            button.textContent = isHidden ? 'Tutup edit' : 'Edit';
            if (!isHidden) {
                editRow.scrollIntoView({ behavior: 'smooth', block: 'center' });
            }
        }
    });
});

document.querySelectorAll('[data-copy-example]').forEach((button) => {
    button.addEventListener('click', async () => {
        const code = button.closest('.option-example-body')?.querySelector('pre code')?.textContent || '';
        try {
            await navigator.clipboard.writeText(code);
            button.textContent = 'Tersalin';
        } catch {
            button.textContent = 'Gagal menyalin, salin manual';
        }
        setTimeout(() => { button.textContent = 'Salin contoh'; }, 2200);
    });
});

document.querySelectorAll('.edit-close, .edit-cancel').forEach((button) => {
    button.addEventListener('click', () => {
        const editRow = button.closest('.edit-row');
        if (editRow) {
            editRow.hidden = true;
            const productRow = editRow.previousElementSibling;
            const trigger = productRow?.querySelector('.edit-trigger-button');
            if (trigger) {
                trigger.setAttribute('aria-expanded', 'false');
                trigger.textContent = 'Edit';
            }
        }
    });
});

const addMenuDialog = document.getElementById('add-menu-dialog');
const addMenuForm = document.getElementById('add-product-form');
const optionGroups = document.getElementById('option-groups');
const optionsJson = document.getElementById('options-json');
const priceInput = document.getElementById('new-price');
const pricePreview = document.getElementById('price-preview');
const formatRupiah = (value) => `Rp${Number(value || 0).toLocaleString('id-ID')}`;
const escapeHtml = (str) => String(str ?? '').replace(/[&<>"']/g, (m) => ({'&':'&amp;','<':'&lt;','>':'&gt;','"':'&quot;',"'":'&#39;'}[m]));

document.getElementById('open-add-menu').addEventListener('click', () => {
    addMenuDialog.showModal();
    document.body.classList.add('dialog-open');
    window.setTimeout(() => document.getElementById('new-name').focus(), 0);
});

const closeAddMenu = () => {
    addMenuDialog.close();
    document.body.classList.remove('dialog-open');
};
document.getElementById('close-add-menu').addEventListener('click', closeAddMenu);
document.getElementById('cancel-add-menu').addEventListener('click', closeAddMenu);
addMenuDialog.addEventListener('close', () => document.body.classList.remove('dialog-open'));
addMenuDialog.addEventListener('click', (event) => {
    if (event.target === addMenuDialog) closeAddMenu();
});

priceInput.addEventListener('input', () => {
    pricePreview.textContent = formatRupiah(priceInput.value);
});

const bindImagePreview = (input, preview, alt = 'Pratinjau foto menu') => {
    input.addEventListener('change', () => {
        const file = input.files?.[0];
        if (!file) return;
        if (!['image/jpeg', 'image/png', 'image/webp'].includes(file.type)) {
            input.setCustomValidity('Pilih gambar JPEG, PNG, atau WebP.');
            input.reportValidity();
            input.value = '';
            return;
        }
        input.setCustomValidity('');
        const image = document.createElement('img');
        image.alt = alt;
        image.src = URL.createObjectURL(file);
        image.onload = () => URL.revokeObjectURL(image.src);
        preview.replaceChildren(image);
    });
};
bindImagePreview(document.getElementById('new-image'), document.getElementById('new-image-preview'));
const storeLogoInput = document.getElementById('store-logo');
if (storeLogoInput) bindImagePreview(storeLogoInput, document.getElementById('store-logo-preview'), 'Pratinjau logo toko');

document.querySelectorAll('.edit-form input[type="file"]').forEach((input) => {
    const preview = input.closest('.image-upload').querySelector('.edit-image-preview');
    bindImagePreview(input, preview);
});

const makeField = (labelText, input, className = 'field') => {
    const field = document.createElement('div');
    field.className = className;
    const label = document.createElement('label');
    label.textContent = labelText;
    field.append(label, input);
    return field;
};

const addOptionRow = (rows, initial = {}) => {
    const row = document.createElement('div');
    row.className = 'option-row';
    const labelInput = document.createElement('input');
    labelInput.type = 'text'; labelInput.required = true; labelInput.maxLength = 80;
    labelInput.placeholder = 'Contoh: Large'; labelInput.dataset.optionLabel = '';
    labelInput.setAttribute('aria-label', 'Nama pilihan'); labelInput.value = initial.label ?? '';
    const priceInput = document.createElement('input');
    priceInput.type = 'number'; priceInput.required = true; priceInput.min = '0';
    priceInput.max = '10000000'; priceInput.step = '1'; priceInput.inputMode = 'numeric';
    priceInput.placeholder = '0'; priceInput.dataset.optionPrice = '';
    priceInput.setAttribute('aria-label', 'Harga tambahan dalam rupiah'); priceInput.value = initial.price ?? 0;
    const remove = document.createElement('button');
    remove.type = 'button'; remove.className = 'remove-option'; remove.textContent = '×';
    remove.setAttribute('aria-label', 'Hapus pilihan');
    remove.addEventListener('click', () => {
        const group = rows.closest('.option-group');
        row.remove();
        if (!rows.querySelector('.option-row')) addOptionRow(rows);
        group.querySelector('[data-option-label]').focus();
    });
    row.append(makeField('Nama pilihan', labelInput), makeField('Tambah harga (Rp)', priceInput), remove);
    rows.append(row);
};

const addOptionGroup = (container, initial = {}, focus = true) => {
    container.querySelector('.option-empty')?.remove();
    const group = document.createElement('fieldset');
    group.className = 'option-group';
    const groupHead = document.createElement('div');
    groupHead.className = 'option-group-head';
    const groupName = document.createElement('input');
    groupName.type = 'text'; groupName.required = true; groupName.maxLength = 80;
    groupName.placeholder = 'Contoh: Ukuran'; groupName.dataset.groupName = '';
    groupName.setAttribute('aria-label', 'Nama grup pilihan'); groupName.value = initial.name ?? '';
    groupHead.append(makeField('Nama grup', groupName));
    const removeGroup = document.createElement('button');
    removeGroup.type = 'button'; removeGroup.className = 'button button-danger button-small';
    removeGroup.textContent = 'Hapus grup';
    removeGroup.addEventListener('click', () => {
        group.remove();
        if (!container.querySelector('.option-group')) {
            const empty = document.createElement('div');
            empty.className = 'option-empty';
            empty.textContent = 'Belum ada pilihan tambahan. Menu tetap bisa dipesan tanpa opsi.';
            container.append(empty);
        }
    });
    groupHead.append(removeGroup);
    const rows = document.createElement('div'); rows.className = 'option-rows';
    const actions = document.createElement('div'); actions.className = 'option-group-actions';
    const hint = document.createElement('span'); hint.className = 'field-hint';
    hint.textContent = 'Tambahkan pilihan dan harga tambahannya.';
    const addChoice = document.createElement('button');
    addChoice.type = 'button'; addChoice.className = 'button button-soft button-small';
    addChoice.textContent = '＋ Tambah Pilihan';
    addChoice.addEventListener('click', () => addOptionRow(rows));
    actions.append(hint, addChoice);
    group.append(groupHead, rows, actions);
    container.append(group);
    const choices = Array.isArray(initial.options) && initial.options.length ? initial.options : [{}];
    choices.forEach((option) => addOptionRow(rows, option));
    if (focus) groupName.focus();
};

const serializeBuilder = (container, hiddenInput) => {
    const groups = [...container.querySelectorAll('.option-group')].map((group) => ({
        name: group.querySelector('[data-group-name]').value.trim(),
        options: [...group.querySelectorAll('.option-row')].map((row) => ({
            label: row.querySelector('[data-option-label]').value.trim(),
            price: Number(row.querySelector('[data-option-price]').value),
        })),
    }));
    if (groups.some((group) => !group.name || group.options.some((option) => !option.label || !Number.isInteger(option.price) || option.price < 0))) return false;
    hiddenInput.value = JSON.stringify(groups);
    return true;
};

document.getElementById('add-option-group').addEventListener('click', () => addOptionGroup(optionGroups));
addMenuForm.addEventListener('submit', (event) => {
    if (!serializeBuilder(optionGroups, optionsJson)) event.preventDefault();
});

document.querySelectorAll('[data-edit-option-builder]').forEach((container) => {
    let initial;
    try { initial = JSON.parse(container.dataset.options || '[]'); } catch { initial = []; }
    if (Array.isArray(initial)) initial.forEach((group) => addOptionGroup(container, group, false));
    if (!container.querySelector('.option-group')) {
        const empty = document.createElement('div'); empty.className = 'option-empty';
        empty.textContent = 'Belum ada pilihan tambahan. Menu tetap bisa dipesan tanpa opsi.';
        container.append(empty);
    }
    container.closest('form').addEventListener('submit', (event) => {
        if (!serializeBuilder(container, container.closest('form').querySelector('[name="options_json"]'))) event.preventDefault();
    });
});

document.querySelectorAll('[data-add-option-group]').forEach((button) => {
    button.addEventListener('click', () => {
        const container = button.closest('.field').querySelector('[data-edit-option-builder]');
        if (container) addOptionGroup(container);
    });
});

// Remove legacy JSON example panel from edit forms; all options use visual fields now.

// Order processing: change status, live counter, and auto-refresh.
const csrfToken = document.querySelector('meta[name="csrf-token"]')?.content ?? '';
const ordersBody = document.getElementById('orders-body');
const overviewPanel = document.getElementById('overview');
const baseTitle = document.title;
let latestOrderId = null;
let lastOrdersState = '';
let ordersUrl = '/admin/orders/table';

const loadOrders = async (url = ordersUrl) => {
    ordersBody.classList.add('is-loading');
    try {
        const response = await fetch(url, { headers: { Accept: 'text/html' } });
        if (!response.ok) throw new Error('failed');
        ordersBody.innerHTML = await response.text();
        ordersUrl = url;
    } catch {
        toast('Gagal memuat pesanan. Coba lagi.', 'error');
    } finally {
        ordersBody.classList.remove('is-loading');
    }
};

const loadOverview = async () => {
    const response = await fetch('/admin/overview', { headers: { Accept: 'text/html' } });
    if (response.ok) overviewPanel.innerHTML = await response.text();
};

const showCounts = (counts) => {
    document.querySelectorAll('[data-count]').forEach((el) => { el.textContent = counts[el.dataset.count] ?? 0; });
    document.querySelectorAll('[data-pending-count]').forEach((el) => {
        el.textContent = counts.pending;
        el.hidden = !counts.pending;
    });
    document.title = counts.pending ? `(${counts.pending}) ${baseTitle}` : baseTitle;
};

let failedChecks = 0;
const showMonitorWarning = (message) => {
    const warning = document.getElementById('monitor-warning');
    if (!warning || warning.textContent === message) return;
    warning.textContent = message;
    warning.hidden = !message;
};

// Rings for a new order and repeats until someone touches the page, because
// one chime is easily missed in a kitchen.
const orderBell = (() => {
    const button = document.getElementById('sound-toggle');
    const label = document.getElementById('sound-label');
    let enabled = true;
    try { enabled = localStorage.getItem('order_sound') !== 'off'; } catch { /* storage blocked: stay on */ }
    let audio = null;
    let timer = null;

    // Browsers keep audio locked until the first tap on the page.
    const unlocked = () => audio?.state === 'running';
    const show = () => {
        const text = !enabled ? 'Bunyi mati' : unlocked() ? 'Bunyi nyala' : 'Nyalakan bunyi';
        label.textContent = text;
        button.setAttribute('aria-label', `${text}. Bunyi saat ada pesanan baru`);
        button.setAttribute('aria-pressed', String(enabled && unlocked()));
    };
    const unlock = async () => {
        const Context = window.AudioContext || window.webkitAudioContext;
        if (!Context) return;
        audio ??= new Context();
        if (audio.state !== 'running') await audio.resume().catch(() => {});
        show();
    };
    const chime = () => {
        if (!unlocked()) return;
        [[880, 0], [1174.7, .16], [1568, .32]].forEach(([frequency, delay]) => {
            const start = audio.currentTime + delay;
            const tone = audio.createOscillator();
            const volume = audio.createGain();
            tone.type = 'triangle';
            tone.frequency.value = frequency;
            volume.gain.setValueAtTime(.0001, start);
            volume.gain.exponentialRampToValueAtTime(.6, start + .02);
            volume.gain.exponentialRampToValueAtTime(.0001, start + .7);
            tone.connect(volume).connect(audio.destination);
            tone.start(start);
            tone.stop(start + .75);
        });
    };
    const stop = () => { clearInterval(timer); timer = null; };
    const ring = () => {
        if (!enabled) return;
        stop();
        let left = 11;
        chime();
        timer = setInterval(() => { chime(); if (--left <= 0) stop(); }, 5000);
    };

    button.addEventListener('click', async () => {
        const turnOn = !enabled || button.getAttribute('aria-pressed') === 'false';
        enabled = turnOn;
        try { localStorage.setItem('order_sound', enabled ? 'on' : 'off'); } catch { /* not remembered */ }
        if (enabled) { await unlock(); chime(); } else stop();
        show();
    });
    document.addEventListener('pointerdown', (event) => {
        stop();
        // The toggle unlocks by itself, so its label must not change first.
        if (enabled && !button.contains(event.target)) unlock();
    });
    document.addEventListener('keydown', (event) => {
        stop();
        if (enabled && !button.contains(event.target)) unlock();
    });
    show();

    return { ring, stop };
})();

// Reloads both order views only when something changed, so a page someone is
// reading does not move under them.
const refreshOrders = async (force = false) => {
    let data;
    try {
        const response = await fetch('/admin/orders', { headers: { Accept: 'application/json' } });
        if (response.status === 401) return showMonitorWarning('Kamu sudah keluar, jadi pesanan baru tidak terpantau. Muat ulang halaman untuk masuk lagi.');
        if (!response.ok) throw new Error('failed');
        data = await response.json();
        failedChecks = 0;
        showMonitorWarning('');
    } catch {
        // One missed round is normal on mobile data; two means nobody is watching.
        failedChecks += 1;
        if (failedChecks > 1) showMonitorWarning('Tidak tersambung ke server. Pesanan baru belum terpantau.');
        return;
    }

    const latest = data.latest_id ?? 0;
    const state = JSON.stringify([latest, data.counts]);
    const changed = lastOrdersState !== '' && state !== lastOrdersState;
    if (latestOrderId !== null && latest > latestOrderId) {
        toast('Ada pesanan baru.', 'success');
        orderBell.ring();
    }
    latestOrderId = latest;
    lastOrdersState = state;
    showCounts(data.counts);
    if (force || changed) await Promise.all([loadOrders(), loadOverview()]);
};

const setOrderStatus = async (id, status, reason = null) => {
    const response = await fetch(`/admin/orders/${id}/status`, {
        method: 'PATCH',
        headers: { 'Content-Type': 'application/json', Accept: 'application/json', 'X-CSRF-TOKEN': csrfToken },
        body: JSON.stringify(reason === null ? { status } : { status, cancel_reason: reason }),
    }).catch(() => null);
    const data = await response?.json().catch(() => null);
    if (!response?.ok) {
        toast(data?.message || 'Gagal mengubah status pesanan.', 'error');
        return false;
    }
    toast(`Status pesanan jadi ${data.label}.`, 'success');
    await refreshOrders(true);
    return true;
};

document.addEventListener('click', async (event) => {
    const status = event.target.closest('button[data-order-status]');
    if (status) {
        status.disabled = true;
        const done = await setOrderStatus(status.dataset.id, status.dataset.orderStatus);
        status.disabled = false;
        if (done && status.closest('dialog')) closeOrderDetail();
        return;
    }
    const detail = event.target.closest('[data-order-detail]');
    if (detail) return openOrderDetail(detail.dataset.id);

    const go = event.target.closest('[data-go-tab]');
    if (go) return switchTab(go.dataset.goTab);

    if (event.target.closest('[data-go-account]')) {
        document.getElementById('akun').scrollIntoView({ block: 'center' });
        document.getElementById('account-current').focus({ preventScroll: true });
        return;
    }

    const copy = event.target.closest('[data-copy]');
    if (copy) {
        try {
            await navigator.clipboard.writeText(copy.dataset.copy);
            toast(copy.dataset.copied || 'Tautan toko disalin.', 'success');
        } catch {
            toast(`Salin manual: ${copy.dataset.copy}`);
        }
    }
});

// QR poster: drawn in the browser so the store address never leaves it.
(() => {
    const dialog = document.getElementById('qr-dialog');
    const canvas = document.getElementById('qr-canvas');
    if (!dialog) return;
    let ready = false;

    const loadScript = () => window.qrcode ? Promise.resolve() : new Promise((resolve, reject) => {
        const script = document.createElement('script');
        script.src = dialog.dataset.script;
        script.onload = resolve;
        script.onerror = () => { script.remove(); reject(new Error('failed')); };
        document.head.append(script);
    });

    const fitText = (ctx, text, weight, size, width) => {
        do { ctx.font = `${weight} ${size}px "Plus Jakarta Sans", system-ui, sans-serif`; size -= 2; }
        while (ctx.measureText(text).width > width && size > 20);
    };

    const draw = async () => {
        await loadScript();
        await document.fonts?.load('800 100px "Plus Jakarta Sans"').catch(() => {});
        const { url, name } = dialog.dataset;
        const code = window.qrcode(0, 'M');
        code.addData(url);
        code.make();

        const ctx = canvas.getContext('2d');
        ctx.fillStyle = getComputedStyle(document.documentElement).getPropertyValue('--brand').trim();
        ctx.fillRect(0, 0, 1200, 1600);
        ctx.textAlign = 'center';
        ctx.fillStyle = '#fff';
        fitText(ctx, name, 800, 120, 1040);
        ctx.fillText(name, 600, 200);
        fitText(ctx, 'Pindai untuk lihat menu dan pesan', 600, 54, 1040);
        ctx.fillText('Pindai untuk lihat menu dan pesan', 600, 295);

        // White plate with the four-module quiet zone scanners need.
        const modules = code.getModuleCount();
        const cell = Math.floor(960 / (modules + 8));
        const plate = cell * (modules + 8);
        const left = (1200 - plate) / 2;
        const top = 380 + (960 - plate) / 2;
        ctx.fillRect(left, top, plate, plate);
        ctx.fillStyle = '#000';
        for (let row = 0; row < modules; row++) {
            for (let col = 0; col < modules; col++) {
                if (code.isDark(row, col)) ctx.fillRect(left + (col + 4) * cell, top + (row + 4) * cell, cell, cell);
            }
        }
        ctx.fillStyle = '#fff';
        const address = url.replace(/^https?:\/\//, '');
        fitText(ctx, address, 700, 50, 1040);
        ctx.fillText(address, 600, 1470);
        ready = true;
    };

    document.addEventListener('click', async (event) => {
        if (event.target.closest('[data-qr-open]')) {
            try {
                if (!ready) await draw();
                dialog.showModal();
                document.body.classList.add('dialog-open');
            } catch {
                toast('Gagal membuat kode QR. Coba lagi.', 'error');
            }
        }
        if (event.target.closest('[data-qr-close]') || event.target === dialog) dialog.close();
    });
    dialog.addEventListener('close', () => document.body.classList.remove('dialog-open'));

    document.getElementById('qr-download').addEventListener('click', () => {
        const link = document.createElement('a');
        link.href = canvas.toDataURL('image/png');
        link.download = `qr-${dialog.dataset.url.split('/').pop()}.png`;
        link.click();
    });
    document.getElementById('qr-print').addEventListener('click', () => {
        document.getElementById('qr-frame')?.remove();
        const frame = document.createElement('iframe');
        frame.id = 'qr-frame';
        frame.title = 'Cetak kode QR';
        document.body.append(frame);
        const page = frame.contentDocument;
        const style = page.createElement('style');
        style.textContent = '@page{margin:12mm}body{margin:0;text-align:center;print-color-adjust:exact;-webkit-print-color-adjust:exact}img{width:120mm}';
        const image = page.createElement('img');
        image.onload = () => { frame.contentWindow.focus(); frame.contentWindow.print(); };
        page.head.append(style);
        page.body.append(image);
        image.src = canvas.toDataURL('image/png');
    });
})();

// Chart readout for pointer, touch and keyboard.
const showChartTip = (event) => {
    const day = event.target.closest?.('.chart-day');
    const chart = day?.closest('[data-chart]');
    if (!chart) return;
    const tip = chart.querySelector('.chart-tip');
    tip.querySelector('strong').textContent = day.dataset.value;
    tip.querySelector('span').textContent = day.dataset.detail;
    tip.hidden = false;
    const box = chart.getBoundingClientRect();
    const bar = day.getBoundingClientRect();
    const left = bar.left - box.left + bar.width / 2 - tip.offsetWidth / 2;
    tip.style.left = `${Math.max(0, Math.min(left, box.width - tip.offsetWidth))}px`;
};
const hideChartTip = (event) => {
    if (event.target.closest?.('.chart-day')) event.target.closest('[data-chart]').querySelector('.chart-tip').hidden = true;
};
['pointerover', 'focusin'].forEach((type) => overviewPanel?.addEventListener(type, showChartTip));
['pointerout', 'focusout'].forEach((type) => overviewPanel?.addEventListener(type, hideChartTip));

if (ordersBody) {
    refreshOrders();
    window.setInterval(() => refreshOrders(), 20000);
}

// Order detail dialog.
const orderDetailDialog = document.getElementById('order-detail-dialog');
const orderDetailError = document.getElementById('order-detail-error');

const orderDetailField = (id) => document.getElementById(`order-detail-${id}`);

const cancelForm = document.getElementById('cancel-form');
const showCancelForm = (show) => {
    cancelForm.hidden = !show;
    document.getElementById('detail-actions').hidden = show;
    if (show) document.getElementById('cancel-reason').focus();
};
document.getElementById('cancel-back').addEventListener('click', () => showCancelForm(false));
cancelForm.addEventListener('submit', async (event) => {
    event.preventDefault();
    const submit = cancelForm.querySelector('[type="submit"]');
    submit.disabled = true;
    const done = await setOrderStatus(cancelForm.dataset.id, 'cancelled', document.getElementById('cancel-reason').value.trim());
    submit.disabled = false;
    if (done) closeOrderDetail();
});

const closeOrderDetail = () => {
    if (orderDetailDialog?.open) orderDetailDialog.close();
};

const resetOrderDetail = () => {
    orderDetailError.hidden = true;
    orderDetailField('customer').textContent = 'Memuat pesanan';
    orderDetailField('meta').textContent = '';
    orderDetailField('body').hidden = true;
    orderDetailField('foot').hidden = true;
    document.getElementById('detail-actions').replaceChildren();
    cancelForm.reset();
    showCancelForm(false);
};

const element = (tag, className, text = '') => {
    const el = document.createElement(tag);
    el.className = className;
    el.textContent = text;
    return el;
};

const orderItemRow = (item) => {
    const row = document.createElement('li');
    const name = element('span', 'sheet-item-name', item.name || 'Menu');
    const options = Object.entries(item.options || {}).map(([key, value]) => `${key}: ${value}`).join(' · ');
    if (options) name.append(element('small', '', options));
    if (item.note) name.append(element('small', 'sheet-item-note', `Catatan: ${item.note}`));

    const quantity = Number(item.quantity ?? 1);
    const price = element('span', 'sheet-item-price', formatRupiah(item.subtotal ?? (item.unit_price || 0) * quantity));
    if (quantity > 1) price.append(element('small', '', `@ ${formatRupiah(item.unit_price)}`));

    row.append(element('span', 'sheet-item-qty', `${quantity}×`), name, price);
    return row;
};

const renderOrderDetail = (data) => {
    orderDetailField('customer').textContent = data.customer_name || 'Tanpa nama';
    orderDetailField('meta').textContent = `#${data.code} · ${data.created_label}`;
    orderDetailField('status').textContent = data.status_label || data.status;
    orderDetailField('status').className = `order-status status-${data.status}`;
    orderDetailField('updated').textContent = data.status_changed_label ? `sejak ${data.status_changed_label.replace(/^(Hari|Kemarin)/, (day) => day.toLowerCase())}` : '';

    [['reason', data.status_reason], ['note', data.note], ['address', data.address]].forEach(([id, value]) => {
        orderDetailField(id).textContent = value || '';
        orderDetailField(`${id}-row`).hidden = !value;
    });

    orderDetailField('items-body').replaceChildren(...(Array.isArray(data.items) ? data.items : []).map(orderItemRow));
    orderDetailField('subtotal').textContent = formatRupiah(data.subtotal);
    orderDetailField('fee').textContent = formatRupiah(data.service_fee);
    orderDetailField('total').textContent = formatRupiah(data.total);
    orderDetailDialog.querySelectorAll('[data-fee-row]').forEach((el) => { el.hidden = !(Number(data.service_fee) > 0); });

    orderDetailField('service').textContent = data.service || 'Layanan';
    orderDetailField('phone').textContent = data.phone || 'Nomor tidak diisi';
    orderDetailField('copy-phone').hidden = !data.phone;
    orderDetailField('copy-phone').dataset.copy = data.phone || '';
    orderDetailField('copy-address').dataset.copy = data.address || '';
    orderDetailField('map').href = data.map_url || '#';

    const actions = document.getElementById('detail-actions');
    const button = (tag, className, text, attributes) => {
        const el = element(tag, `button ${className}`, text);
        Object.entries(attributes).forEach(([key, value]) => el.setAttribute(key, value));
        actions.append(el);
        return el;
    };
    if (data.next) button('button', 'button-primary', `${data.next.action} pesanan`, { type: 'button', 'data-order-status': data.next.status, 'data-id': data.id });
    if (data.chat_url) button('a', 'button-soft', 'Chat WhatsApp', { href: data.chat_url, target: '_blank', rel: 'noopener' });
    if (data.can_cancel) {
        cancelForm.dataset.id = data.id;
        button('button', 'button-danger', 'Batalkan', { type: 'button' }).addEventListener('click', () => showCancelForm(true));
    }

    orderDetailField('body').hidden = false;
    orderDetailField('body').scrollTop = 0;
    orderDetailField('foot').hidden = !actions.childElementCount;
};

let openOrderId = null;
const openOrderDetail = async (id) => {
    if (!id || !orderDetailDialog) return;

    openOrderId = id;
    resetOrderDetail();
    orderDetailDialog.showModal();
    document.body.classList.add('dialog-open');

    try {
        const response = await fetch(`/admin/orders/${id}`, { headers: { Accept: 'application/json' } });
        if (!response.ok) throw new Error('not found');
        const data = await response.json();
        // A slow answer must not replace the order opened after it.
        if (openOrderId === id) renderOrderDetail(data);
    } catch (error) {
        if (openOrderId !== id) return;
        orderDetailField('customer').textContent = 'Pesanan tidak terbuka';
        orderDetailError.hidden = false;
        orderDetailError.textContent = 'Gagal memuat detail pesanan. Periksa koneksi, lalu coba lagi.';
    }
};

if (orderDetailDialog) {
    document.getElementById('close-order-detail').addEventListener('click', closeOrderDetail);
    orderDetailDialog.addEventListener('keydown', (event) => {
        if (event.key === 'Escape') {
            event.preventDefault();
            closeOrderDetail();
        }
    });
    orderDetailDialog.addEventListener('close', () => document.body.classList.remove('dialog-open'));
    orderDetailDialog.addEventListener('click', (event) => {
        if (event.target === orderDetailDialog) closeOrderDetail();
    });
}

// Tab switching and quick-action filters
function switchTab(name) {
    document.querySelectorAll('.tab-link').forEach(btn => btn.classList.toggle('active', btn.dataset.tab === name));
    document.querySelectorAll('.tab-panel').forEach(panel => panel.classList.toggle('active', panel.dataset.tab === name));
    window.history.replaceState(null, '', `?tab=${encodeURIComponent(name)}`);
    window.scrollTo(0, 0);
}
document.querySelectorAll('.tab-link').forEach(btn => btn.addEventListener('click', () => switchTab(btn.dataset.tab)));
const urlTab = new URLSearchParams(window.location.search).get('tab');
if (urlTab) switchTab(urlTab);

const productsSearch = document.getElementById('products-search');
const menuFilterButtons = [...document.querySelectorAll('[data-menu-filter]')];
let activeMenuFilter = 'all';
function filterMenuRows() {
    const q = (productsSearch?.value || '').trim().toLocaleLowerCase('id-ID');
    let visibleCount = 0;
    document.querySelectorAll('#products-table-body .product-row').forEach(row => {
        const matchesQuery = !q || `${row.dataset.name || ''} ${row.dataset.category || ''}`.toLocaleLowerCase('id-ID').includes(q);
        const matchesFilter = activeMenuFilter === 'all'
            || (activeMenuFilter === 'available' && row.dataset.available === '1')
            || (activeMenuFilter === 'recommended' && row.dataset.recommended === '1');
        const visible = matchesQuery && matchesFilter;
        row.hidden = !visible;
        const editRow = row.nextElementSibling?.classList.contains('edit-row') ? row.nextElementSibling : null;
        if (editRow) editRow.hidden = !visible;
        if (visible) visibleCount++;
    });
    const count = document.getElementById('menu-result-count');
    if (count) count.textContent = `${visibleCount} menu${visibleCount === 1 ? '' : ''}`;
}
productsSearch?.addEventListener('input', filterMenuRows);
menuFilterButtons.forEach(button => button.addEventListener('click', () => {
    activeMenuFilter = button.dataset.menuFilter;
    menuFilterButtons.forEach(item => {
        const active = item === button;
        item.classList.toggle('active', active);
        item.setAttribute('aria-pressed', String(active));
    });
    filterMenuRows();
}));
document.addEventListener('keydown', event => {
    if ((event.ctrlKey || event.metaKey) && event.key.toLowerCase() === 'k' && productsSearch) {
        event.preventDefault();
        productsSearch.focus();
    }
});

// Order filters, search and paging
const ordersFilter = { status: '', search: '', from: '', to: '' };
let ordersDebounce = null;
const applyOrderFilter = (changes, delay = 0) => {
    Object.assign(ordersFilter, changes);
    clearTimeout(ordersDebounce);
    ordersDebounce = setTimeout(() => {
        const query = new URLSearchParams(Object.entries(ordersFilter).filter(([, value]) => value));
        loadOrders(`/admin/orders/table?${query}`);
    }, delay);
};
document.querySelectorAll('[data-orders-status]').forEach((button) => button.addEventListener('click', () => {
    document.querySelectorAll('[data-orders-status]').forEach((item) => {
        item.classList.toggle('active', item === button);
        item.setAttribute('aria-pressed', String(item === button));
    });
    applyOrderFilter({ status: button.dataset.ordersStatus });
}));
document.getElementById('orders-search')?.addEventListener('input', (event) => applyOrderFilter({ search: event.target.value.trim() }, 300));
['from', 'to'].forEach((key) => document.getElementById(`orders-${key}`)?.addEventListener('change', (event) => applyOrderFilter({ [key]: event.target.value })));
ordersBody?.addEventListener('click', (event) => {
    const link = event.target.closest('.pagination a[href]');
    if (!link) return;
    event.preventDefault();
    const url = new URL(link.href, window.location.origin);
    loadOrders(url.pathname + url.search);
});

// =============================================================================
// CATEGORIES TAB FUNCTIONALITY
// =============================================================================

(function initCategoriesTab() {
    const categoriesBody = document.getElementById('categories-body');
    const categoriesSearch = document.getElementById('categories-search');
    const addCategoryBtn = document.getElementById('open-add-category');
    const addCategoryDialog = document.getElementById('add-category-dialog');
    const addCategoryForm = document.getElementById('add-category-form');
    const editCategoryDialog = document.getElementById('edit-category-dialog');
    const editCategoryForm = document.getElementById('edit-category-form');
    const mergeSourceSelect = document.getElementById('merge-source');
    const mergeTargetSelect = document.getElementById('merge-target');
    const mergeBtn = document.getElementById('btn-merge-categories');
    const mergeResult = document.getElementById('merge-result');

    if (!categoriesBody) return;

    // CSRF token helper
    function getCsrfToken() {
        return document.querySelector('meta[name="csrf-token"]').content;
    }

    // Load categories table via AJAX
    async function loadCategoriesTable() {
        try {
            const search = categoriesSearch?.value || '';
            const params = new URLSearchParams();
            if (search) params.set('search', search);

            const response = await fetch(`/admin/categories?${params.toString()}`, {
                headers: { Accept: 'text/html' }
            });
            if (!response.ok) throw new Error('Failed to load categories');

            const html = await response.text();
            categoriesBody.innerHTML = html;

            // Re-initialize SortableJS after content is loaded
            initSortable();
        } catch (error) {
            categoriesBody.innerHTML = '<tr><td colspan="6" style="text-align:center; color: var(--muted);">Gagal memuat kategori.</td></tr>';
            console.error('Load categories error:', error);
        }
    }

    // Initialize SortableJS for drag-drop sorting
    function initSortable() {
        if (typeof Sortable === 'undefined') {
            // Load SortableJS if not already loaded - use local file first
            const script = document.createElement('script');
            script.src = '/assets/admin/vendor/sortable.min.js';
            script.onload = initSortable;
            script.onerror = function() {
                // Fallback to CDN if local file fails
                script.src = 'https://cdn.jsdelivr.net/npm/sortablejs@1.15.0/Sortable.min.js';
            };
            document.head.appendChild(script);
            return;
        }

        const tbody = categoriesBody;
        if (tbody._sortable) {
            tbody._sortable.destroy();
        }

        tbody._sortable = new Sortable(tbody, {
            handle: '.sort-handle',
            draggable: '.category-row',
            animation: 140,
            onEnd: function (evt) {
                const rows = Array.from(tbody.querySelectorAll('.category-row'));
                const ids = rows.map(row => row.dataset.id);

                // Update sort_order via AJAX
                const form = document.createElement('form');
                form.method = 'POST';
                form.action = '/admin/categories/reorder';
                ids.forEach((id, index) => {
                    const input = document.createElement('input');
                    input.type = 'hidden';
                    input.name = 'order[]';
                    input.value = id;
                    form.appendChild(input);
                });
                const method = document.createElement('input');
                method.type = 'hidden'; method.name = '_method'; method.value = 'PATCH'; form.appendChild(method);
                const token = document.createElement('input');
                token.type = 'hidden'; token.name = '_token'; token.value = getCsrfToken(); form.appendChild(token);
                document.body.appendChild(form);
                form.submit();
            }
        });
    }

    // Dialog helpers
    function openDialog(dialog) {
        if (!dialog) return;
        dialog.showModal();
        const focusTarget = dialog.querySelector('[autofocus]') || dialog.querySelector('input, select, textarea, button');
        focusTarget?.focus();
    }

    function closeDialog(dialog) {
        if (!dialog) return;
        dialog.close();
        const form = dialog.querySelector('form');
        if (form) form.reset();
    }

    // Add category dialog
    if (addCategoryBtn && addCategoryDialog && addCategoryForm) {
        addCategoryBtn.addEventListener('click', () => openDialog(addCategoryDialog));

        addCategoryDialog.addEventListener('click', (e) => {
            if (e.target === addCategoryDialog || e.target.classList.contains('dialog-close') || e.target.classList.contains('dialog-cancel')) {
                closeDialog(addCategoryDialog);
            }
        });

        addCategoryForm.addEventListener('submit', async (e) => {
            e.preventDefault();
            const formData = new FormData(addCategoryForm);
            const data = Object.fromEntries(formData);

            try {
                const response = await fetch('/admin/categories', {
                    method: 'POST',
                    headers: {
                        'Content-Type': 'application/json',
                        'Accept': 'application/json',
                        'X-CSRF-TOKEN': getCsrfToken(),
                    },
                    body: JSON.stringify(data),
                });

                if (!response.ok) {
                    const error = await response.json();
                    throw new Error(error.message || 'Gagal menambah kategori');
                }

                toast('Kategori berhasil ditambahkan', 'success');
                closeDialog(addCategoryDialog);
                loadCategoriesTable();
            } catch (error) {
                toast(error.message || 'Gagal menambah kategori', 'error');
            }
        });
    }

    // Edit category dialog
    let editingCategoryId = null;

    if (categoriesBody && editCategoryDialog && editCategoryForm) {
        // Delegate click on edit buttons
        categoriesBody.addEventListener('click', (e) => {
            const btn = e.target.closest('.edit-category');
            if (!btn) return;

            editingCategoryId = btn.dataset.id;
            document.getElementById('edit-cat-id').value = btn.dataset.id;
            document.getElementById('edit-cat-name').value = btn.dataset.name;
            document.getElementById('edit-cat-sort').value = btn.dataset.sort || 0;
            document.getElementById('edit-cat-active').checked = btn.dataset.active === '1';

            openDialog(editCategoryDialog);
        });

        editCategoryDialog.addEventListener('click', (e) => {
            if (e.target === editCategoryDialog || e.target.classList.contains('dialog-close') || e.target.classList.contains('dialog-cancel')) {
                closeDialog(editCategoryDialog);
                editingCategoryId = null;
            }
        });

        editCategoryForm.addEventListener('submit', async (e) => {
            e.preventDefault();
            if (!editingCategoryId) return;

            const formData = new FormData(editCategoryForm);
            const data = Object.fromEntries(formData);
            // Convert active checkbox to boolean
            data.active = data.active === '1';

            try {
                const response = await fetch(`/admin/categories/${editingCategoryId}`, {
                    method: 'PUT',
                    headers: {
                        'Content-Type': 'application/json',
                        'Accept': 'application/json',
                        'X-CSRF-TOKEN': getCsrfToken(),
                    },
                    body: JSON.stringify(data),
                });

                if (!response.ok) {
                    const error = await response.json();
                    throw new Error(error.message || 'Gagal mengupdate kategori');
                }

                toast('Kategori berhasil diupdate', 'success');
                closeDialog(editCategoryDialog);
                editingCategoryId = null;
                loadCategoriesTable();
            } catch (error) {
                toast(error.message || 'Gagal mengupdate kategori', 'error');
            }
        });
    }

    // Delete category
    if (categoriesBody) {
        categoriesBody.addEventListener('click', async (e) => {
            const btn = e.target.closest('.delete-category');
            if (!btn) return;

            const name = btn.dataset.name;
            if (!confirm(`Hapus kategori "${name}"? Tindakan ini tidak bisa dibatalkan.`)) return;

            try {
                const response = await fetch(`/admin/categories/${btn.dataset.id}`, {
                    method: 'DELETE',
                    headers: {
                        'Accept': 'application/json',
                        'X-CSRF-TOKEN': getCsrfToken(),
                    },
                });

                if (!response.ok) {
                    const error = await response.json();
                    throw new Error(error.message || 'Gagal menghapus kategori');
                }

                toast('Kategori dihapus', 'success');
                loadCategoriesTable();
            } catch (error) {
                toast(error.message || 'Gagal menghapus kategori', 'error');
            }
        });
    }

    // Merge categories
    if (mergeBtn && mergeSourceSelect && mergeTargetSelect && mergeResult) {
        mergeBtn.addEventListener('click', async () => {
            const sourceIds = Array.from(mergeSourceSelect.selectedOptions).map(o => o.value);
            const targetId = mergeTargetSelect.value;

            if (sourceIds.length < 2) {
                mergeResult.textContent = 'Pilih minimal 2 kategori sumber.';
                mergeResult.style.color = 'var(--danger)';
                return;
            }
            if (!targetId) {
                mergeResult.textContent = 'Pilih kategori target.';
                mergeResult.style.color = 'var(--danger)';
                return;
            }
            if (sourceIds.includes(targetId)) {
                mergeResult.textContent = 'Kategori target tidak boleh dipilih sebagai sumber.';
                mergeResult.style.color = 'var(--danger)';
                return;
            }

            mergeBtn.disabled = true;
            mergeResult.textContent = 'Menggabungkan...';
            mergeResult.style.color = 'var(--muted)';

            try {
                const response = await fetch('/admin/categories/merge', {
                    method: 'POST',
                    headers: {
                        'Content-Type': 'application/json',
                        'Accept': 'application/json',
                        'X-CSRF-TOKEN': getCsrfToken(),
                    },
                    body: JSON.stringify({ ids: sourceIds, target_id: targetId }),
                });

                if (!response.ok) {
                    const error = await response.json();
                    throw new Error(error.message || 'Gagal menggabungkan kategori');
                }

                toast('Kategori berhasil digabung', 'success');
                mergeResult.textContent = 'Berhasil!';
                mergeResult.style.color = 'var(--success)';
                loadCategoriesTable();
            } catch (error) {
                toast(error.message || 'Gagal menggabungkan kategori', 'error');
                mergeResult.textContent = 'Gagal: ' + error.message;
                mergeResult.style.color = 'var(--danger)';
            } finally {
                mergeBtn.disabled = false;
            }
        });
    }

    // Search filter
    if (categoriesSearch) {
        let searchDebounce = null;
        categoriesSearch.addEventListener('input', () => {
            clearTimeout(searchDebounce);
            searchDebounce = setTimeout(loadCategoriesTable, 300);
        });
    }

    // Initial load
    initSortable();
})();
