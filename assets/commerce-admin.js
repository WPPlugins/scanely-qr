window.ScanelyCommerceAdmin = async ({ C, app, api, message }) => {
  if (!C.woo) {
    app.innerHTML =
      '<section class="sc-panel"><h1>WooCommerce</h1><p>Activate WooCommerce to add QR codes to order documents.</p></section>';
    return;
  }
  const esc = (value) =>
    String(value ?? "").replace(
      /[&<>"']/g,
      (char) =>
        ({
          "&": "&amp;",
          "<": "&lt;",
          ">": "&gt;",
          '"': "&quot;",
          "'": "&#39;",
        })[char],
    );
  const data = await api("commerce_data");
  const draftKey = "scanely-commerce-draft:" + C.userId;
  let s = data.settings,
    report = null;
  try {
    const draft = JSON.parse(sessionStorage.getItem(draftKey) || "null");
    if (draft && Date.now() - draft.at < 7200000) {
      s = { ...s, ...draft.settings };
      message("Your unsaved WooCommerce settings have been restored.");
    }
  } catch {}
  const { field, select: selectField, setting } = window.ScanelyAdminUI;
  const placement = (key, title, description, disabled = false) =>
    setting({
      name: key,
      title,
      description,
      checked: s[key],
      disabled,
      controls: key === "email" ? "sc-commerce-email-types" : "",
    });
  const appUrl = C.account.connectionId
    ? C.appUrl +
      "/connect/wordpress/open?wp_site=" +
      encodeURIComponent(C.account.connectionId) +
      "&wp_view=commerce"
    : C.appUrl + "/dashboard/commerce";
  app.innerHTML = `<div class="sc-top"><div><h1>WooCommerce</h1><p>Order QR codes: where customers see them, what they can do after scanning, and printing for packages.</p></div></div>
    <section class="sc-connect-banner"><div><strong>${C.connected ? esc(C.account.planLabel || C.account.plan) + " · " + esc(C.account.workspaceName || "Personal workspace") : "Order QR codes work without an account"}</strong><p>${C.native ? "Order QR codes do not use your dynamic QR codes. Counting order visits is under Advanced below." : "A free Scanely account can count how many customers open their order: 500 new orders per month. Pro counts unlimited orders."}</p></div><div class="sc-row">${C.native ? `<a class="sc-btn" href="${esc(appUrl)}" target="_blank" rel="noopener">Open order visit report</a>${C.account.canUpgrade !== false ? '<button class="sc-btn" data-upgrade>View plans</button>' : ""}` : '<button class="sc-btn primary" data-connect>Create free account / Connect</button>'}</div></section>
    <div class="sc-grid"><section class="sc-panel"><form id="sc-commerce-form"><h2>Where customers see the QR</h2><p class="sc-note">Add a private order link to the places your customers already use.</p>
    <div class="sc-settings-list"><div class="sc-setting-group">
    ${placement("email", "Customer emails", "Include a QR code below the order summary.")}
    <div class="sc-commerce-email-types" id="sc-commerce-email-types" role="group" aria-labelledby="sc-commerce-email-types-label" ${s.email ? "" : "hidden"}><p id="sc-commerce-email-types-label">Add to these emails</p><div class="sc-commerce-email-options">${[
      ["customer_processing_order", "Processing order"],
      ["customer_completed_order", "Completed order"],
      ["customer_invoice", "Order details / invoice"],
      ["customer_on_hold_order", "On-hold order"],
    ]
      .map(
        ([id, label]) =>
          `<label class="sc-check"><input type="checkbox" name="emailTypes" value="${id}" ${(s.emailTypes || []).includes(id) ? "checked" : ""}>${label}</label>`,
      )
      .join("")}</div></div></div>
    ${placement("thankYou", "Order confirmation", "On the thank-you page after checkout.")}
    ${placement("orderPage", "My account", "In the customer’s order details.")}
    </div><p class="sc-note">Customers sign in or verify their checkout email to view the order.</p>
    <hr class="sc-rule"><h2>Inside the package</h2><p>Print a QR from any order, or select up to 100 orders in WooCommerce and choose <strong>Print Scanely QR / package inserts</strong>.</p><p class="sc-note">4 × 6 in inserts, US Letter and A4 label sheets. Download PDF or print directly. No invoice plugin required.</p><a class="sc-btn" href="${esc(data.ordersUrl)}">Open WooCommerce orders</a>
    <hr class="sc-rule"><h2>After the customer scans</h2>
    <div class="sc-settings-list">
    ${placement("buyAgain", "Buy again", "Add available items to the existing cart at current prices.")}
    ${placement("reviews", "Product reviews", "Open the product’s WooCommerce review form.")}
    <div class="sc-setting-group">${placement("productHelp", "Product help", "Show instructions or support links for purchased products.")}
    <div class="sc-setting-details">${field("Default help URL (optional)", "helpUrl", s.helpUrl, "url", 'placeholder="https://yourstore.com/help"')}<p class="sc-note">Set a product-specific link in Product data → General → Scanely product help URL. Otherwise, customers see this default page or the product details.</p></div></div></div>
    <p class="sc-note">Buy again and review links are available for completed orders by default. Reordering respects stock, refunded quantities and existing cart items. Customers review their cart before checkout.</p>
    <hr class="sc-rule"><h2>Appearance</h2><div class="sc-fields">${field("Caption", "caption", s.caption, "text", 'maxlength="100"')}${selectField(
      "QR image size",
      "sizeMm",
      [25, 32, 40].map((n) => [n, `${n} mm · ${(n / 25.4).toFixed(2)} in`]),
      s.sizeMm,
    )}</div><p class="sc-note">Black on white with a four-module quiet zone. Image size applies to email and invoice PDFs. Email includes a clickable link too.</p>
    ${!data.gd ? '<p role="alert">PHP GD is unavailable. Enable it before adding QR images to email or PDF.</p>' : ""}
    <hr class="sc-rule"><details class="sc-advanced" ${s.analytics ? "open" : ""}><summary><strong>Advanced: count order visits</strong></summary><div class="sc-settings-list">${placement("analytics", "Count order visits in Scanely", "Counts how many customers opened their order from the QR, after they agree to analytics.", !C.native)}</div><p class="sc-note">${C.native ? "" : "Needs a Scanely account. "}Sends an opaque order reference and optional QR-visit events. Customer names, email addresses, order contents, access links and payment details stay in WooCommerce. Customers choose whether to share a visit.</p><p class="sc-note">An order counts once when its first enabled document is added to analytics. The shared monthly allowance resets on the first day of the month, UTC. Documents and order access work even when the allowance is full.</p></details>
    <hr class="sc-rule"><details><summary><strong>Optional PDF invoice integration</strong></summary><p class="sc-note">Add the same private order access to documents made by PDF Invoices & Packing Slips for WooCommerce by WP Overnight.</p><p><span class="sc-tag ${data.integration ? "green" : ""}">${data.integration ? "WP Overnight detected" : "WP Overnight not installed"}</span></p><div class="sc-settings-list">${placement("invoice", "PDF invoices", "Add the order QR to WP Overnight invoices.", !data.integration)}${placement("packingSlip", "PDF packing slips", "Add the order QR to WP Overnight packing slips.", !data.integration)}</div>${!data.integration ? '<p class="sc-note">Install WP Overnight to enable these two placements. All native WooCommerce features above work independently.</p>' : ""}</details><hr class="sc-rule">
    <button class="sc-btn primary" type="submit">Save WooCommerce settings</button></form></section>
    <aside><section class="sc-panel"><h2>Preview & print</h2><p class="sc-note">Save settings first, then choose a recent order. Previews send no email and do not enroll an order in analytics. Print or download prepares the order for analytics when enabled.</p><label class="sc-field"><span>Order</span><select id="sc-commerce-order"><option value="">Choose an order</option></select></label><label class="sc-field"><span>Email preview</span><select id="sc-commerce-email-type"><option value="customer_processing_order">Processing order</option><option value="customer_completed_order">Completed order</option><option value="customer_invoice">Order details / invoice</option><option value="customer_on_hold_order">On-hold order</option></select></label><div id="sc-commerce-preview" class="sc-row"></div><details><summary>Replace a compromised order link</summary><p class="sc-note">Invalidates every previously printed QR and verified guest session for the selected order. Reprint its documents afterwards.</p><button type="button" class="sc-btn" id="sc-commerce-revoke">Replace order links</button></details><p class="sc-note">Administrator previews are excluded from visit analytics.</p></section><section class="sc-panel"><h2>Order visits</h2><div id="sc-commerce-usage"></div><div id="sc-commerce-report"></div><div class="sc-row"><button type="button" class="sc-btn" id="sc-commerce-refresh">Refresh report</button><button type="button" class="sc-btn" id="sc-commerce-sync">Sync pending orders</button></div><p id="sc-commerce-queue" class="sc-note"></p></section></aside></div>`;
  const form = document.getElementById("sc-commerce-form");
  const emailSwitch = form.elements.namedItem("email");
  const emailTypes = document.getElementById("sc-commerce-email-types");
  emailSwitch.addEventListener("change", () => {
    emailTypes.hidden = !emailSwitch.checked;
  });
  const read = () => {
    const f = new FormData(form);
    return {
      ...Object.fromEntries(
        [
          "invoice",
          "packingSlip",
          "email",
          "orderPage",
          "thankYou",
          "analytics",
          "buyAgain",
          "reviews",
          "productHelp",
        ].map((k) => [k, !!f.get(k)]),
      ),
      caption: f.get("caption"),
      helpUrl: f.get("helpUrl"),
      sizeMm: Number(f.get("sizeMm")),
      emailTypes: f.getAll("emailTypes"),
    };
  };
  form.addEventListener("input", () => {
    try {
      sessionStorage.setItem(
        draftKey,
        JSON.stringify({ at: Date.now(), settings: read() }),
      );
    } catch {}
  });
  form.addEventListener("submit", async (event) => {
    event.preventDefault();
    const button = form.querySelector("[type=submit]");
    button.disabled = true;
    try {
      await api("commerce_save", read());
      sessionStorage.removeItem(draftKey);
      message(
        "WooCommerce settings saved. Preview a document before using it with customers.",
      );
    } catch (e) {
      message(e.message, true);
    } finally {
      button.disabled = false;
    }
  });
  function usage(u) {
    document.getElementById("sc-commerce-usage").innerHTML = u
      ? `<div class="sc-stat">${Number(u.used).toLocaleString()} / ${u.monthlyOrders === -1 ? "Unlimited" : Number(u.monthlyOrders).toLocaleString()}</div><p class="sc-note">New tracked orders · ${esc(u.month)} (UTC)<br>${Number(u.retentionDays)} days of detailed events.</p>${u.monthlyOrders > 0 && u.used >= u.monthlyOrders * 0.8 ? `<p>${u.used >= u.monthlyOrders ? "Allowance reached. Additional orders wait for an upgrade or the next month." : "You’re approaching your monthly allowance."} Order access keeps working.</p>` : ""}`
      : '<p class="sc-note">Connect your account to see the shared order allowance.</p>';
  }
  function queue(q) {
    // With nothing queued there are no states, so the line starts with the visit count instead of a stray separator.
    document.getElementById("sc-commerce-queue").textContent =
      [
        ...(q.states || []).map((row) => `${row.total} ${row.state}`),
        `${q.pendingEvents} queued visits`,
      ].join(" · ") +
      (q.lastSync
        ? ` · Last sync ${new Date(q.lastSync).toLocaleString()}`
        : "") +
      (q.error ? " · " + q.error : "") +
      ". Sync runs in the background through WordPress cron.";
  }
  usage(C.account.commerce || data.queue.usage);
  queue(data.queue);
  async function refresh() {
    if (!C.native) return;
    report = await api("commerce_report");
    usage(report.usage);
    document.getElementById("sc-commerce-report").innerHTML =
      `<hr class="sc-rule"><div class="sc-stat">${Number(report.scans).toLocaleString()}</div><p class="sc-note">Verified, consented QR visits in the last ${Number(report.windowDays)} days, across ${Number(report.scannedOrders)} orders. Document previews and image loads are excluded.</p>`;
    queue((await api("commerce_data")).queue);
  }
  document
    .getElementById("sc-commerce-refresh")
    .addEventListener("click", async () => {
      try {
        await refresh();
      } catch (e) {
        message(e.message, true);
      }
    });
  document
    .getElementById("sc-commerce-sync")
    .addEventListener("click", async (event) => {
      event.target.disabled = true;
      try {
        const r = await api("commerce_sync");
        if (r.error) throw new Error(r.error);
        await refresh();
        message(
          `${r.synced} orders processed. Large queues continue in the background.`,
        );
      } catch (e) {
        message(e.message, true);
      } finally {
        event.target.disabled = false;
      }
    });
  const select = document.getElementById("sc-commerce-order");
  try {
    const orders = await api("commerce_orders");
    select.innerHTML += orders
      .map(
        (o) =>
          `<option value="${Number(o.id)}">#${esc(o.number)} · ${esc(o.status)}</option>`,
      )
      .join("");
  } catch (e) {
    message(e.message, true);
  }
  select.addEventListener("change", async () => {
    const target = document.getElementById("sc-commerce-preview");
    target.innerHTML = "";
    if (!select.value) return;
    try {
      const urls = await api("commerce_preview", {
        id: Number(select.value),
        emailType: document.getElementById("sc-commerce-email-type").value,
      });
      if (Number(select.value) !== urls.orderId) return;
      target.innerHTML = `<a class="sc-btn primary" target="_blank" rel="noopener" href="${esc(urls.print)}">Print order QR</a><a class="sc-btn" target="_blank" rel="noopener" href="${esc(urls.email)}">Email preview</a><a class="sc-btn" target="_blank" rel="noopener" href="${esc(urls.thankYou)}">Order confirmation</a><a class="sc-btn" target="_blank" rel="noopener" href="${esc(urls.orderPage)}">My account</a><a class="sc-btn" target="_blank" rel="noopener" href="${esc(urls.customer)}">What the customer sees</a>${data.integration ? `<a class="sc-btn" target="_blank" rel="noopener" href="${esc(urls.invoice)}">Invoice PDF</a><a class="sc-btn" target="_blank" rel="noopener" href="${esc(urls.packingSlip)}">Packing slip PDF</a>` : ""}`;
    } catch (e) {
      message(e.message, true);
    }
  });
  document
    .getElementById("sc-commerce-email-type")
    .addEventListener("change", () =>
      select.dispatchEvent(new Event("change")),
    );
  document
    .getElementById("sc-commerce-revoke")
    .addEventListener("click", async (event) => {
      if (!select.value) {
        message("Choose an order first.", true);
        return;
      }
      if (
        !confirm(
          "Replace all order links for #" +
            select.value +
            "? Previously printed QR codes will stop working.",
        )
      )
        return;
      event.target.disabled = true;
      try {
        await api("commerce_revoke", { id: Number(select.value) });
        select.dispatchEvent(new Event("change"));
        message("Order links replaced. Reprint this order’s documents.");
      } catch (e) {
        message(e.message, true);
      } finally {
        event.target.disabled = false;
      }
    });
  if (C.native) {
    try {
      await refresh();
    } catch (e) {
      message("Settings are available. " + e.message, true);
    }
  }
};
