/** Shared form controls for every Scanely admin screen. */
window.ScanelyAdminUI = (() => {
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
  const field = (label, name, value = "", type = "text", extra = "") =>
    `<label class="sc-field"><span>${esc(label)}</span><input type="${esc(type)}" name="${esc(name)}" value="${esc(value)}" ${extra}></label>`;
  const select = (label, name, options, value, extra = "") =>
    `<label class="sc-field"><span>${esc(label)}</span><select name="${esc(name)}" ${extra}>${options.map(([v, text]) => `<option value="${esc(v)}" ${String(v) === String(value) ? "selected" : ""}>${esc(text)}</option>`).join("")}</select></label>`;
  const setting = ({
    name,
    title,
    description = "",
    checked = false,
    disabled = false,
    controls = "",
    id = "sc-setting-" + name,
  }) =>
    `<label class="sc-setting" ${disabled ? 'data-disabled="true"' : ""}><span class="sc-setting-copy"><span class="sc-setting-title" id="${esc(id)}-label">${esc(title)}</span>${description ? `<span class="sc-setting-description" id="${esc(id)}-description">${esc(description)}</span>` : ""}</span><input class="sc-switch" id="${esc(id)}" type="checkbox" role="switch" name="${esc(name)}" aria-labelledby="${esc(id)}-label" ${description ? `aria-describedby="${esc(id)}-description"` : ""} ${controls ? `aria-controls="${esc(controls)}"` : ""} ${checked ? "checked" : ""} ${disabled ? "disabled" : ""}></label>`;
  // Content sources shared by the QR editor and Get started. Products appear only while WooCommerce is active.
  const sourceOptions = (woo) => [
    ["url", "Link"],
    ["page", "WordPress page"],
    ["post", "WordPress post"],
    ...(woo ? [["product", "WooCommerce product"]] : []),
    ["media", "File / PDF"],
  ];
  // Renders the picker for one content source into container: a search over published pages, posts or products
  // (six at a time, listed right away when autoList is set), or the Media Library dialog for a PDF. onSelect gets
  // { id, url, title }; for a PDF the URL comes back from the server, which checks that the file is public.
  const sourcePicker = ({
    container,
    source,
    api,
    onSelect,
    onError,
    autoList = true,
  }) => {
    container.innerHTML = "";
    if (source === "url") return;
    if (source === "media") {
      container.innerHTML =
        '<button type="button" class="sc-btn" data-media>Choose PDF from Media Library</button><p class="sc-note">The PDF stays on your WordPress hosting. Anyone with its URL must be able to open it.</p>';
      container.querySelector("[data-media]").onclick = () => {
        const frame = wp.media({
          title: "Choose a public PDF",
          library: { type: "application/pdf" },
          button: { text: "Use this PDF" },
          multiple: false,
        });
        frame.on("select", async () => {
          try {
            const item = frame.state().get("selection").first().toJSON();
            const validated = await api("source", {
              source: "media",
              sourceId: item.id,
            });
            onSelect({ id: item.id, url: validated.url, title: item.title });
          } catch (error) {
            onError(error);
          }
        });
        frame.open();
      };
      return;
    }
    const plural =
      { page: "pages", post: "posts", product: "products" }[source] || source;
    container.innerHTML = `<div class="sc-search"><input data-search aria-label="Search content" placeholder="Search published ${esc(plural)}"><button type="button" class="sc-btn" data-find>Find</button></div><div class="sc-source-results" aria-live="polite"></div>`;
    const input = container.querySelector("[data-search]");
    const results = container.querySelector(".sc-source-results");
    // Six rows at a time: the picker sits inside a form, so searching replaces scrolling through a long list.
    const limit = 6;
    let page = 1;
    let request = 0;
    let timer;
    const find = async (next = 1) => {
      const current = ++request;
      page = next;
      if (!results.innerHTML)
        results.innerHTML = '<p class="sc-note">Loading…</p>';
      results.setAttribute("aria-busy", "true");
      try {
        const r = await api("content", {
          type: source,
          search: input.value,
          page,
          limit,
        });
        if (current !== request) return;
        const shown = r.items.length;
        const from = (page - 1) * limit + 1;
        results.innerHTML =
          r.items
            .map(
              (p) =>
                `<button type="button" class="sc-result" data-content="${p.id}">${esc(p.title)} <small>· #${p.id}</small></button>`,
            )
            .join("") +
          (shown
            ? r.total > shown
              ? `<div class="sc-source-more"><span class="sc-note">Showing ${from} to ${from + shown - 1} of ${r.total}. Search to narrow the list.</span><span>${page > 1 ? '<button type="button" class="sc-btn" data-prev>Previous</button>' : ""}${r.pages > page ? '<button type="button" class="sc-btn" data-more>Next</button>' : ""}</span></div>`
              : ""
            : '<p class="sc-note">No published content matches.</p>');
        results.querySelectorAll("[data-content]").forEach((button) => {
          button.onclick = () => {
            const p = r.items.find(
              (item) => item.id === Number(button.dataset.content),
            );
            results.innerHTML = `<p class="sc-note">Selected: ${esc(p.title)}</p>`;
            onSelect({ id: p.id, url: p.url, title: p.title });
          };
        });
        const more = results.querySelector("[data-more]");
        if (more) more.onclick = () => find(page + 1);
        const prev = results.querySelector("[data-prev]");
        if (prev) prev.onclick = () => find(page - 1);
      } catch (error) {
        if (current !== request) return;
        results.innerHTML = "";
        onError(error);
      } finally {
        if (current === request) results.removeAttribute("aria-busy");
      }
    };
    container.querySelector("[data-find]").onclick = () => find();
    input.oninput = () => {
      clearTimeout(timer);
      timer = setTimeout(() => find(), 300);
    };
    input.onkeydown = (event) => {
      if (event.key === "Enter") {
        event.preventDefault();
        clearTimeout(timer);
        find();
      }
    };
    if (autoList) find();
  };
  return { field, select, setting, sourceOptions, sourcePicker };
})();
