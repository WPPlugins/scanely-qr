(async function () {
  "use strict";
  const C = window.ScanelyConfig,
    T = window.ScanelyTools,
    app = document.getElementById("sc-app");
  C.id = Number(C.id);
  C.sourceId = Number(C.sourceId);
  C.connected = !!C.connected;
  C.woo = !!C.woo;
  C.native = !!C.native;
  const draftKey = "scanely-wp-draft:" + C.userId;
  let draftReader = null;
  const hasPro = () =>
    C.account.features?.schedules ??
    ["pro", "business", "ltd_tier1", "ltd_tier2", "ltd_tier3"].includes(
      C.account.plan,
    );
  async function refreshAccount() {
    if (!C.connected) return;
    try {
      C.account = await api("account");
    } catch (e) {
      C.accountError = e.message;
    }
  }
  function rememberDraft() {
    if (!draftReader) return;
    try {
      sessionStorage.setItem(
        draftKey,
        JSON.stringify({
          savedAt: Date.now(),
          id: C.id,
          record: draftReader(),
        }),
      );
    } catch {
      throw new Error(
        "Your browser could not preserve this draft. Enable site storage before leaving the editor.",
      );
    }
  }
  async function connect(upgrade = false) {
    rememberDraft();
    const result = await api(
      upgrade && C.native ? "upgrade_start" : "connect_start",
      { page: C.page, id: C.id },
    );
    location.assign(result.url);
  }
  function appLink(qr = "") {
    return C.account.connectionId
      ? C.appUrl +
          "/connect/wordpress/open?wp_site=" +
          encodeURIComponent(C.account.connectionId) +
          (qr ? "&wp_qr=" + encodeURIComponent(qr) : "")
      : C.appUrl + "/dashboard" + (qr ? "/qr/" + encodeURIComponent(qr) : "");
  }
  function connectionBanner() {
    if (!C.connected)
      return `<section class="sc-connect-banner"><div><strong>Keep your printed codes useful</strong><p>Connect a free Scanely account to edit destinations and track scans. Start with 3 dynamic codes and 1,000 scans per month.</p></div><button type="button" class="sc-btn primary" data-connect>Create free account / Connect</button></section>`;
    const a = C.account,
      u = a.usage,
      limit = a.limits?.maxQrCodes;
    const near = u && limit > 0 && u.qrCount >= Math.ceil((limit * 2) / 3);
    const nearScans =
      u &&
      a.limits?.maxScansPerMonth > 0 &&
      u.monthlyScans >= Math.ceil(a.limits.maxScansPerMonth * 0.8);
    return `<section class="sc-connect-banner"><div><strong>${esc(a.planLabel || a.plan)} · ${esc(a.workspaceName || "Personal workspace")}</strong><p>${u ? `${Number(u.qrCount)} / ${limit === -1 ? "Unlimited" : Number(limit)} dynamic QR codes · ${Number(u.monthlyScans).toLocaleString()} / ${Number(a.limits.maxScansPerMonth).toLocaleString()} scans this month` : "Connected to " + esc(a.email)}<br>Shared with your Scanely account and connected sites.${near ? " You’re approaching your code limit." : nearScans ? " You’re approaching your monthly scan allowance." : ""}</p>${C.accountError ? `<p>${esc(C.accountError)}</p>` : ""}</div><div class="sc-row"><a class="sc-btn" href="${esc(appLink())}" target="_blank" rel="noopener">Open Scanely</a>${a.canUpgrade !== false ? '<button type="button" class="sc-btn" data-upgrade>View plans</button>' : '<span class="sc-note">Ask the workspace owner to upgrade.</span>'}</div></section>`;
  }
  app.addEventListener("click", async (event) => {
    const button = event.target.closest(
      "[data-connect],[data-upgrade],[data-dynamic]",
    );
    if (!button) return;
    event.preventDefault();
    button.disabled = true;
    try {
      if (button.hasAttribute("data-dynamic")) {
        const mode = document.querySelector("#sc-editor [name=mode]");
        if (mode) {
          mode.value = "dynamic";
          mode.dispatchEvent(new Event("input", { bubbles: true }));
        }
        if (C.connected) return;
      }
      await connect(button.hasAttribute("data-upgrade"));
    } catch (e) {
      message(e.message, true);
    } finally {
      button.disabled = false;
    }
  });
  const $ = (s, el = document) => el.querySelector(s),
    $$ = (s, el = document) => [...el.querySelectorAll(s)];
  const esc = (s) =>
    String(s ?? "").replace(
      /[&<>"']/g,
      (c) =>
        ({
          "&": "&amp;",
          "<": "&lt;",
          ">": "&gt;",
          '"': "&quot;",
          "'": "&#39;",
        })[c],
    );
  const href = (page, id) =>
    C.admin + "?page=" + page + (id ? "&id=" + id : "");
  const btn = (label, id, primary = false) =>
    `<button type="button" class="sc-btn${primary ? " primary" : ""}" id="${id}">${label}</button>`;
  const { field, select, setting, sourceOptions, sourcePicker } =
    window.ScanelyAdminUI;
  const toggle = (title, name, checked = false, description = "") =>
    `<div class="sc-settings-list">${setting({ name, title, checked, description })}</div>`;
  const head = (title, sub, action = "") =>
    `<div class="sc-top"><div><h1>${title}</h1><p>${sub}</p></div>${action}</div>`;
  function message(text, error = false) {
    const el = $("#sc-message");
    el.className = text ? "sc-message" + (error ? " error" : "") : "";
    el.textContent = text;
  }
  async function api(op, data = {}) {
    const r = await fetch(C.ajax, {
      method: "POST",
      credentials: "same-origin",
      body: new URLSearchParams({
        action: "scanely_v2",
        nonce: C.nonce,
        op,
        data: JSON.stringify(data),
      }),
    });
    let json;
    try {
      json = await r.json();
    } catch {
      throw new Error(
        "The server did not return a valid response. Refresh and try again.",
      );
    }
    if (!r.ok || !json.success)
      throw new Error(
        json.data?.message || "The request failed. Refresh and try again.",
      );
    return json.data;
  }
  function action(selector, fn) {
    const element = $(selector);
    if (!element) return;
    element.addEventListener("click", async (e) => {
      e.preventDefault();
      element.disabled = true;
      message("");
      try {
        await fn(e);
      } catch (err) {
        message(err.message, true);
      } finally {
        element.disabled = false;
      }
    });
  }
  function formData(form) {
    const d = Object.fromEntries(new FormData(form));
    $$("input[type=checkbox]", form).forEach((c) => (d[c.name] = c.checked));
    return d;
  }
  async function allRecords() {
    let items = [],
      page = 1,
      r;
    do {
      r = await api("list", { page });
      items.push(...r.items);
      page++;
    } while (page <= r.pages);
    return items;
  }
  function previewPanel() {
    return `<aside class="sc-panel sc-preview"><h2>Preview</h2><div id="sc-preview"><p class="sc-muted">Choose a destination.</p></div><p id="sc-preview-note" class="sc-note"></p><div class="sc-row">${btn("PNG", "sc-png")}${btn("SVG", "sc-svg")}</div><p class="sc-note">Full-resolution PNG · vector SVG<br>Four-module quiet zone included</p><code id="sc-shortcode" class="sc-code" hidden></code></aside>`;
  }
  let previewVersion = 0;
  async function preview(data) {
    const version = ++previewVersion;
    try {
      const svg = await T.svg(data);
      if (version !== previewVersion) return;
      $("#sc-preview").innerHTML = svg;
      $("#sc-preview-note").textContent =
        data.mode === "dynamic"
          ? "Encodes your stable Scanely short link."
          : "Static QR: the destination is part of the printed code.";
      $("#sc-png").disabled = $("#sc-svg").disabled = false;
      const ratio = T.contrast(data.fg, data.transparent ? "#ffffff" : data.bg);
      if (ratio < 3) {
        $("#sc-preview-note").textContent =
          "Low contrast. Choose a darker foreground or lighter background before exporting.";
        $("#sc-png").disabled = $("#sc-svg").disabled = true;
      } else if (data.transparent) {
        $("#sc-preview-note").textContent +=
          " Transparent export: place it on a light, plain background.";
      }
    } catch (e) {
      if (version !== previewVersion) return;
      $("#sc-preview").innerHTML = `<p class="sc-muted">${esc(e.message)}</p>`;
      $("#sc-preview-note").textContent = "";
      $("#sc-png").disabled = $("#sc-svg").disabled = true;
    }
  }
  function exports(getData) {
    action("#sc-png", async () => {
      const d = getData();
      T.download(await T.png(d), T.filename(d.name) + ".png");
    });
    action("#sc-svg", async () => {
      const d = getData();
      T.download(
        new Blob([await T.svg(d)], { type: "image/svg+xml" }),
        T.filename(d.name) + ".svg",
      );
    });
  }
  async function library(page = 1, search = "") {
    const r = await api("list", { page, search });
    app.innerHTML =
      head(
        "QR codes",
        "Your WordPress content, ready for the real world.",
        `<a class="sc-btn primary" href="${href("scanely-qr-create")}">Create QR</a>`,
      ) +
      (!C.onboarding.completed && !C.onboarding.dismissed
        ? `<section class="sc-setup-invite"><div><strong>Make your first scan count</strong><p>Connect Scanely, choose your first use and check the result.</p></div><div class="sc-row"><a class="sc-btn primary" href="${href("scanely-qr-start")}">Get started</a><button class="sc-btn" id="sc-dismiss-setup" type="button">Later</button></div></section>`
        : "") +
      connectionBanner() +
      (C.connected
        ? `<div class="sc-row" style="margin-bottom:20px">${btn("Use an existing Scanely QR", "sc-use-existing")}</div><div id="sc-remote-library"></div>`
        : "") +
      `<form id="sc-search" class="sc-search"><input aria-label="Search codes" name="search" placeholder="Search your QR codes" value="${esc(search)}"><button class="sc-btn">Search</button></form>`;
    if (!r.items.length)
      app.innerHTML += `<div class="sc-empty"><h2>${search ? "No matching codes" : "Start with something worth scanning"}</h2><p>${search ? "Try a different name." : "Turn a page, product or PDF into a QR code. Save it here, then download a file or a ready-to-print card."}</p><a class="sc-btn primary" href="${href("scanely-qr-create")}">Create your first QR</a></div>`;
    else
      app.innerHTML += `<div class="sc-table-wrap"><table class="sc-table"><thead><tr><th>Name / destination</th><th>Source</th><th>Mode</th><th>Scans</th><th></th></tr></thead><tbody>${r.items.map((item) => `<tr><td>${esc(item.name)}<small title="${esc(item.url)}">${esc(item.url)}</small>${item.pending ? '<span class="sc-tag">Needs sync</span>' : ""}</td><td>${esc({ url: "Link", post: "Post", page: "Page", product: "Product", media: "PDF" }[item.source])}</td><td><span class="sc-tag ${item.mode === "dynamic" ? "green" : ""}">${item.mode === "dynamic" ? "Dynamic" : "Static"}</span>${item.schedule ? "<small>Scheduled</small>" : ""}</td><td>${item.mode === "static" ? "—" : (item.scanCount ?? "Not refreshed")}</td><td><a class="sc-btn" href="${href("scanely-qr-create", item.id)}">Edit</a></td></tr>`).join("")}</tbody></table></div><div class="sc-row spread" style="margin-top:18px"><span class="sc-note">${r.total} codes · Page ${page} of ${r.pages}</span><div class="sc-row">${page > 1 ? btn("Previous", "sc-prev") : ""}${page < r.pages ? btn("Next", "sc-next") : ""}</div></div>`;
    $("#sc-search").onsubmit = (e) => {
      e.preventDefault();
      library(1, new FormData(e.target).get("search")).catch((e) =>
        message(e.message, true),
      );
    };
    action("#sc-dismiss-setup", async () => {
      C.onboarding = await api("onboarding_progress", { dismissed: true });
      await library(page, search);
    });
    action("#sc-use-existing", () => remoteLibrary());
    action("#sc-prev", () => library(page - 1, search));
    action("#sc-next", () => library(page + 1, search));
  }
  async function remoteLibrary(page = 1, search = "") {
    const r = await api("remote_list", { page, search }),
      target = $("#sc-remote-library");
    target.innerHTML = `<section class="sc-panel"><h2>Use a code you already own</h2><p class="sc-note">Adds a link to your WordPress library. Keeps the same printed QR, history and account limit. Link codes and daily schedules can be edited here; other content types stay in Scanely.</p><form id="sc-remote-search" class="sc-search"><input name="search" aria-label="Search Scanely codes" value="${esc(search)}" placeholder="Search Scanely"><button class="sc-btn">Search</button></form>${r.items.map((q) => `<div class="sc-row spread sc-remote-item"><div><strong>${esc(q.name || q.slug)}</strong><p class="sc-note">${esc(q.destination_url)} · ${Number(q.scan_count)} scans</p></div><button type="button" class="sc-btn" data-attach="${esc(q.id)}">Use this QR</button></div>`).join("") || "<p>No matching codes in this workspace.</p>"}<div class="sc-row">${page > 1 ? btn("Previous", "sc-remote-prev") : ""}${page * 30 < r.total ? btn("Next", "sc-remote-next") : ""}</div></section>`;
    $("#sc-remote-search").onsubmit = (e) => {
      e.preventDefault();
      remoteLibrary(1, new FormData(e.target).get("search")).catch((e) =>
        message(e.message, true),
      );
    };
    action("#sc-remote-prev", () => remoteLibrary(page - 1, search));
    action("#sc-remote-next", () => remoteLibrary(page + 1, search));
    $$("[data-attach]").forEach(
      (b) =>
        (b.onclick = async () => {
          b.disabled = true;
          try {
            const record = await api("remote_attach", {
              remoteId: b.dataset.attach,
            });
            location.assign(href("scanely-qr-create", record.id));
          } catch (e) {
            message(e.message, true);
            b.disabled = false;
          }
        }),
    );
  }
  async function editor() {
    let record = C.id
      ? await api("get", { id: C.id })
      : {
          name: "",
          mode: "static",
          source: C.source || "url",
          sourceId: C.sourceId,
          url: "",
          size: C.settings.size,
          fg: C.settings.fg,
          bg: C.settings.bg,
          text: "",
          schedule: null,
          isActive: true,
        };
    if (!C.id && record.sourceId) {
      const source = await api("source", record);
      record = { ...record, ...source };
    }
    let restored = false;
    try {
      const draft = JSON.parse(sessionStorage.getItem(draftKey) || "null");
      if (
        draft &&
        Number(draft.id) === C.id &&
        Date.now() - draft.savedAt < 2 * 60 * 60 * 1000
      ) {
        record = { ...record, ...draft.record };
        restored = true;
      }
    } catch {}
    let windows = record.schedule?.windows?.map((w) => ({ ...w })) || [
      { start: "08:00", end: "12:00", url: "" },
    ];
    app.innerHTML =
      head(
        record.id ? "Edit QR code" : "Create QR code",
        "Choose your content. Make it yours. Keep it useful.",
        `<a href="${href("scanely-qr")}" class="sc-btn">All QR codes</a>`,
      ) +
      connectionBanner() +
      `<div class="sc-grid"><form id="sc-editor" class="sc-panel">${field("Name", "name", record.name, "text", 'required maxlength="255" placeholder="e.g. Summer menu"')}<div class="sc-fields">${select("Content source", "source", sourceOptions(C.woo), record.source)}${select(
        "QR mode",
        "mode",
        [
          ["static", "Static · free"],
          ["dynamic", "Dynamic · track scans & edit later"],
        ],
        record.mode,
      )}</div><div id="sc-source-picker"></div>${field("Destination URL", "url", record.url, "url", 'required placeholder="https://example.com"')}<p class="sc-note" id="sc-mode-note"></p><div id="sc-mode-cta"></div><hr class="sc-rule"><h2>Appearance</h2><div class="sc-fields three">${field("Foreground", "fg", record.fg, "color")}${field("Background", "bg", record.bg, "color")}${select(
        "PNG size",
        "size",
        [
          [256, "256 × 256 px"],
          [512, "512 × 512 px"],
          [1024, "1024 × 1024 px"],
          [2048, "2048 × 2048 px"],
        ],
        record.size,
      )}</div>${toggle("Transparent background", "transparent", record.transparent, "Remove the background in PNG and SVG exports.")}${field("Caption", "text", record.text, "text", 'maxlength="60" placeholder="Scan to view our menu"')}<section id="sc-dynamic"><hr class="sc-rule"><h2>Destination schedule</h2>${!hasPro() ? '<p class="sc-note">Daily schedules are included with Pro, Business and every Lifetime plan.</p><button type="button" class="sc-btn" data-upgrade>Explore plans for schedules</button>' : ""}${toggle("Daily URL schedule", "scheduled", !!record.schedule, "Show different destinations at specific times of day.")}<div id="sc-schedule">${select("Timezone", "timezone", [["America/New_York", "Eastern · New York"], ["America/Chicago", "Central · Chicago"], ["America/Denver", "Mountain · Denver"], ["America/Los_Angeles", "Pacific · Los Angeles"], ["America/Phoenix", "Arizona · Phoenix"], ["America/Anchorage", "Alaska · Anchorage"], ["Pacific/Honolulu", "Hawaii · Honolulu"], ...C.timezones.filter((v) => !["America/New_York", "America/Chicago", "America/Denver", "America/Los_Angeles", "America/Phoenix", "America/Anchorage", "Pacific/Honolulu"].includes(v)).map((v) => [v, v])], record.schedule?.timezone || "America/New_York")}<p class="sc-note">Hours use the selected timezone, including daylight saving time. Outside these windows, visitors see the destination above. Overnight windows are supported.</p><div id="sc-windows"></div>${btn("Add time window", "sc-add-window")}<p class="sc-note">Start is included; end is excluded. Maximum 12 windows.</p></div>${toggle("Active QR code", "isActive", record.isActive, "Keep the dynamic link available to people who scan it.")}</section><hr class="sc-rule"><div class="sc-form-footer"><button class="sc-btn primary" type="submit" id="sc-save">${record.id ? "Save changes" : "Save QR code"}</button><span class="sc-note" id="sc-save-state"></span></div>${record.id ? `<div class="sc-row" style="margin-top:16px"><a class="sc-btn" href="${href("scanely-qr-print", record.id)}">Create a print</a>${record.remoteId ? btn("Refresh status", "sc-refresh") + btn("Load remote changes", "sc-pull") + `<a class="sc-btn" href="${esc(appLink(record.remoteId))}" target="_blank" rel="noopener">Analytics in Scanely</a>` : ""}</div><p class="sc-note" id="sc-remote-status"></p>` : ""}</form>${previewPanel()}</div>`;
    const form = $("#sc-editor");
    if (record.remoteId) $("[name=mode]", form).disabled = true;
    function readWindows() {
      return $$(".sc-window").map((el) => ({
        start: $("[data-time=start]", el).value,
        end: $("[data-time=end]", el).value,
        url: $("[data-time=url]", el).value,
      }));
    }
    function get() {
      const d = formData(form);
      return {
        ...record,
        ...d,
        mode: record.remoteId ? "dynamic" : d.mode,
        size: Number(d.size),
        sourceId: record.sourceId,
        schedule:
          d.mode === "static" || !d.scheduled
            ? null
            : { mode: "daily", timezone: d.timezone, windows: readWindows() },
      };
    }
    draftReader = get;
    function drawWindows() {
      $("#sc-windows").innerHTML = windows
        .map(
          (w, i) =>
            `<fieldset class="sc-window"><legend>Window ${i + 1}</legend><div class="sc-fields"><label class="sc-field"><span>Start</span><input type="time" data-time="start" value="${esc(w.start)}"></label><label class="sc-field"><span>End</span><input type="time" data-time="end" value="${esc(w.end)}"></label></div><label class="sc-field"><span>URL during these hours</span><input type="url" data-time="url" placeholder="https://example.com/breakfast" value="${esc(w.url)}"></label><button type="button" class="link" data-remove="${i}">Remove window</button></fieldset>`,
        )
        .join("");
      $$("[data-remove]").forEach(
        (b) =>
          (b.onclick = () => {
            windows = readWindows().filter(
              (_, i) => i !== Number(b.dataset.remove),
            );
            drawWindows();
          }),
      );
      $("#sc-add-window").disabled = windows.length >= 12;
    }
    function mode() {
      const dynamic = get().mode === "dynamic";
      $("#sc-dynamic").hidden = !dynamic;
      $("#sc-schedule").hidden = !$("[name=scheduled]").checked;
      $$("input,select,button", $("#sc-schedule")).forEach(
        (el) => (el.disabled = !dynamic || !$("[name=scheduled]").checked),
      );
      $("#sc-mode-note").textContent = dynamic
        ? C.connected
          ? "Changing the destination keeps the same printable QR. Save before downloading a new code."
          : "Connect a free Scanely account to create this dynamic QR. Your draft will be kept."
        : "Static codes work without an account. Their destination cannot change after printing.";
      $("#sc-mode-cta").innerHTML = dynamic
        ? !C.connected
          ? '<button type="button" class="sc-btn" data-connect>Connect free to track scans</button>'
          : ""
        : '<button type="button" class="sc-btn" data-dynamic>Make this a dynamic QR</button><p class="sc-note">Creates a new printable code. A static copy already printed will keep its original destination.</p>';
      const save = $("#sc-save");
      save.textContent =
        dynamic && !C.connected
          ? "Connect to continue"
          : record.id
            ? "Save changes"
            : "Save QR code";
    }
    async function chooseSource() {
      const source = $("[name=source]").value;
      $("[name=url]").readOnly = source !== "url";
      sourcePicker({
        container: $("#sc-source-picker"),
        source,
        api,
        autoList: !record.sourceId,
        onError: (e) => message(e.message, true),
        onSelect: ({ id, url, title }) => {
          record.sourceId = id;
          $("[name=url]").value = url;
          if (!$("[name=name]").value) $("[name=name]").value = title;
          preview(get());
        },
      });
    }
    drawWindows();
    mode();
    await chooseSource();
    preview(get());
    exports(get);
    if (record.id) {
      $("#sc-shortcode").hidden = false;
      $("#sc-shortcode").textContent = `[scanely_qr id="${record.id}"]`;
    }
    if (restored)
      message("Your draft has been restored. Review it and save when ready.");
    else if (record.error) message(record.error, true);
    $("[name=source]").onchange = () => {
      record.sourceId = 0;
      $("[name=url]").value = "";
      chooseSource().catch((e) => message(e.message, true));
      preview(get());
    };
    form.addEventListener("input", () => {
      mode();
      preview(get());
      $("#sc-save-state").textContent = "Unsaved changes";
    });
    action("#sc-add-window", () => {
      windows = readWindows();
      if (windows.length < 12)
        windows.push({ start: "17:00", end: "22:00", url: "" });
      drawWindows();
      mode();
    });
    form.onsubmit = async (e) => {
      e.preventDefault();
      const save = $("#sc-save");
      save.disabled = true;
      message("");
      try {
        const data = get();
        if (data.mode === "dynamic" && !C.connected) {
          await connect();
          return;
        }
        if (data.mode === "dynamic" && data.schedule && !hasPro()) {
          await connect(true);
          return;
        }
        if (
          data.mode === "dynamic" &&
          !record.remoteId &&
          C.account.usage &&
          C.account.limits?.maxQrCodes > 0 &&
          C.account.usage.qrCount >= C.account.limits.maxQrCodes
        ) {
          await connect(true);
          return;
        }
        if (T.contrast(data.fg, data.transparent ? "#ffffff" : data.bg) < 3)
          throw new Error("Increase the QR contrast before saving.");
        const result = await api("save", data);
        const isNewRecord = !C.id;
        record = result.record;
        C.id = record.id;
        history.replaceState(null, "", href("scanely-qr-create", record.id));
        if (!result.saved) {
          message(result.message, true);
          $("#sc-save-state").textContent = "Draft saved locally · needs sync";
        } else {
          try {
            sessionStorage.removeItem(draftKey);
          } catch {}
          await refreshAccount();
          message("QR saved. Your downloads use the saved code.");
          $("#sc-save-state").textContent = "Saved";
          $("#sc-save").textContent = "Save changes";
        }
        $("#sc-shortcode").hidden = false;
        $("#sc-shortcode").textContent = `[scanely_qr id="${record.id}"]`;
        preview(get());
        if (result.saved && isNewRecord) {
          C.id = record.id;
          await editor();
          message("QR saved. Download it or create a print.");
        }
      } catch (err) {
        message(err.message, true);
      } finally {
        save.disabled = false;
      }
    };
    action("#sc-pull", async () => {
      await api("pull", { id: record.id });
      try {
        sessionStorage.removeItem(draftKey);
      } catch {}
      C.id = record.id;
      await editor();
      message(
        "Remote destination, schedule and status loaded. Review them before saving further edits.",
      );
    });
    action("#sc-refresh", async () => {
      const r = await api("refresh", { id: record.id });
      $("#sc-remote-status").textContent =
        `${r.scanCount ?? 0} scans · ${r.remoteActive ? "Active" : "Paused"} · Checked ${new Date(r.checkedAt).toLocaleString()}`;
      if (r.remoteDestination !== record.url)
        message(
          "The destination changed in Scanely. Review it there before saving local edits.",
          true,
        );
    });
  }
  const presets = [
    [
      "general",
      "General",
      "A simple scan-to-open card",
      "Scan to find out more",
    ],
    [
      "menu",
      "Restaurant menu",
      "A menu for your table or counter",
      "Scan to view our menu",
    ],
    [
      "reviews",
      "Reviews & feedback",
      "A card asking for feedback",
      "Tell us what you think",
    ],
    [
      "product",
      "Product label",
      "Connect a shelf to a product",
      "Explore this product",
    ],
    [
      "package",
      "Package insert",
      "Help customers after delivery",
      "Thank you for your order",
    ],
    [
      "pdf",
      "PDF document",
      "Instructions, catalogs and guides",
      "Scan to open the document",
    ],
  ];
  async function printKit() {
    const records = (await allRecords()).filter(
      (r) => r.mode === "static" || r.shortUrl,
    );
    let selected = records.find((r) => r.id === C.id) || records[0];
    let preset = "general";
    app.innerHTML =
      head(
        "Print templates",
        "Ready for your counter, packaging or next campaign.",
      ) +
      `<div class="sc-templates">${presets.map(([id, title, desc]) => `<button class="sc-template ${id === preset ? "selected" : ""}" data-template="${id}"><strong>${title}</strong><span>${desc}</span></button>`).join("")}</div>`;
    if (!selected) {
      app.innerHTML += `<div class="sc-empty"><h2>Save a QR to start printing</h2><p>Choose your destination first. Your saved code will appear here.</p><a class="sc-btn primary" href="${href("scanely-qr-create")}">Create QR</a></div>`;
      return;
    }
    app.innerHTML += `<div class="sc-grid"><form class="sc-panel" id="sc-print-form">${select(
      "Saved QR",
      "id",
      records.map((r) => [r.id, r.name + " · " + r.mode]),
      selected.id,
    )}${field("Heading", "title", "Scan to find out more", "text", 'required maxlength="60"')}${field("Description", "subtitle", "Open your camera and point it at the code.", "text", 'maxlength="100"')}${select(
      "Paper",
      "paper",
      [
        ["letter", "US Letter · 8.5 × 11 in"],
        ["a4", "A4 · 210 × 297 mm"],
        ["card", "Card · 90 × 55 mm"],
      ],
      "letter",
    )}${toggle("Label sheet", "sheet", false, "Repeat the QR as 10 labels on US Letter or A4 paper.")}<p class="sc-note">Vector QR in every PDF. Print at 100% scale and test a copy before a large print run.</p><button class="sc-btn primary">Download print PDF</button></form><aside class="sc-panel sc-preview"><h2>Your print</h2><div class="sc-print-mock" id="sc-print-mock"></div><p class="sc-note">Layout preview · QR points to your saved destination.</p></aside></div>`;
    const form = $("#sc-print-form");
    async function draw() {
      const d = formData(form);
      selected = records.find((r) => r.id === Number(d.id));
      $("[name=sheet]").disabled = d.paper === "card";
      const svg = await T.svg({
        ...selected,
        bg: selected.transparent ? "#ffffff" : selected.bg,
        transparent: false,
      });
      $("#sc-print-mock").innerHTML =
        `<h3>${esc(d.title)}</h3>${svg}<p>${esc(d.subtitle)}</p>`;
    }
    form.addEventListener("input", () =>
      draw().catch((e) => message(e.message, true)),
    );
    $$("[data-template]").forEach(
      (el) =>
        (el.onclick = () => {
          preset = el.dataset.template;
          $$("[data-template]").forEach((b) =>
            b.classList.toggle("selected", b === el),
          );
          $("[name=title]").value = presets.find((p) => p[0] === preset)[3];
          draw().catch((e) => message(e.message, true));
        }),
    );
    form.onsubmit = async (e) => {
      e.preventDefault();
      const b = $("button", form);
      b.disabled = true;
      try {
        const d = formData(form);
        await T.printPDF(
          Array(d.sheet && d.paper !== "card" ? 10 : 1).fill(selected),
          { ...d, name: presets.find((p) => p[0] === preset)[1] },
        );
        message("Print PDF downloaded.");
      } catch (err) {
        message(err.message, true);
      } finally {
        b.disabled = false;
      }
    };
    await draw();
  }
  async function bulk() {
    let items = [],
      selected = new Map(),
      pages = 0,
      page = 1,
      cancel = false;
    app.innerHTML =
      head(
        "Bulk export",
        C.woo
          ? "Create QR codes for your content and prepare order inserts in batches."
          : "Create QR codes for your published content in batches.",
      ) +
      `<div class="sc-bulk-tabs" role="tablist" aria-label="Bulk export type"><button type="button" role="tab" id="sc-bulk-content-tab" aria-controls="sc-bulk-content" aria-selected="true">Products &amp; content</button>${C.woo ? '<button type="button" role="tab" id="sc-bulk-orders-tab" aria-controls="sc-bulk-orders" aria-selected="false" tabindex="-1">WooCommerce orders</button>' : ""}</div><section id="sc-bulk-content" role="tabpanel" aria-labelledby="sc-bulk-content-tab"><div class="sc-panel"><form id="sc-bulk-filter"><div class="sc-fields three">${select("Content type", "type", [...(C.woo ? [["product", "WooCommerce products"]] : []), ["post", "Posts"], ["page", "Pages"]], C.woo ? "product" : "post")}${field("Search", "search", "", "search", 'placeholder="All published content"')}${select("Category", "category", [[0, "All categories"]], 0)}</div><button class="sc-btn primary">Find content</button></form><p class="sc-note">These exports contain static links to your content. To print tracked codes, use saved dynamic QR codes in Print templates.</p></div><div class="sc-panel"><div class="sc-row spread"><h2 id="sc-count">Choose content to export</h2><div class="sc-row">${btn("Select this page", "sc-select-page")}${btn("Select all matching", "sc-select-all")}${btn("Clear selection", "sc-clear")}</div></div><div id="sc-bulk-items" class="sc-bulk-list"></div><div class="sc-row" style="margin-top:12px">${btn("Previous", "sc-prev-content")}${btn("Next", "sc-next-content")}<span id="sc-content-page" class="sc-note"></span></div></div><div class="sc-panel"><div class="sc-fields">${select(
        "PNG size",
        "bulkSize",
        [
          [512, "512 px"],
          [1024, "1024 px"],
          [2048, "2048 px"],
        ],
        1024,
      )}${select(
        "Print paper",
        "bulkPaper",
        [
          ["letter", "US Letter"],
          ["a4", "A4"],
        ],
        "letter",
      )}</div><div class="sc-row">${btn("Download PNG ZIP", "sc-zip", true)}${btn("Download label-sheet PDF", "sc-sheet")}${btn("Cancel", "sc-cancel")}</div><p id="sc-progress-text" class="sc-note" aria-live="polite"></p><progress id="sc-progress" value="0" max="100" hidden></progress></div></section><section id="sc-bulk-orders" role="tabpanel" aria-labelledby="sc-bulk-orders-tab" hidden></section>`;
    let ordersMounted = false;
    const tabs = $$(".sc-bulk-tabs [role=tab]");
    tabs.forEach((tab, index) => {
      tab.onclick = async () => {
        tabs.forEach((other) => {
          const active = other === tab;
          other.setAttribute("aria-selected", String(active));
          other.tabIndex = active ? 0 : -1;
          $("#" + other.getAttribute("aria-controls")).hidden = !active;
        });
        if (tab.id === "sc-bulk-orders-tab" && !ordersMounted) {
          ordersMounted = true;
          await window.ScanelyOrderBulk({
            root: $("#sc-bulk-orders"),
            api,
            message,
          });
        }
      };
      tab.onkeydown = (event) => {
        const keys = {
          ArrowRight: (index + 1) % tabs.length,
          ArrowLeft: (index + tabs.length - 1) % tabs.length,
          Home: 0,
          End: tabs.length - 1,
        };
        if (!(event.key in keys)) return;
        event.preventDefault();
        tabs[keys[event.key]].focus();
        tabs[keys[event.key]].click();
      };
    });
    const filter = $("#sc-bulk-filter");
    function count() {
      $("#sc-count").textContent = selected.size + " selected";
    }
    function draw() {
      $("#sc-bulk-items").innerHTML =
        items
          .map(
            (p) =>
              `<label class="sc-check"><input type="checkbox" data-item="${p.id}" ${selected.has(p.id) ? "checked" : ""}><span>${esc(p.title)} <small>· #${p.id}</small></span></label>`,
          )
          .join("") ||
        '<p class="sc-note">No published content matches these filters.</p>';
      $$("[data-item]").forEach(
        (el) =>
          (el.onchange = () => {
            if (el.checked)
              selected.set(
                Number(el.dataset.item),
                items.find((i) => i.id === Number(el.dataset.item)),
              );
            else selected.delete(Number(el.dataset.item));
            count();
          }),
      );
      $("#sc-prev-content").disabled = page <= 1;
      $("#sc-next-content").disabled = page >= pages;
      $("#sc-content-page").textContent = pages
        ? `Page ${page} of ${pages}`
        : "";
      count();
    }
    async function load(p = 1) {
      const d = formData(filter);
      const r = await api("content", { ...d, page: p });
      items = r.items;
      pages = r.pages;
      page = p;
      draw();
    }
    async function categories() {
      const type = $("[name=type]").value;
      const r = type === "page" ? [] : await api("categories", { type });
      $("[name=category]").innerHTML =
        '<option value="0">All categories</option>' +
        r
          .map((t) => `<option value="${t.id}">${esc(t.name)}</option>`)
          .join("");
    }
    $("[name=type]").onchange = () =>
      categories().catch((e) => message(e.message, true));
    filter.onsubmit = (e) => {
      e.preventDefault();
      load().catch((e) => message(e.message, true));
    };
    action("#sc-prev-content", () => load(page - 1));
    action("#sc-next-content", () => load(page + 1));
    action("#sc-select-page", () => {
      items.forEach((i) => selected.set(i.id, i));
      draw();
    });
    action("#sc-clear", () => {
      selected.clear();
      draw();
    });
    action("#sc-select-all", async () => {
      cancel = false;
      const filters = formData(filter);
      let p = 1,
        r;
      selected.clear();
      do {
        if (cancel) throw new Error("Selection cancelled.");
        r = await api("content", { ...filters, page: p });
        r.items.forEach((i) => selected.set(i.id, i));
        count();
        $("#sc-progress-text").textContent =
          `Selected ${selected.size} of ${r.total}`;
        p++;
      } while (p <= r.pages);
      draw();
    });
    action("#sc-cancel", () => {
      cancel = true;
    });
    function data(item) {
      return {
        ...item,
        name: item.title,
        mode: "static",
        size: Number($("[name=bulkSize]").value),
        fg: C.settings.fg,
        bg: C.settings.bg,
      };
    }
    action("#sc-zip", async () => {
      if (!selected.size) throw new Error("Select content first.");
      cancel = false;
      $("#sc-progress").hidden = false;
      const zip = new JSZip(),
        failures = [];
      let done = 0;
      for (const item of selected.values()) {
        if (cancel)
          throw new Error("Export cancelled. No partial ZIP was downloaded.");
        try {
          zip.file(
            `${item.id}-${T.filename(item.title)}.png`,
            await T.png(data(item)),
          );
        } catch (e) {
          failures.push(`${item.id}: ${e.message}`);
        }
        done++;
        $("#sc-progress").value = (done / selected.size) * 90;
        $("#sc-progress-text").textContent =
          `Prepared ${done} of ${selected.size}`;
        await new Promise((r) => setTimeout(r, 0));
      }
      if (failures.length) zip.file("export-errors.txt", failures.join("\n"));
      const blob = await zip.generateAsync({ type: "blob" }, (m) => {
        $("#sc-progress").value = 90 + m.percent / 10;
      });
      if (cancel) throw new Error("Export cancelled.");
      T.download(blob, "scanely-qr-export.zip");
      $("#sc-progress-text").textContent =
        `Downloaded ${done - failures.length} codes${failures.length ? `. ${failures.length} failures listed in export-errors.txt.` : "."}`;
    });
    action("#sc-sheet", async () => {
      const list = [...selected.values()].map(data);
      await T.printPDF(
        list,
        {
          paper: $("[name=bulkPaper]").value,
          sheet: true,
          name: "product-labels",
          subtitle: "Scan to find out more",
        },
        (i, n) => {
          $("#sc-progress-text").textContent = `Prepared ${i} of ${n} labels`;
        },
      );
    });
    await categories();
    await load();
  }
  async function settings() {
    app.innerHTML =
      head(
        "Settings",
        "Defaults for your site. A connection when you need it.",
      ) +
      connectionBanner() +
      `<div class="sc-grid"><div><form class="sc-panel" id="sc-defaults"><h2>QR defaults</h2><div class="sc-fields three">${field("Foreground", "fg", C.settings.fg, "color")}${field("Background", "bg", C.settings.bg, "color")}${select(
        "PNG size",
        "size",
        [
          [256, "256 px"],
          [512, "512 px"],
          [1024, "1024 px"],
          [2048, "2048 px"],
        ],
        C.settings.size,
      )}</div>${toggle("Scanely credit", "branding", C.settings.branding, "Show “Powered by Scanely” below embedded QR codes.")}<hr class="sc-rule"><h2>WooCommerce</h2><p class="sc-note">Manage QR on invoices, packing slips and customer emails in the WooCommerce view.</p><a class="sc-btn" href="${esc(C.admin)}?page=scanely-qr-commerce">Open WooCommerce</a><button class="sc-btn primary">Save defaults</button></form><section class="sc-panel"><details class="sc-advanced" ${C.settings.tracking ? "open" : ""}><summary><strong>Advanced: purchase attribution</strong></summary><p>See which paid WooCommerce orders followed a scan of a dynamic QR code. Needs a Pro, Business or Lifetime plan. Scanely receives an attribution token, event identifier, order value and currency.</p><p class="sc-note">The plugin requests visitor consent before storing attribution. Existing consent tools can control it through the documented consent API. No name, email, address or product list is sent.</p><div class="sc-settings-list">${setting({ name: "tracking", id: "sc-tracking", title: "Purchase attribution", description: "Measure paid purchases that follow a QR visit. Changes apply immediately.", checked: C.settings.tracking })}</div><p class="sc-note">One website and goal per Scanely workspace. Existing tracking for another site will be preserved. Disabling here stops this plugin’s collection and sending.</p>${btn("Load 30-day report", "sc-report")}<div id="sc-report-view"></div></details></section></div><aside><section class="sc-panel"><h2>Scanely connection</h2>${C.connected ? `<span class="sc-tag green">Connected</span><p>${esc(C.account.email)}<br><span class="sc-muted">${esc(C.account.planLabel || C.account.plan)} · ${esc(C.account.workspaceName || "Personal workspace")}</span></p><div id="sc-workspaces"></div><div class="sc-row">${!C.native ? btn("Load workspaces", "sc-load-workspaces") : ""}<button type="button" class="sc-btn" data-connect>Change connection</button>${btn("Disconnect", "sc-disconnect")}</div>` : `<p>Edit destinations after printing and measure real scans. Free includes 3 dynamic QR codes and 1,000 scans per month.</p><button type="button" class="sc-btn primary" data-connect>Create free account / Connect</button>`}<p class="sc-note">You’ll sign in at Scanely and return here. This sends the site name and address to Scanely. No API key or separate plugin license is needed. Static tools stay local.</p><details><summary>Legacy Business API key</summary><form id="sc-connect">${field("API key", "key", "", "password", 'required autocomplete="off" placeholder="sk_live_…"')}<button class="sc-btn">Connect with API key</button></form><p class="sc-note">For existing Business integrations. Use Connect Scanely above for the simpler connection on any plan.</p></details></section><section class="sc-panel"><h2>Works without an account</h2><p class="sc-note">Static QR, PDF selection, Gutenberg, vector SVG, print templates and bulk exports stay available locally.</p><p class="sc-note">Connecting cannot change a static QR already printed. Create and download a dynamic code for tracking.</p></section></aside></div>`;
    $("#sc-defaults").onsubmit = async (e) => {
      e.preventDefault();
      const b = $("button", e.target);
      b.disabled = true;
      try {
        C.settings = await api("settings", formData(e.target));
        message("Defaults saved.");
      } catch (err) {
        message(err.message, true);
      } finally {
        b.disabled = false;
      }
    };
    $("#sc-connect").onsubmit = async (e) => {
      e.preventDefault();
      const b = $("button", e.target);
      b.disabled = true;
      try {
        C.account = await api("connect", formData(e.target));
        C.connected = true;
        location.reload();
      } catch (err) {
        message(err.message, true);
        b.disabled = false;
      }
    };
    action("#sc-disconnect", async () => {
      await api("disconnect");
      location.reload();
    });
    action("#sc-load-workspaces", async () => {
      const r = await api("workspaces");
      $("#sc-workspaces").innerHTML =
        select(
          "Workspace for this site",
          "workspace",
          [
            ["", "Personal workspace"],
            ...(r.items || [])
              .filter((w) => ["owner", "editor"].includes(w.role))
              .map((w) => [w.id, w.name]),
          ],
          C.workspace,
        ) + btn("Use workspace", "sc-set-workspace");
      action("#sc-set-workspace", async () => {
        await api("workspace", { id: $("[name=workspace]").value });
        location.reload();
      });
    });
    action("#sc-tracking", async () => {
      if (!C.settings.tracking && !C.connected) {
        await connect();
        return;
      }
      if (!C.settings.tracking && !hasPro()) {
        await connect(true);
        return;
      }
      C.settings = await api("tracking", { enabled: !C.settings.tracking });
      await settings();
      message(
        C.settings.tracking
          ? "Purchase attribution enabled. Visitors choose whether to allow it."
          : "Purchase attribution disabled.",
      );
    });
    action("#sc-report", async () => {
      if (!C.connected) {
        await connect();
        return;
      }
      if (!hasPro()) {
        await connect(true);
        return;
      }
      const r = await api("report");
      if (!r.available)
        throw new Error(
          "Conversion reports are unavailable for this workspace.",
        );
      $("#sc-report-view").innerHTML =
        `<hr class="sc-rule"><div class="sc-fields three"><div><div class="sc-stat">${Number(r.visits)}</div><small>Attributed visits</small></div><div><div class="sc-stat">${Number(r.conversions)}</div><small>Converted visits</small></div><div><div class="sc-stat">${Number(r.rate)}%</div><small>Conversion rate</small></div></div><p class="sc-note">${(r.revenue || []).map((v) => esc(new Intl.NumberFormat("en-US", { style: "currency", currency: v.currency }).format(v.valueMinor / 10 ** new Intl.NumberFormat("en-US", { style: "currency", currency: v.currency }).resolvedOptions().maximumFractionDigits))).join(" · ") || "No attributed revenue yet."}</p>`;
    });
  }
  try {
    await refreshAccount();
    switch (C.page) {
      case "scanely-qr-start":
        await window.ScanelyOnboarding({ C, app, api, message, connect, appLink });
        break;
      case "scanely-qr-commerce":
        await window.ScanelyCommerceAdmin({ C, app, api, message });
        break;
      case "scanely-qr-create":
        await editor();
        break;
      case "scanely-qr-print":
        await printKit();
        break;
      case "scanely-qr-bulk":
        await bulk();
        break;
      case "scanely-qr-settings":
      case "scanely-qr-connect":
        await settings();
        break;
      default:
        await library();
    }
    if (C.returned === "error" && C.connectionError)
      message(
        C.connectionError + " Your editor draft is kept in this browser.",
        true,
      );
    else if (C.returned === "connected" && !draftReader)
      message(
        "Connection refreshed. Your account limits and features are up to date.",
      );
    else if (C.returned === "canceled")
      message(
        "Connection canceled. Your draft and static tools are still available.",
      );
  } catch (e) {
    app.innerHTML =
      '<div class="sc-panel"><h2>This view could not load</h2><p>Refresh the page to try again.</p></div>';
    message(e.message, true);
  }
})();
