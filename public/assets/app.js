const state = {
  childName: "",
  childLocked: false,
  photos: [],
  selections: new Map(),
  open: true,
  event: null,
  role: "",
  canReturnGlobalAdmin: false,
  dialogIndex: -1,
  dialogLoadToken: 0,
  saveStatusTimer: null,
};

const SAVE_RETRY_DELAYS_MS = [180, 420];
const AUTO_SUBMIT_BLUR_DELAY_MS = 3000;
const AUTOSAVE_DEFAULT_TEXT = "Modifica le copie: l'ordine si salva da solo, senza pulsante Salva.";

const fullImagePreloadState = new Map();
const fullImagePreloadPromises = new Map();
const quantityAutoBlurTimers = new WeakMap();

const COOKIE_PIN = "foto_pin";

function setCookie(name, value, days = 30) {
  const maxAge = Math.max(1, Math.floor(days * 24 * 60 * 60));
  document.cookie = `${encodeURIComponent(name)}=${encodeURIComponent(value)}; Max-Age=${maxAge}; Path=/; SameSite=Lax`;
}

function getCookie(name) {
  const encodedName = `${encodeURIComponent(name)}=`;
  const parts = document.cookie ? document.cookie.split(";") : [];
  for (const part of parts) {
    const cookie = part.trim();
    if (cookie.startsWith(encodedName)) {
      return decodeURIComponent(cookie.slice(encodedName.length));
    }
  }
  return "";
}

function deleteCookie(name) {
  document.cookie = `${encodeURIComponent(name)}=; Max-Age=0; Path=/; SameSite=Lax`;
}

function clearFamilyCookies() {
  deleteCookie(COOKIE_PIN);
  if (state.event) {
    deleteCookie(childCookieName(state.event.key));
  }
}

function childCookieName(eventKey) {
  return `foto_child_${eventKey || 'legacy'}`;
}

function setAppState(event, role, options = {}) {
  state.event = event || null;
  state.role = role || "";
  state.open = !!event?.open;
  state.canReturnGlobalAdmin = !!options.canReturnGlobalAdmin;
}

function showLoggedOutState() {
  document.getElementById("family-login").classList.remove("hidden");
  document.getElementById("session-bar").classList.add("hidden");
  document.getElementById("family-app").classList.add("hidden");
  document.getElementById("admin-section").classList.add("hidden");
  document.getElementById("global-admin-section").classList.add("hidden");
  document.getElementById("return-global-admin-btn").classList.add("hidden");
}

function showLoggedInState() {
  document.getElementById("family-login").classList.add("hidden");
  document.getElementById("session-bar").classList.remove("hidden");
  document.getElementById("family-app").classList.toggle("hidden", state.role === "global_admin");
  document.getElementById("admin-section").classList.toggle("hidden", state.role !== "admin");
  document.getElementById("global-admin-section").classList.toggle("hidden", state.role !== "global_admin");
  document.getElementById("return-global-admin-btn").classList.toggle("hidden", !(state.role === "admin" && state.canReturnGlobalAdmin));
}

function updateSessionBar() {
  const title = document.getElementById("event-title");
  const meta = document.getElementById("session-meta");
  if (state.role === "global_admin") {
    title.textContent = "Admin Generale";
    meta.textContent = "Accesso admin globale";
    return;
  }

  if (!state.event) {
    title.textContent = "Evento";
    meta.textContent = "";
    return;
  }

  title.textContent = state.event.title || state.event.key || "Evento";
  meta.textContent = state.role === "admin"
    ? (state.canReturnGlobalAdmin ? "Accesso admin - aperto da admin globale" : "Accesso admin")
    : "Accesso famiglia";
}

async function api(path, options = {}) {
  const res = await fetch(path, {
    headers: { "Content-Type": "application/json" },
    credentials: "same-origin",
    ...options,
  });

  if ((res.headers.get("content-type") || "").includes("application/json")) {
    const json = await res.json();
    if (!res.ok || !json.success) {
      const error = new Error(json.error || "Errore richiesta");
      error.code = json.code || "";
      error.status = res.status;
      throw error;
    }
    return json.data;
  }

  if (!res.ok) {
    const error = new Error("Errore richiesta");
    error.status = res.status;
    throw error;
  }

  return null;
}

function waitMs(ms) {
  return new Promise((resolve) => {
    window.setTimeout(resolve, Math.max(0, Number(ms) || 0));
  });
}

function isTransientSaveError(error) {
  const status = Number(error?.status || 0);
  const code = String(error?.code || "");

  if (code === "DB_UNAVAILABLE") {
    return true;
  }

  return status >= 500;
}

function msg(el, text, ok = false) {
  el.textContent = text;
  el.classList.toggle("ok", ok);
}

