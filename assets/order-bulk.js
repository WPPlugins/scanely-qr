/** Order selection shares the native WooCommerce print and access flow. */
window.ScanelyOrderBulk = async ({ root, api, message }) => {
  const { field, select } = window.ScanelyAdminUI;
  const esc = (value) =>
    String(value ?? "").replace(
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
  const $ = (selector) => root.querySelector(selector);
  const selected = new Map();
  let items = [],
    page = 1,
    pages = 0,
    total = 0,
    busy = false,
    filters = {};
  root.innerHTML = `<section class="sc-panel"><h2>Find orders</h2><p class="sc-note">Prepare QR labels and package inserts for your customers.</p><form id="sc-order-filter"><div class="sc-fields four">${select("Order status", "status", [["", "All statuses"]], "")}${field("Created from", "from", "", "date")}${field("Created through", "to", "", "date")}${field("Order ID (optional)", "orderId", "", "text", 'inputmode="numeric" pattern="[1-9][0-9]*" placeholder="e.g. 1234"')}</div><button class="sc-btn primary" type="submit">Find orders</button><p id="sc-order-timezone" class="sc-note">Dates use your store timezone. Applying filters clears the order selection.</p></form></section>
    <section class="sc-panel"><div class="sc-row spread"><div><h2 id="sc-order-count" aria-live="polite">Choose orders to print</h2><p class="sc-note" id="sc-order-results"></p></div><div class="sc-row"><button class="sc-btn" type="button" id="sc-order-page-select">Select this page</button><button class="sc-btn" type="button" id="sc-order-all">Select all matching</button><button class="sc-btn" type="button" id="sc-order-clear">Clear selection</button></div></div><div id="sc-order-items" class="sc-order-list"></div><div class="sc-row sc-bulk-pagination"><button class="sc-btn" type="button" id="sc-order-prev">Previous</button><button class="sc-btn" type="button" id="sc-order-next">Next</button><span class="sc-note" id="sc-order-page"></span></div><p class="sc-note" id="sc-order-limit"></p></section>
    <section class="sc-panel"><div class="sc-row spread"><div><h2>Print your order QR codes</h2><p class="sc-note">4 × 6 in package inserts or sheets of 10 labels on US Letter / A4.</p></div><button class="sc-btn primary" type="button" id="sc-order-print">Preview &amp; print</button></div><p class="sc-note">Each QR opens the order after the customer signs in or verifies their checkout email. Reprints keep the same link.</p><p class="sc-note">Preview does not use your tracked-order allowance. Printing or downloading prepares orders for analytics when enabled. Free includes 500 new tracked orders per month; Pro includes unlimited tracked WooCommerce orders. Up to 100 orders per print batch on every plan.</p></section>`;
  const form = $("#sc-order-filter");
  function controls() {
    root.setAttribute("aria-busy", String(busy));
    root.querySelectorAll("button, input, select").forEach((el) => {
      el.disabled = busy;
    });
    $("#sc-order-prev").disabled = busy || page <= 1;
    $("#sc-order-next").disabled = busy || page >= pages;
    $("#sc-order-page-select").disabled = busy || !items.length;
    $("#sc-order-all").disabled = busy || !total || total > 100;
    $("#sc-order-clear").disabled = busy || !selected.size;
    $("#sc-order-print").disabled = busy || !selected.size;
    root.querySelectorAll("[data-order]").forEach((el) => {
      el.disabled = busy || (!el.checked && selected.size >= 100);
    });
  }
  function draw() {
    $("#sc-order-count").textContent = `${selected.size} selected`;
    $("#sc-order-results").textContent =
      `${total} matching order${total === 1 ? "" : "s"} · Selection is kept across pages.`;
    $("#sc-order-items").innerHTML =
      items
        .map(
          (order) =>
            `<label class="sc-check sc-order-row"><input type="checkbox" data-order="${Number(order.id)}" aria-label="Select order ${esc(order.number)}" ${selected.has(order.id) ? "checked" : ""}><span class="sc-order-copy"><strong>Order #${esc(order.number)}</strong><small>${esc(order.date)}${String(order.number) !== String(order.id) ? ` · ID ${Number(order.id)}` : ""}</small></span><span class="sc-tag">${esc(order.status)}</span></label>`,
        )
        .join("") ||
      '<p class="sc-note">No orders match these filters. Try another status or date range.</p>';
    root.querySelectorAll("[data-order]").forEach((el) => {
      el.onchange = () => {
        const id = Number(el.dataset.order);
        if (el.checked && selected.size < 100)
          selected.set(
            id,
            items.find((order) => order.id === id),
          );
        else selected.delete(id);
        $("#sc-order-count").textContent = `${selected.size} selected`;
        controls();
      };
    });
    $("#sc-order-page").textContent = pages ? `Page ${page} of ${pages}` : "";
    $("#sc-order-limit").textContent =
      total > 100
        ? "Up to 100 orders per batch. Select individual orders or narrow your filters to use Select all matching."
        : "Up to 100 orders per batch. Products and content have their own separate selection.";
    controls();
  }
  async function run(fn) {
    if (busy) return;
    busy = true;
    controls();
    message("");
    try {
      await fn();
    } catch (error) {
      message(error.message, true);
    } finally {
      busy = false;
      controls();
    }
  }
  async function load(nextPage = 1, nextFilters = filters, reset = false) {
    const result = await api("commerce_bulk_orders", {
      ...nextFilters,
      page: nextPage,
    });
    if (reset) selected.clear();
    filters = nextFilters;
    items = result.items;
    total = result.total;
    pages = result.pages;
    page = nextPage;
    const status = form.elements.namedItem("status");
    status.innerHTML =
      '<option value="">All statuses</option>' +
      Object.entries(result.statuses)
        .map(
          ([value, label]) =>
            `<option value="${esc(value)}">${esc(label)}</option>`,
        )
        .join("");
    status.value = filters.status || "";
    $("#sc-order-timezone").textContent =
      `Dates include both selected days and use your store timezone (${result.timezone}). Applying filters clears the order selection.`;
    draw();
  }
  form.onsubmit = (event) => {
    event.preventDefault();
    const nextFilters = Object.fromEntries(new FormData(form));
    run(() => load(1, nextFilters, true));
  };
  $("#sc-order-prev").onclick = () => run(() => load(page - 1));
  $("#sc-order-next").onclick = () => run(() => load(page + 1));
  $("#sc-order-clear").onclick = () => {
    selected.clear();
    draw();
  };
  $("#sc-order-page-select").onclick = () =>
    run(async () => {
      const next = new Map(selected);
      items.forEach((order) => next.set(order.id, order));
      if (next.size > 100)
        throw new Error(
          "This page would exceed 100 selected orders. Select individual orders or clear your selection first.",
        );
      next.forEach((order, id) => selected.set(id, order));
      draw();
    });
  $("#sc-order-all").onclick = () =>
    run(async () => {
      const next = new Map();
      let result,
        nextPage = 1;
      do {
        result = await api("commerce_bulk_orders", {
          ...filters,
          page: nextPage,
        });
        if (result.total > 100)
          throw new Error(
            "More than 100 orders now match. Narrow your filters and try again; your previous selection is unchanged.",
          );
        result.items.forEach((order) => next.set(order.id, order));
        nextPage++;
      } while (nextPage <= result.pages);
      if (next.size > 100)
        throw new Error("Select no more than 100 orders per batch.");
      selected.clear();
      next.forEach((order, id) => selected.set(id, order));
      draw();
    });
  $("#sc-order-print").onclick = () =>
    run(async () => {
      const result = await api("commerce_bulk_print", {
        ids: [...selected.keys()],
      });
      location.assign(result.url);
    });
  await run(() => load());
};
