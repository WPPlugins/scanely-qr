/** Get started: existing QR and Commerce flows, with resumable progress. */
window.ScanelyOnboarding = async ({ C, app, api, message, connect, appLink }) => {
  const T = window.ScanelyTools;
  const { field, select, setting, sourceOptions, sourcePicker } = window.ScanelyAdminUI;
  const esc = (s) => String(s ?? "").replace(/[&<>"']/g, c => ({"&":"&amp;","<":"&lt;",">":"&gt;",'"':"&quot;","'":"&#39;"}[c]));
  const href = (page, id) => C.admin + "?page=" + page + (id ? "&id=" + id : "");
  const count = value => value === -1 ? "Unlimited" : Number(value || 0).toLocaleString("en-US");
  let state = { ...C.onboarding }, commerce = null, qr = null, usageError = "";
  // Step names say what happens in plain words; the account is optional, so the first one says so (November 2026).
  const steps = ["Scanely account (optional)", "Choose your QR code", "Preview and finish"];
  const canUseOrders = C.woo && C.manageWoo;
  if (state.goal === "orders" && !canUseOrders) state.goal = "content";
  if (state.qrId) {
    try { qr = await api("get", { id: state.qrId }); } catch { /* The library item may have been removed. */ }
  }
  async function progress(data) {
    state = C.onboarding = await api("onboarding_progress", canUseOrders ? data : { ...data, goal: "content" });
  }
  function on(selector, fn) {
    const el = app.querySelector(selector);
    if (!el) return;
    el.addEventListener("click", async event => {
      event.preventDefault(); el.disabled = true; message("");
      try { await fn(); } catch (error) { message(error.message, true); }
      finally { el.disabled = false; }
    });
  }
  async function refreshUsage() {
    try {
      C.account = await api("account");
      C.accountError = ""; usageError = "";
    } catch {
      usageError = "Usage could not be refreshed. Showing the last known totals.";
    }
    // Refresh only the summary: keep the saved preview and any new form edits.
    const card = app.querySelector(".sc-start-account");
    if (card) { card.outerHTML = accountCard(); bindUsageRefresh(); }
  }
  function bindUsageRefresh() { on("#sc-start-refresh-usage", refreshUsage); }
  function accountCard() {
    const a = C.account, connected = C.connected && !C.accountError, orders = state.goal === "orders";
    // On the WooCommerce path the tracked-order allowance comes first; order QR codes never use dynamic QR slots.
    const usage = [["Dynamic QR codes", `${count(a.usage?.qrCount)} / ${count(a.limits?.maxQrCodes)}`], ["Scans this month", `${count(a.usage?.monthlyScans)} / ${count(a.limits?.maxScansPerMonth)}`], ...(a.commerce ? [["Tracked orders this month", `${count(a.commerce.used)} / ${count(a.commerce.monthlyOrders)}`]] : [])];
    if (orders && a.commerce) usage.unshift(usage.pop());
    const benefits = [["3 dynamic QR codes", "Change destinations after printing."], ["1,000 scans / month", "Understand when and where people scan."], ["500 tracked orders / month", "See how many customers open their order from the QR."]];
    if (orders) benefits.unshift(benefits.pop());
    const slots = orders ? " Order QR codes do not use dynamic QR slots." : "";
    return `<aside class="sc-panel sc-start-account"><p class="sc-start-eyebrow">Your Scanely workspace</p><h2>${connected ? esc(a.planLabel || a.plan) : "Start free. Grow when you’re ready."}</h2><p>${connected ? esc(a.workspaceName || "Personal workspace") : "Connect once. See the same codes and statistics in Scanely and across your sites."}</p>
      ${connected ? `<dl class="sc-start-usage">${usage.map(([label, value]) => `<div><dt>${label}</dt><dd>${value}</dd></div>`).join("")}</dl><p class="sc-note">Allowances are shared with your account and connected sites. Order analytics has its own allowance.${slots}</p><a class="sc-btn" href="${esc(appLink())}" target="_blank" rel="noopener">Open Scanely</a>` : `<ul class="sc-start-benefits">${benefits.map(([label, text]) => `<li><strong>${label}</strong><span>${text}</span></li>`).join("")}</ul><p class="sc-note">Free account. No credit card needed.${slots}</p>`}
      ${C.accountError ? `<p role="alert" class="sc-note">Account status could not be refreshed. ${esc(C.accountError)}</p>` : ""}
      ${usageError ? `<p role="status" class="sc-note">${esc(usageError)}</p>` : ""}
      ${connected ? '<button class="sc-btn" id="sc-start-refresh-usage" type="button">Refresh usage</button>' : ""}
      <hr class="sc-rule"><p class="sc-note">Pro adds daily destination schedules and unlimited tracked WooCommerce orders. Dynamic QR and scan limits still depend on your plan.</p>${connected && a.canUpgrade !== false ? '<button class="sc-btn" type="button" data-upgrade>Explore plans</button>' : ""}</aside>`;
  }
  async function render() {
    const step = Math.min(3, Math.max(1, state.step));
    app.innerHTML = `<div class="sc-top sc-start-top"><div><h1>Get started with Scanely QR</h1><p>Three short steps. Pick up where you left off.</p></div><a class="sc-btn" href="${href("scanely-qr")}">Back to QR codes</a></div>
      <ol class="sc-start-steps" aria-label="Setup progress">${steps.map((label, i) => `<li ${step === i + 1 ? 'aria-current="step"' : ""}><span>${String(i + 1).padStart(2,"0")}</span>${label}</li>`).join("")}</ol>
      <div class="sc-start-layout"><section class="sc-panel sc-start-main" id="sc-start-step" tabindex="-1"></section>${accountCard()}</div>`;
    bindUsageRefresh();
    const body = app.querySelector("#sc-start-step");
    if (step === 1) {
      const linked = C.connected && !C.accountError;
      body.innerHTML = `<p class="sc-start-eyebrow">01 · ${steps[0]}</p><h2>${linked ? "Your Scanely account is connected." : "You can start without an account."}</h2><p>The plugin makes QR codes, print files and WooCommerce order QR codes on its own. A free Scanely account adds dynamic codes: change where a printed code leads and see how often it is scanned.</p><div class="sc-start-example"><div><span>Without an account</span><strong>Create, show and print</strong><p>Static QR codes, print files and WooCommerce order QR codes. Your content and order details stay on your site.</p></div><div><span>With a free account</span><strong>Change and measure</strong><p>Change a printed code’s destination, see scan statistics and count how many customers open their order.</p></div></div>
        <div class="sc-row">${linked ? '<button class="sc-btn primary" id="sc-start-next">Continue with this workspace</button><button class="sc-btn" id="sc-start-connect">Change workspace</button>' : '<button class="sc-btn primary" id="sc-start-connect">Create free account / Connect</button><button class="sc-btn" id="sc-start-next">Continue without an account</button>'}</div><p class="sc-note">${linked ? "Everything below also works without an account." : "You can connect later in Scanely > Settings."}</p>`;
      on("#sc-start-connect", async () => { await progress({ step: 1, dismissed: false }); await connect(); });
      on("#sc-start-next", async () => { await progress({ step: 2, dismissed: false }); await render(); });
    } else if (step === 2) {
      body.innerHTML = `<p class="sc-start-eyebrow">02 · ${steps[1]}</p><h2>Which QR code do you need?</h2><p>You can set up both. Start with one.</p><div class="sc-start-choices" role="group" aria-label="Setup path"><button class="sc-start-choice" id="sc-goal-content" aria-pressed="${state.goal === "content"}"><strong>${C.woo ? "QR code for a page, product or link" : "QR code for a page, PDF or link"}</strong><span>Pick a page, post${C.woo ? ", product" : ""} or PDF from this site, or paste any public link. Then download or print the code.</span></button><button class="sc-start-choice" id="sc-goal-orders" aria-pressed="${state.goal === "orders"}" ${canUseOrders ? "" : "disabled"}><strong>Order QR codes for your customers</strong><span>${C.woo ? "For WooCommerce. Each order gets a code in the email, on the thank-you page or in the package. It opens that order on your store." : "Needs WooCommerce. Activate it to use this."}</span></button></div><div id="sc-start-config"></div><div class="sc-start-back"><button class="sc-btn" id="sc-start-back">Back</button></div>`;
      on("#sc-start-back", async () => { await progress({ step: 1 }); await render(); });
      for (const goal of ["content", "orders"]) on("#sc-goal-" + goal, async () => { await progress({ goal }); await render(); });
      if (state.goal === "orders") await orderConfig(); else contentConfig();
    } else {
      body.innerHTML = `<p class="sc-start-eyebrow">03 · ${steps[2]}</p><h2>${state.completed ? "Your setup is ready." : "Take a look before you share."}</h2><p>${state.goal === "orders" ? "Check your saved settings with an existing order. These previews send no email and do not count toward your analytics allowance." : "This is your saved QR. Scan it with your phone to check the destination, then download or make a print."}</p><div id="sc-start-preview"></div><div class="sc-start-footer"><button class="sc-btn" id="sc-start-back">Back to setup</button><button class="sc-btn primary" id="sc-start-finish">${state.completed ? "Open " + (state.goal === "orders" ? "WooCommerce" : "QR library") : "Finish setup"}</button></div>`;
      on("#sc-start-back", async () => { await progress({ step: 2 }); await render(); });
      if (state.goal === "orders") await orderPreview(); else await contentPreview();
      on("#sc-start-finish", async () => {
        await api("onboarding_complete");
        location.assign(href(state.goal === "orders" ? "scanely-qr-commerce" : "scanely-qr"));
      });
    }
  }
  function contentConfig() {
    const box = app.querySelector("#sc-start-config");
    if (qr && !qr.pending && !qr.error) {
      box.innerHTML = `<div class="sc-start-saved"><span class="sc-tag green">Saved QR</span><h3>${esc(qr.name)}</h3><p class="sc-start-url">${esc(qr.url)}</p><div class="sc-row"><button class="sc-btn primary" id="sc-start-review">Preview this QR</button><a class="sc-btn" href="${href("scanely-qr-create", qr.id)}">Edit in QR editor</a></div></div>`;
      on("#sc-start-review", async () => { await progress({ step: 3 }); await render(); });
      return;
    }
    let sourceId = Number(qr?.sourceId || 0);
    box.innerHTML = `<form id="sc-start-qr" class="sc-fields">${field("Name", "name", qr?.name || "My first QR", "text", 'required maxlength="255"')}${select("Content source", "source", sourceOptions(C.woo), qr?.source || "url")}<div class="sc-source" id="sc-start-source"></div>${field("Destination URL", "url", qr?.url || C.settings.site, "url", 'required placeholder="https://yourstore.com/menu"')}${select("QR type", "mode", [["static","Static · fixed destination, no account"], ...(C.connected ? [["dynamic","Dynamic · change it later, see scans"]] : [])], qr?.mode || (C.connected ? "dynamic" : "static"))}<p class="sc-note" id="sc-start-mode"></p><button class="sc-btn primary" type="submit">${qr ? "Retry saving this QR" : "Create QR & preview"}</button><p class="sc-note">Pick a page, post or product from this site, choose a PDF from the Media Library, or paste any public link. The <a href="${href("scanely-qr-create")}">full QR editor</a> adds colors, sizes and schedules.</p></form>`;
    const form = box.querySelector("form"), mode = form.elements.mode, source = form.elements.source, url = form.elements.url, name = form.elements.name;
    const updateNote = () => box.querySelector("#sc-start-mode").textContent = mode.value === "dynamic" ? "Uses one of your account’s dynamic QR codes. You can change the destination later without reprinting." + (C.account?.plan === "free" ? " On the Free plan each scan shows a Scanely screen for about one second before your page opens." : "") : "No account needed. The destination is fixed in the printed code and scans are not counted.";
    mode.addEventListener("change", updateNote); updateNote();
    // The same picker as the QR editor. For a page, post, product or PDF, WordPress resolves the destination.
    const pickSource = () => {
      url.readOnly = source.value !== "url";
      url.placeholder = source.value === "url" ? "https://yourstore.com/menu" : "Filled in when you pick content above";
      sourcePicker({ container: box.querySelector("#sc-start-source"), source: source.value, api, autoList: !sourceId, onError: error => message(error.message, true), onSelect: picked => {
        sourceId = picked.id; url.value = picked.url;
        if (!name.value || name.value === "My first QR") name.value = picked.title;
      } });
    };
    source.addEventListener("change", () => { sourceId = 0; url.value = source.value === "url" ? C.settings.site : ""; pickSource(); });
    pickSource();
    form.onsubmit = async event => {
      event.preventDefault(); const button = form.querySelector("button[type=submit]"); button.disabled = true; message("");
      try {
        if (source.value !== "url" && !sourceId) throw new Error("Choose content from the list first.");
        const result = await api("onboarding_qr", { ...Object.fromEntries(new FormData(form)), sourceId, size: C.settings.size, fg: C.settings.fg, bg: C.settings.bg, isActive: true });
        qr = result.record; state = C.onboarding = result.onboarding;
        if (!result.saved) { await render(); throw new Error(result.message); }
        await render();
        if (qr.mode === "dynamic") await refreshUsage();
      } catch (error) { message(error.message, true); } finally { button.disabled = false; }
    };
  }
  async function orderConfig() {
    commerce = await api("commerce_data"); const s = commerce.settings;
    // A store that never saved this setup and shows the code nowhere starts with the two free placements on.
    const fresh = !state.orderConfigured && !s.email && !s.thankYou && !s.orderPage;
    let host = C.settings.site || "";
    try { host = new URL(C.settings.site).host; } catch { /* keep the raw site setting */ }
    const box = app.querySelector("#sc-start-config");
    box.innerHTML = `<form id="sc-start-orders"><p>Every order gets its own QR code. It opens a page that this plugin serves on your store, at your own domain, so there is nothing to create or design. Registered customers sign in; guests confirm the email they used at checkout. There they see their items and order status, can buy again, review products and find help.</p><div class="sc-start-example"><div><span>On the package or in the email</span><strong>The customer scans the QR</strong><p>Each order has its own signed link. Nobody else can open it.</p></div><div><span>On your store</span><strong>${esc(host)} · Order #1042</strong><p>Items, status, Buy again, product reviews and help, in your store’s name. You can open any order’s page yourself from the preview step.</p></div></div><h3>Where customers see the QR</h3><div class="sc-settings-list">${setting({ name: "email", title: "Customer emails", description: "Add the QR below the order summary in the order emails WooCommerce sends after purchase. Choose the email types in Scanely > WooCommerce.", checked: s.email, disabled: !commerce.gd })}${setting({ name: "thankYou", title: "Order confirmation", description: "Show it on the thank-you page after checkout.", checked: fresh || s.thankYou })}${setting({ name: "orderPage", title: "My account", description: "Include it in the customer’s order details.", checked: fresh || s.orderPage })}</div><p class="sc-note">Email types and appearance are in <a href="${href("scanely-qr-commerce")}">WooCommerce settings</a>.${commerce.gd ? "" : " Your hosting needs PHP GD for email QR images."}</p><details class="sc-advanced" ${s.analytics && C.native ? "open" : ""}><summary>Advanced: count order visits</summary><div class="sc-settings-list">${setting({ name: "analytics", title: "Count order visits in Scanely", description: "Counts how many customers opened their order from the QR (email, thank-you page or package insert) after they agree to analytics.", checked: s.analytics && C.native, disabled: !C.native || !!C.accountError })}</div><p class="sc-note">${C.native ? "Your plan’s tracked-order allowance is shown alongside. Printing and the order page keep working when that allowance is full." : "Needs a Scanely account. Free counts visits for 500 new orders per month. You can turn this on later."}</p></details><p class="sc-note">Saving applies these switches to your store. Opening a preview sends no email.</p><button type="submit" class="sc-btn primary">Save setup & preview</button></form>`;
    box.querySelector("form").onsubmit = async event => {
      event.preventDefault(); const form = event.target, button = form.querySelector("button[type=submit]"); button.disabled = true; message("");
      try {
        const data = {};
        form.querySelectorAll("input[type=checkbox]").forEach(input => { if (!input.disabled) data[input.name] = input.checked; });
        state = C.onboarding = await api("onboarding_orders", data);
        // Carry the saved switches into an existing Commerce draft, keeping its other edits.
        try {
          const key = "scanely-commerce-draft:" + C.userId;
          const draft = JSON.parse(sessionStorage.getItem(key) || "null");
          if (draft?.settings) { draft.settings = { ...draft.settings, ...data }; sessionStorage.setItem(key, JSON.stringify(draft)); }
        } catch { /* Stored Commerce drafts are optional. */ }
        await render();
      } catch (error) { message(error.message, true); } finally { button.disabled = false; }
    };
  }
  async function contentPreview() {
    const box = app.querySelector("#sc-start-preview");
    if (!qr || qr.pending || qr.error) {
      box.innerHTML = '<p>Your QR needs to be saved first. Go back to setup to create or recover it.</p>';
      app.querySelector("#sc-start-finish").disabled = true; return;
    }
    box.innerHTML = `<div class="sc-start-qr-preview"><div id="sc-start-pattern"></div><div><span class="sc-tag ${qr.mode === "dynamic" ? "green" : ""}">${qr.mode === "dynamic" ? "Dynamic QR" : "Static QR"}</span><h3>${esc(qr.name)}</h3><p class="sc-start-url">${esc(qr.url)}</p><p class="sc-note">${qr.mode === "dynamic" ? "Encodes your saved Scanely short link." : "Encodes the destination directly. Reprint if you change it."}</p></div></div><div class="sc-row"><button class="sc-btn" id="sc-start-png">Download PNG</button><button class="sc-btn" id="sc-start-svg">Download SVG</button><a class="sc-btn" href="${href("scanely-qr-print", qr.id)}">Make a print</a></div><p class="sc-note">Keep the white margin around the code. Test your printed size on the material you’ll use.</p>`;
    box.querySelector("#sc-start-pattern").innerHTML = await T.svg(qr);
    on("#sc-start-png", async () => T.download(await T.png(qr), T.filename(qr.name) + ".png"));
    on("#sc-start-svg", async () => T.download(new Blob([await T.svg(qr)], { type: "image/svg+xml" }), T.filename(qr.name) + ".svg"));
  }
  async function orderPreview() {
    const box = app.querySelector("#sc-start-preview");
    commerce = await api("commerce_data"); const orders = await api("commerce_orders");
    const s = commerce.settings;
    box.innerHTML = `<div class="sc-start-saved"><strong>Saved placements</strong><p>${[s.email && "Customer emails", s.thankYou && "Order confirmation", s.orderPage && "My account", "Package printing"].filter(Boolean).join(" · ")}</p><p class="sc-note">Counting order visits is ${s.analytics ? "on" : "off"}. You can adjust everything in Scanely > WooCommerce.</p></div><div class="sc-start-print-note"><strong>Printing for packages</strong><p>Open an order and use Print Scanely QR, or go to Scanely > Bulk export > WooCommerce orders for up to 100 at once. Choose a 4 × 6 in insert or US Letter/A4 labels.</p></div>${orders.length ? `${select("Preview with an existing order", "order", [["", "Choose an order"], ...orders.map(o => [o.id, "#" + o.number + " · " + o.status])], "")}<div class="sc-row" id="sc-start-preview-links"></div><p class="sc-note">Previews open in a new tab. “What the customer sees” is the real order page on your store; as an administrator you skip the sign-in or email step. The print studio only prepares analytics after an explicit print or download.</p>` : '<p>No orders yet. Your settings are saved. Preview from Scanely → WooCommerce after your first order arrives.</p>'}`;
    const picker = box.querySelector("select");
    if (!picker) return;
    let request = 0;
    picker.onchange = async () => {
      const current = ++request, id = picker.value, links = box.querySelector("#sc-start-preview-links"); links.innerHTML = "";
      if (!id) return;
      try {
        const result = await api("commerce_preview", { id, emailType: s.emailTypes[0] || "customer_processing_order" });
        if (current !== request) return;
        links.innerHTML = [[result.customer, "What the customer sees"], [result.print, "Package insert / labels"], ...(s.email ? [[result.email,"Customer email"]] : []), ...(s.thankYou ? [[result.thankYou,"Order confirmation"]] : []), ...(s.orderPage ? [[result.orderPage,"My account"]] : [])].map(([url,label]) => `<a class="sc-btn" href="${esc(url)}" target="_blank" rel="noopener">${label}</a>`).join("");
      } catch (error) { if (current === request) message(error.message, true); }
    };
  }
  await render();
};