function escapeHtml(value) {
  return String(value ?? "")
    .replace(/&/g, "&amp;")
    .replace(/</g, "&lt;")
    .replace(/>/g, "&gt;")
    .replace(/"/g, "&quot;")
    .replace(/'/g, "&#039;");
}

function getActiveSaveStatusElements() {
  const pageStatus = document.getElementById("save-status");
  const dialogStatus = document.getElementById("image-dialog-save-status");
  const dialog = document.getElementById("image-dialog");

  if (dialog?.open && dialogStatus) {
    return {
      active: [dialogStatus],
      inactive: pageStatus ? [pageStatus] : [],
    };
  }

  return {
    active: pageStatus ? [pageStatus] : [],
    inactive: dialogStatus ? [dialogStatus] : [],
  };
}

function setSaveStatus(text, type = "error", autoClearMs = 0) {
  const { active, inactive } = getActiveSaveStatusElements();
  if (!active.length && !inactive.length) {
    return;
  }

  if (state.saveStatusTimer) {
    window.clearTimeout(state.saveStatusTimer);
    state.saveStatusTimer = null;
  }

  if (!text) {
    [...active, ...inactive].forEach((el) => {
      el.textContent = "";
      el.classList.add("hidden");
      el.classList.remove("ok", "warn");
    });
    return;
  }

  inactive.forEach((el) => {
    el.textContent = "";
    el.classList.add("hidden");
    el.classList.remove("ok", "warn");
  });

  active.forEach((el) => {
    el.textContent = text;
    el.classList.remove("hidden");
    el.classList.toggle("ok", type === "ok");
    el.classList.toggle("warn", type === "warn");
  });

  if (autoClearMs > 0) {
    state.saveStatusTimer = window.setTimeout(() => {
      setSaveStatus("");
    }, autoClearMs);
  }
}

function setAutosaveStatus(text = AUTOSAVE_DEFAULT_TEXT, type = "idle") {
  const panel = document.getElementById("autosave-panel");
  const textEl = document.getElementById("autosave-panel-text");
  if (!panel || !textEl) {
    return;
  }

  const validTypes = ["idle", "saving", "saved", "warn", "error"];
  const normalizedType = validTypes.includes(type) ? type : "idle";
  textEl.textContent = text;
  panel.classList.remove("is-idle", "is-saving", "is-saved", "is-warn", "is-error");
  panel.classList.add(`is-${normalizedType}`);
}

function formatSavedClock(date = new Date()) {
  return new Intl.DateTimeFormat("it-IT", {
    hour: "2-digit",
    minute: "2-digit",
    second: "2-digit",
  }).format(date);
}

function markAutosaveSaved() {
  setAutosaveStatus(`Salvato alle ${formatSavedClock()}. Il riepilogo in fondo \u00e8 aggiornato.`, "saved");
}

function setAutosaveHintForCurrentState() {
  if (!state.childName) {
    setAutosaveStatus("Scegli un nominativo: poi ogni modifica alle copie verr\u00e0 salvata automaticamente.", "idle");
    return;
  }

  if (!state.open) {
    setAutosaveStatus("Ordini chiusi: il riepilogo mostra le copie gi\u00e0 salvate.", "warn");
    return;
  }

  setAutosaveStatus("Ogni modifica alle copie viene salvata automaticamente. Il riepilogo mostra solo dati gi\u00e0 salvati.", "idle");
}

function getSelectedChild() {
  const select = document.getElementById("child-select");
  return select.value || "";
}

function clampQuantity(value) {
  return Math.max(0, Math.min(99, Number(value || 0)));
}

function clearQuantityAutoBlur(inputEl) {
  const timer = quantityAutoBlurTimers.get(inputEl);
  if (timer) {
    window.clearTimeout(timer);
    quantityAutoBlurTimers.delete(inputEl);
  }
}

function scheduleQuantityAutoBlur(inputEl) {
  if (!inputEl || inputEl.disabled) {
    return;
  }

  clearQuantityAutoBlur(inputEl);
  const timer = window.setTimeout(() => {
    quantityAutoBlurTimers.delete(inputEl);
    if (document.activeElement === inputEl && !inputEl.disabled) {
      inputEl.blur();
    }
  }, AUTO_SUBMIT_BLUR_DELAY_MS);
  quantityAutoBlurTimers.set(inputEl, timer);
}

function formatDeadlineLabel(deadline) {
  const value = String(deadline || '').trim();
  if (!value) {
    return '';
  }

  const isoLike = value.includes('T') ? value : value.replace(' ', 'T');
  const parsedDate = new Date(isoLike);
  const date = Number.isNaN(parsedDate.getTime()) ? null : parsedDate;

  if (!date) {
    return value;
  }

  const formattedDate = new Intl.DateTimeFormat('it-IT', {
    weekday: 'long',
    day: 'numeric',
    month: 'long',
  }).format(date);
  const formattedTime = new Intl.DateTimeFormat('it-IT', {
    hour: '2-digit',
    minute: '2-digit',
  }).format(date);

  return `${formattedDate} alle ${formattedTime}`;
}

function updateChildLockUI() {
  const select = document.getElementById("child-select");
  const lockMsg = document.getElementById("child-lock-msg");

  if (state.childLocked && state.childName) {
    select.disabled = true;
    lockMsg.innerHTML = ` Stai ordinando le stampe per <strong class="lock-child-name">${state.childName}</strong> - <span class="lock-msg-sub">Per cambiare nominativo fai logout</span> -`;
    return;
  }

  select.disabled = false;
  lockMsg.innerHTML = "";
}

function validateChildSelection(showError = true) {
  const childMsg = document.getElementById("child-msg");
  if (!state.childName) {
    if (showError) {
      msg(childMsg, "Seleziona un nominativo per continuare.");
    }
    return false;
  }

  msg(childMsg, "", true);
  return true;
}

async function loadConfig() {
  const data = await api("api/config");
  setAppState(data.event || null, data.role || data.event?.role || "", {
    canReturnGlobalAdmin: data.can_return_global_admin,
  });
  updateSessionBar();
  showLoggedInState();

  if (state.role === "global_admin") {
    return;
  }

  const orderState = document.getElementById("order-state");
  if (state.open) {
    msg(orderState, data.event.deadline ? `Ordini aperti fino a ${formatDeadlineLabel(data.event.deadline)}` : "Ordini aperti", true);
  } else {
    msg(orderState, "Ordini chiusi");
  }
  setAutosaveHintForCurrentState();
}

async function loadChildren() {
  const data = await api("api/children");
  const select = document.getElementById("child-select");
  select.innerHTML = "";

  const placeholder = document.createElement("option");
  placeholder.value = "";
  placeholder.textContent = "(SELEZIONA NOMINATIVO)";
  select.appendChild(placeholder);

  const savedChild = getCookie(childCookieName(state.event?.key));

  data.children.forEach((name) => {
    const opt = document.createElement("option");
    opt.value = name;
    opt.textContent = name;
    select.appendChild(opt);
  });

  if (savedChild && data.children.includes(savedChild)) {
    select.value = savedChild;
  } else {
    select.value = "";
  }

  state.childName = select.value || "";
  state.childLocked = !!state.childName;
  updateChildLockUI();
  setAutosaveHintForCurrentState();
}

async function loadPhotos() {
  const data = await api("api/photos");
  state.photos = data.photos;
}

async function loadSelections() {
  if (!state.childName) return;
  const data = await api(`api/selections?child_name=${encodeURIComponent(state.childName)}`);
  state.selections = new Map();
  data.selections.forEach((row) => {
    state.selections.set(row.photo_filename, Number(row.quantity));
  });
}

async function saveQuantity(photoFilename, quantity) {
  let lastError = null;
  for (let attempt = 0; attempt <= SAVE_RETRY_DELAYS_MS.length; attempt += 1) {
    try {
      await api("api/selections", {
        method: "POST",
        body: JSON.stringify({
          child_name: state.childName,
          photo_filename: photoFilename,
          quantity,
        }),
      });
      return;
    } catch (error) {
      lastError = error;
      if (attempt >= SAVE_RETRY_DELAYS_MS.length || !isTransientSaveError(error)) {
        throw error;
      }

      setSaveStatus("Database occupato, riprovo automaticamente...", "warn");
      await waitMs(SAVE_RETRY_DELAYS_MS[attempt]);
    }
  }

  throw lastError;
}

function cardKey(photoFilename) {
  return encodeURIComponent(String(photoFilename || ""));
}

function syncGalleryCard(photoFilename, quantity) {
  const key = cardKey(photoFilename);
  const card = document.querySelector(`.photo-card[data-photo-key="${key}"]`);
  if (!card) {
    return;
  }

  const qty = Number(quantity || 0);
  const input = card.querySelector("input[type=number]");
  if (input) {
    input.value = String(qty);
    input.disabled = !state.open;
  }

  card.classList.toggle("selected", qty > 0);
}

function updateSummaryTitle() {
  const titleEl = document.getElementById("summary-title");
  if (!titleEl) {
    return;
  }

  titleEl.textContent = state.childName
    ? `Riepilogo ordine per ${state.childName}`
    : "Riepilogo ordine";
}

async function updateQuantity(photoFilename, quantity, refreshGallery = false) {
  const clamped = clampQuantity(quantity);
  await saveQuantity(photoFilename, clamped);
  state.selections.set(photoFilename, clamped);
  if (refreshGallery) {
    renderGallery();
  } else {
    syncGalleryCard(photoFilename, clamped);
  }
  renderSummary();
  refreshDialogControls();
}

function renderGallery() {
  const gallery = document.getElementById("gallery");
  gallery.innerHTML = "";

  if (!state.childName) {
    gallery.innerHTML = "<p class=\"msg\">Seleziona un nominativo per visualizzare e modificare le il numero di copie da stampare.</p>";
    return;
  }

  state.photos.forEach((photo, index) => {
    const card = document.createElement("article");
    card.className = "photo-card";
    card.dataset.photoKey = cardKey(photo.filename);
    const selectedQty = Number(state.selections.get(photo.filename) || 0);
    if (selectedQty > 0) {
      card.classList.add("selected");
    }

    const imageButton = document.createElement("button");
    imageButton.type = "button";
    imageButton.className = "photo-image-button";
    imageButton.addEventListener("click", () => openImageAt(index));

    const img = document.createElement("img");
    img.src = photo.thumbnail_url || photo.url;
    img.alt = photo.filename;
    img.loading = "lazy";
    imageButton.appendChild(img);

    const name = document.createElement("div");
    name.className = "photo-name";
    name.textContent = photo.filename;

    const input = document.createElement("input");
    input.type = "number";
    input.min = "0";
    input.max = "99";
    input.value = selectedQty;
    input.disabled = !state.open;

    input.addEventListener("change", async () => {
      const previousValue = Number(state.selections.get(photo.filename) || 0);
      const val = clampQuantity(input.value);
      clearQuantityAutoBlur(input);
      input.value = val;
      input.disabled = true;
      setSaveStatus("Salvataggio in corso...", "warn");
      setAutosaveStatus("Salvataggio in corso: il riepilogo si aggiorna subito dopo.", "saving");
      try {
        await updateQuantity(photo.filename, val);
        setSaveStatus("Salvataggio completato.", "ok", 1800);
        markAutosaveSaved();
      } catch (err) {
        input.value = previousValue;
        setSaveStatus((err && err.message) ? `${err.message} Modifica non salvata.` : "Errore salvataggio. Modifica non salvata.", "error");
        setAutosaveStatus("Modifica non salvata. Il riepilogo resta fermo all'ultimo salvataggio riuscito.", "error");
        renderGallery();
        renderSummary();
      } finally {
        input.disabled = !state.open;
      }
    });

    input.addEventListener("input", () => {
      setAutosaveStatus("Modifica rilevata: salvo automaticamente quando esci dal campo o tra pochi secondi.", "saving");
      scheduleQuantityAutoBlur(input);
    });

    input.addEventListener("blur", () => {
      clearQuantityAutoBlur(input);
    });

    const row = document.createElement("div");
    row.className = "qty-row";
    const label = document.createElement("label");
    label.textContent = "Copie da stampare";
    row.appendChild(label);
    row.appendChild(input);

    card.appendChild(imageButton);
    card.appendChild(name);
    card.appendChild(row);
    gallery.appendChild(card);
  });
}

function renderSummary() {
  const summaryEl = document.getElementById("summary");
  updateSummaryTitle();
  if (!state.childName) {
    summaryEl.innerHTML = "<p class=\"msg\">Seleziona prima un nominativo.</p>";
    validateChildSelection(true);
    return;
  }

  const items = state.photos
    .map((photo) => ({ photo, quantity: Number(state.selections.get(photo.filename) || 0) }))
    .filter((item) => item.quantity > 0);

  if (!items.length) {
    summaryEl.innerHTML = "<p class=\"msg\">Nessuna selezione salvata.</p>";
    return;
  }

  const total = items.reduce((sum, item) => sum + item.quantity, 0);
  const cards = items
    .map((item) => `
      <article class="summary-card">
        <div class="summary-image">
          <img src="${item.photo.thumbnail_url || item.photo.url}" alt="${item.photo.filename}" loading="lazy">
        </div>
        <div class="summary-card-body">
          <div class="photo-name">${item.photo.filename}</div>
          <div class="summary-qty">Da stampare: <strong>${item.quantity}</strong></div>
        </div>
      </article>
    `)
    .join("");

  summaryEl.innerHTML = `<div class="summary-grid">${cards}</div><p class="summary-total">Totale copie da stampare: <strong>${total}</strong></p>`;
}

function setDialogLoading(isLoading, text = "Caricamento immagine HD...") {
  const loadingEl = document.getElementById("image-dialog-loading");
  const mediaEl = document.getElementById("image-dialog-media");

  if (isLoading) {
    if (loadingEl) {
      loadingEl.textContent = text;
      loadingEl.classList.remove("hidden");
    }
    if (mediaEl) {
      mediaEl.classList.add("is-loading");
    }
    return;
  }

  if (loadingEl) {
    loadingEl.classList.add("hidden");
  }
  if (mediaEl) {
    mediaEl.classList.remove("is-loading");
  }
}

function clearDialogImage() {
  const dialogImg = document.getElementById("image-dialog-img");
  if (!dialogImg) {
    return;
  }

  dialogImg.removeAttribute("src");
  dialogImg.alt = "";
}

function cancelDialogImageLoading() {
  state.dialogLoadToken += 1;
  state.dialogIndex = -1;
  clearDialogImage();
  setDialogLoading(true);
}

function preloadFullImage(url) {
  if (!url) {
    return Promise.resolve();
  }

  const status = fullImagePreloadState.get(url);
  if (status === "loaded") {
    return Promise.resolve();
  }

  const runningPromise = fullImagePreloadPromises.get(url);
  if (status === "loading" && runningPromise) {
    return runningPromise;
  }

  const promise = new Promise((resolve, reject) => {
    const img = new Image();
    img.decoding = "async";
    img.onload = () => {
      fullImagePreloadState.set(url, "loaded");
      resolve();
    };
    img.onerror = () => {
      fullImagePreloadState.set(url, "error");
      reject(new Error("Immagine non disponibile"));
    };
    img.src = url;
  }).finally(() => {
    fullImagePreloadPromises.delete(url);
  });

  fullImagePreloadState.set(url, "loading");
  fullImagePreloadPromises.set(url, promise);
  return promise;
}

function preloadAdjacentDialogImages(index) {
  if (!Array.isArray(state.photos) || state.photos.length < 2) {
    return;
  }

  const len = state.photos.length;
  const prevIndex = (index - 1 + len) % len;
  const nextIndex = (index + 1) % len;

  const prevUrl = state.photos[prevIndex]?.display_url || state.photos[prevIndex]?.url || "";
  const nextUrl = state.photos[nextIndex]?.display_url || state.photos[nextIndex]?.url || "";

  preloadFullImage(prevUrl).catch(() => undefined);
  preloadFullImage(nextUrl).catch(() => undefined);
}

function isImageImmediatelyAvailable(url) {
  if (!url) {
    return false;
  }

  if (fullImagePreloadState.get(url) === "loaded") {
    return true;
  }

  const probe = new Image();
  probe.src = url;
  return probe.complete && probe.naturalWidth > 0;
}

function loadDialogImage(photo) {
  const dialogImg = document.getElementById("image-dialog-img");
  const token = ++state.dialogLoadToken;
  const imageUrl = photo.display_url || photo.url;
  clearDialogImage();

  if (isImageImmediatelyAvailable(imageUrl)) {
    dialogImg.src = imageUrl;
    dialogImg.alt = photo.filename;
    setDialogLoading(false);
    preloadAdjacentDialogImages(state.dialogIndex);
    return;
  }

  setDialogLoading(true);

  preloadFullImage(imageUrl)
    .then(() => {
      if (token !== state.dialogLoadToken) {
        return;
      }

      dialogImg.src = imageUrl;
      dialogImg.alt = photo.filename;
      setDialogLoading(false);
    })
    .catch(() => {
      if (token !== state.dialogLoadToken) {
        return;
      }

      setDialogLoading(true, "Errore caricamento immagine");
    });

  preloadAdjacentDialogImages(state.dialogIndex);
}

function refreshDialogControls(options = {}) {
  const { reloadImage = false } = options;
  const controls = document.getElementById("image-dialog-controls");
  const prevBtn = document.getElementById("image-prev-btn");
  const nextBtn = document.getElementById("image-next-btn");
  const qtyInput = document.getElementById("image-qty-input");
  const downloadLink = document.getElementById("image-download-link");
  const caption = document.getElementById("image-dialog-caption");
  const dialogImg = document.getElementById("image-dialog-img");

  if (state.dialogIndex < 0 || state.dialogIndex >= state.photos.length) {
    controls.classList.add("hidden");
    return;
  }

  controls.classList.remove("hidden");
  const photo = state.photos[state.dialogIndex];
  const qty = Number(state.selections.get(photo.filename) || 0);

  if (reloadImage) {
    loadDialogImage(photo);
  }
  downloadLink.href = photo.url;
  downloadLink.setAttribute("download", photo.filename);
  caption.textContent = `${photo.filename}${qty > 0 ? ` - ${qty} stampe` : ""}`;
  qtyInput.value = qty;
  qtyInput.classList.toggle("qty-positive", qty > 0);
  qtyInput.disabled = !state.open;
  prevBtn.disabled = state.photos.length <= 1;
  nextBtn.disabled = state.photos.length <= 1;
}

function openImageAt(index) {
  state.dialogIndex = index;
  const dialog = document.getElementById("image-dialog");
  if (typeof dialog.showModal === "function") {
    dialog.showModal();
  } else {
    dialog.setAttribute("open", "open");
  }
  refreshDialogControls({ reloadImage: true });
}

const imageDialog = document.getElementById("image-dialog");

imageDialog.addEventListener("click", (event) => {
  const dialog = event.currentTarget;
  if (event.target === dialog && typeof dialog.close === "function") {
    dialog.close();
  }
});

imageDialog.addEventListener("close", () => {
  cancelDialogImageLoading();
});

imageDialog.addEventListener("cancel", () => {
  cancelDialogImageLoading();
});

document.getElementById("image-prev-btn").addEventListener("click", () => {
  if (!state.photos.length) {
    return;
  }

  state.dialogIndex = (state.dialogIndex - 1 + state.photos.length) % state.photos.length;
  refreshDialogControls({ reloadImage: true });
});

document.getElementById("image-next-btn").addEventListener("click", () => {
  if (!state.photos.length) {
    return;
  }

  state.dialogIndex = (state.dialogIndex + 1) % state.photos.length;
  refreshDialogControls({ reloadImage: true });
});

document.getElementById("image-qty-input").addEventListener("change", async (event) => {
  if (state.dialogIndex < 0 || state.dialogIndex >= state.photos.length) {
    return;
  }

  const input = event.currentTarget;
  clearQuantityAutoBlur(input);
  const previousValue = Number(state.selections.get(state.photos[state.dialogIndex].filename) || 0);
  const value = clampQuantity(input.value);
  input.value = value;
  input.classList.toggle("qty-positive", value > 0);
  input.disabled = true;
  setSaveStatus("Salvataggio in corso...", "warn");
  setAutosaveStatus("Salvataggio in corso: il riepilogo si aggiorna subito dopo.", "saving");

  const photo = state.photos[state.dialogIndex];
  try {
    await updateQuantity(photo.filename, value);
    setSaveStatus("Salvataggio completato.", "ok", 1800);
    markAutosaveSaved();
  } catch (err) {
    input.value = previousValue;
    input.classList.toggle("qty-positive", previousValue > 0);
    setSaveStatus((err && err.message) ? `${err.message} Modifica non salvata.` : "Errore salvataggio. Modifica non salvata.", "error");
    setAutosaveStatus("Modifica non salvata. Il riepilogo resta fermo all'ultimo salvataggio riuscito.", "error");
    renderGallery();
    renderSummary();
  } finally {
    input.disabled = !state.open;
  }
});

document.getElementById("image-qty-input").addEventListener("input", (event) => {
  setAutosaveStatus("Modifica rilevata: salvo automaticamente quando esci dal campo o tra pochi secondi.", "saving");
  scheduleQuantityAutoBlur(event.currentTarget);
});

document.getElementById("image-qty-input").addEventListener("blur", (event) => {
  clearQuantityAutoBlur(event.currentTarget);
});

document.addEventListener("keydown", (event) => {
  const dialog = document.getElementById("image-dialog");
  if (!dialog.open) {
    return;
  }

  const activeElement = document.activeElement;
  const isEditingField = activeElement
    && (activeElement.matches("input, textarea, select") || activeElement.isContentEditable);
  if (isEditingField) {
    return;
  }

  if (event.key === "ArrowLeft") {
    document.getElementById("image-prev-btn").click();
  } else if (event.key === "ArrowRight") {
    document.getElementById("image-next-btn").click();
  }
});

async function bootstrapFamilyApp() {
  await loadConfig();

  document.getElementById("logout-btn").onclick = async () => {
    try {
      await api("api/logout", { method: "POST" });
    } catch (err) {
      console.error(err);
    } finally {
      clearFamilyCookies();
      window.location.reload();
    }
  };

  if (state.role === "global_admin") {
    await loadGlobalAdminSummary();
    return;
  }

  await loadChildren();
  await loadPhotos();

  let selectionsLoadOk = true;
  if (state.childName) {
    try {
      await loadSelections();
    } catch (err) {
      msg(document.getElementById("child-msg"), err.message || "Errore caricamento selezioni.");
      state.selections = new Map();
      selectionsLoadOk = false;
      setAutosaveStatus("Non riesco a leggere le copie salvate. Riprova con Ricarica.", "error");
    }
  }

  renderGallery();
  renderSummary();
  validateChildSelection(false);
  updateChildLockUI();
  if (selectionsLoadOk) {
    setAutosaveHintForCurrentState();
  }

  if (state.role === "admin") {
    document.getElementById("admin-panel").classList.remove("hidden");
    await adminLoadChildren();
    await adminLoadSettings();
    await adminCheckPhotos();
  }

  document.getElementById("child-select").addEventListener("change", async () => {
    if (state.childLocked) {
      updateChildLockUI();
      return;
    }

    state.childName = getSelectedChild();

    if (!validateChildSelection(true)) {
      state.selections = new Map();
      deleteCookie(childCookieName(state.event?.key));
      state.childLocked = false;
      updateChildLockUI();
      setAutosaveHintForCurrentState();
      renderGallery();
      renderSummary();
      return;
    }

    setCookie(childCookieName(state.event.key), state.childName);
    state.childLocked = true;
    updateChildLockUI();
    try {
      await loadSelections();
      msg(document.getElementById("child-msg"), "", true);
      setAutosaveHintForCurrentState();
      renderGallery();
      renderSummary();
    } catch (err) {
      state.selections = new Map();
      msg(document.getElementById("child-msg"), err.message || "Errore caricamento selezioni.");
      setAutosaveStatus("Non riesco a leggere le copie salvate. Riprova con Ricarica.", "error");
      renderGallery();
      renderSummary();
    }
  });

  document.getElementById("reload-btn").addEventListener("click", async () => {
    try {
      await loadConfig();
      await loadPhotos();
      await loadSelections();
      msg(document.getElementById("child-msg"), "", true);
      setSaveStatus("Dati aggiornati.", "ok", 1500);
      setAutosaveStatus("Dati ricaricati dal database. Il riepilogo mostra le copie salvate.", "saved");
    } catch (err) {
      msg(document.getElementById("child-msg"), err.message || "Errore aggiornamento dati.");
      setSaveStatus((err && err.message) ? err.message : "Errore aggiornamento dati.", "error");
      setAutosaveStatus("Aggiornamento non riuscito. Il riepilogo resta fermo all'ultimo dato caricato.", "error");
    }
    renderGallery();
    renderSummary();
  });

}

function renderGlobalAdminSummary(events) {
  const container = document.getElementById("global-admin-summary");
  if (!Array.isArray(events) || !events.length) {
    container.innerHTML = '<p class="msg">Nessun evento configurato.</p>';
    return;
  }

  container.innerHTML = events.map((entry) => {
    const event = entry.event || {};
    const children = Array.isArray(entry.children) ? entry.children : [];
    const eventKey = String(event.key || "");
    const eventTitle = event.title || event.key || "Evento";
    const encodedEventKey = encodeURIComponent(eventKey);
    const escapedEventKey = escapeHtml(eventKey);
    const childrenMarkup = children.length
      ? `<ul class="global-admin-children">${children.map((child) => `<li><strong>${escapeHtml(child.child_name)}</strong>: ${Number(child.quantity || 0)}</li>`).join("")}</ul>`
      : '<p class="msg">Nessun ordine salvato.</p>';

    return `
      <article class="global-admin-card">
        <h3>${escapeHtml(eventTitle)}</h3>
        <p class="global-admin-meta">
          <span>Foto ordinate: ${entry.ordered_photos_count || 0}</span>
          <span>Totale stampe: ${entry.total_copies || 0}</span>
        </p>
        ${childrenMarkup}
        <div class="global-admin-links">
          <button type="button" class="global-admin-open-link" data-event-key="${escapedEventKey}">Admin evento</button>
          <a href="api/admin/export?format=csv&event_key=${encodedEventKey}" target="_blank" rel="noopener">CSV</a>
          <a href="api/admin/export?format=child_csv&event_key=${encodedEventKey}" target="_blank" rel="noopener">CSV per nominativo</a>
          <a href="api/admin/export?format=script&event_key=${encodedEventKey}" target="_blank" rel="noopener">Script ordine</a>
        </div>
      </article>
    `;
  }).join("");
}

async function openEventAdmin(eventKey) {
  await api("api/admin/open-event", {
    method: "POST",
    body: JSON.stringify({ event_key: eventKey }),
  });

  deleteCookie(COOKIE_PIN);
  window.location.reload();
}

async function returnToGlobalAdmin() {
  await api("api/admin/return-global", { method: "POST" });
  deleteCookie(COOKIE_PIN);
  window.location.reload();
}

async function loadGlobalAdminSummary() {
  const data = await api("api/admin/global-summary");
  renderGlobalAdminSummary(data.events || []);
}

function setupGlobalAdmin() {
  const container = document.getElementById("global-admin-summary");
  const statusEl = document.getElementById("global-admin-msg");
  if (!container) {
    return;
  }

  container.addEventListener("click", async (event) => {
    if (!(event.target instanceof Element)) {
      return;
    }

    const button = event.target.closest(".global-admin-open-link");
    if (!button) {
      return;
    }

    const eventKey = button.dataset.eventKey || "";
    if (!eventKey) {
      return;
    }

    const previousText = button.textContent;
    button.disabled = true;
    button.textContent = "Apro admin...";
    if (statusEl) {
      msg(statusEl, "Apro la pagina admin dell'evento...", true);
    }

    try {
      await openEventAdmin(eventKey);
      if (statusEl) {
        msg(statusEl, "", true);
      }
    } catch (err) {
      button.disabled = false;
      button.textContent = previousText;
      if (statusEl) {
        msg(statusEl, err.message || "Impossibile aprire l'admin dell'evento.");
      }
    }
  });
}

function setupFamilyLogin() {
  const pinBtn = document.getElementById("pin-btn");
  const pinInput = document.getElementById("pin-input");
  const pinMsg = document.getElementById("pin-msg");
  const returnGlobalBtn = document.getElementById("return-global-admin-btn");

  showLoggedOutState();
  pinInput.value = getCookie(COOKIE_PIN);

  const doLogin = async (pin) => {
    await api("api/login", {
      method: "POST",
      body: JSON.stringify({ pin }),
    });
    setCookie(COOKIE_PIN, pin);
    msg(pinMsg, "Accesso effettuato", true);
    document.getElementById("family-login").classList.add("hidden");
    await bootstrapFamilyApp();
  };

  pinBtn.addEventListener("click", async () => {
    try {
      const pin = pinInput.value.trim();
      if (!pin) {
        msg(pinMsg, "Inserisci il PIN evento.");
        return;
      }

      await doLogin(pin);
    } catch (err) {
      msg(pinMsg, err.message);
      clearFamilyCookies();
    }
  });

  pinInput.addEventListener("keydown", async (event) => {
    if (event.key !== "Enter") {
      return;
    }

    pinBtn.click();
  });

  returnGlobalBtn.addEventListener("click", async () => {
    const previousText = returnGlobalBtn.textContent;
    returnGlobalBtn.disabled = true;
    returnGlobalBtn.textContent = "Torno...";
    try {
      await returnToGlobalAdmin();
    } catch (err) {
      returnGlobalBtn.disabled = false;
      returnGlobalBtn.textContent = previousText;
      setSaveStatus(err.message || "Impossibile tornare ad admin globale.", "error");
    }
  });

  const savedPin = getCookie(COOKIE_PIN).trim();
  if (savedPin) {
    doLogin(savedPin).catch(() => {
      clearFamilyCookies();
      msg(pinMsg, "Sessione non ripristinata: inserisci di nuovo il PIN.");
      showLoggedOutState();
    });
  } else {
    bootstrapFamilyApp().catch(() => {
      showLoggedOutState();
    });
  }
}

async function adminLoadChildren() {
  const data = await api("api/admin/children");
  document.getElementById("children-content").value = data.content || "";
}

async function adminSaveChildren() {
  const content = document.getElementById("children-content").value;
  await api("api/admin/children", {
    method: "POST",
    body: JSON.stringify({ content }),
  });
}

async function adminLoadSettings() {
  const data = await api("api/admin/settings");
  document.getElementById("deadline-input").value = data.deadline || "";
  document.getElementById("open-input").checked = !!data.open;
}

async function adminSaveSettings() {
  const deadline = document.getElementById("deadline-input").value.trim();
  const open = document.getElementById("open-input").checked;
  await api("api/admin/settings", {
    method: "POST",
    body: JSON.stringify({ deadline, open }),
  });
}

async function adminCheckPhotos() {
  const data = await api("api/admin/photos");
  document.getElementById("photos-count").textContent = `${data.count} file immagine trovati`;
}

function setupAdmin() {
  const adminMsg = document.getElementById("admin-msg");

  document.getElementById("children-save-btn").addEventListener("click", async () => {
    try {
      await adminSaveChildren();
      msg(adminMsg, "Nominativi salvati", true);
    } catch (err) {
      msg(adminMsg, err.message);
    }
  });

  document.getElementById("children-load-btn").addEventListener("click", async () => {
    try {
      await adminLoadChildren();
      msg(adminMsg, "Nominativi ricaricati", true);
    } catch (err) {
      msg(adminMsg, err.message);
    }
  });

  document.getElementById("settings-save-btn").addEventListener("click", async () => {
    try {
      await adminSaveSettings();
      msg(adminMsg, "Impostazioni salvate", true);
    } catch (err) {
      msg(adminMsg, err.message);
    }
  });

  document.getElementById("settings-load-btn").addEventListener("click", async () => {
    try {
      await adminLoadSettings();
      msg(adminMsg, "Impostazioni ricaricate", true);
    } catch (err) {
      msg(adminMsg, err.message);
    }
  });

  document.getElementById("photos-check-btn").addEventListener("click", async () => {
    try {
      await adminCheckPhotos();
      msg(adminMsg, "Cartella foto verificata", true);
    } catch (err) {
      msg(adminMsg, err.message);
    }
  });
}

setupFamilyLogin();
setupAdmin();
setupGlobalAdmin();
