(function (wp) {
  const h = wp.element.createElement,
    { useState, useEffect, useRef } = wp.element,
    { __ } = wp.i18n;
  async function lookup(data) {
    const r = await fetch(ScanelyBlock.ajax, {
      method: "POST",
      credentials: "same-origin",
      body: new URLSearchParams({
        action: "scanely_qr_lookup",
        nonce: ScanelyBlock.nonce,
        ...data,
      }),
    });
    const j = await r.json();
    if (!j.success)
      throw new Error(j.data?.message || "Could not load content.");
    return j.data;
  }
  wp.blocks.registerBlockType("scanely/qr", {
    edit({ attributes: a, setAttributes: set }) {
      const ref = useRef(),
        [error, setError] = useState(""),
        [search, setSearch] = useState(""),
        [results, setResults] = useState([]),
        [savedUrl, setSavedUrl] = useState("");
      const permalink = wp.data.useSelect(
        (select) => select("core/editor")?.getPermalink?.() || "",
        [],
      );
      const url =
        a.source === "current"
          ? permalink
          : a.source === "saved"
            ? savedUrl
            : a.url;
      useEffect(() => {
        let active = true;
        if (a.source === "saved" && a.id)
          lookup({ id: a.id })
            .then((r) => {
              if (active) {
                setSavedUrl(r.url);
                setError("");
              }
            })
            .catch((e) => {
              if (active) setError(e.message);
            });
        return () => {
          active = false;
        };
      }, [a.source, a.id]);
      useEffect(() => {
        let active = true;
        setError("");
        if (!url) {
          setError(
            a.source === "current"
              ? "Save this post to preview its permalink."
              : "Choose a destination.",
          );
          return;
        }
        const c = document.createElement("canvas");
        ScanelyQR.QRCode.toCanvas(c, url, {
          width: a.size,
          margin: 4,
          errorCorrectionLevel: "M",
          color: { dark: a.fg, light: a.bg },
        })
          .then(() => {
            if (active && ref.current) {
              ref.current.replaceChildren(c);
              c.style.maxWidth = "100%";
              c.style.height = "auto";
            }
          })
          .catch((e) => {
            if (active) setError(e.message);
          });
        return () => {
          active = false;
        };
      }, [url, a.size, a.fg, a.bg]);
      const sourceOptions = [
        ["current", "Current page / post"],
        ["url", "Link"],
        ["page", "WordPress page"],
        ["post", "WordPress post"],
        ["product", "WooCommerce product"],
        ["media", "File / PDF"],
        ["saved", "Saved Scanely QR"],
      ].map(([value, label]) => ({ value, label }));
      const controls = [
        h(wp.components.SelectControl, {
          label: __("Content source", "scanely-qr"),
          value: a.source,
          options: sourceOptions,
          onChange: (source) => {
            set({ source, id: 0, sourceId: 0, url: "" });
            setSavedUrl("");
            setResults([]);
          },
        }),
      ];
      if (a.source === "url")
        controls.push(
          h(wp.components.TextControl, {
            label: __("Destination URL", "scanely-qr"),
            type: "url",
            value: a.url,
            onChange: (url) => set({ url }),
          }),
        );
      if (["page", "post", "product"].includes(a.source)) {
        controls.push(
          h(wp.components.TextControl, {
            label: __("Search published content", "scanely-qr"),
            value: search,
            onChange: setSearch,
          }),
          h(
            wp.components.Button,
            {
              variant: "secondary",
              onClick: () =>
                lookup({ type: a.source, search })
                  .then((r) => {
                    setResults(r.items);
                    if (!r.items.length)
                      setError("No published content found.");
                  })
                  .catch((e) => setError(e.message)),
            },
            __("Find content", "scanely-qr"),
          ),
        );
        results.forEach((r) =>
          controls.push(
            h(
              wp.components.Button,
              {
                variant: "link",
                onClick: () => {
                  set({ url: r.url, sourceId: r.id });
                  setResults([]);
                },
              },
              r.title,
            ),
          ),
        );
      }
      if (a.source === "media")
        controls.push(
          h(
            wp.blockEditor.MediaUploadCheck,
            {},
            h(wp.blockEditor.MediaUpload, {
              allowedTypes: ["application/pdf"],
              value: a.sourceId,
              onSelect: (m) => set({ url: m.url, sourceId: m.id }),
              render: ({ open }) =>
                h(
                  wp.components.Button,
                  { variant: "secondary", onClick: open },
                  __("Choose PDF", "scanely-qr"),
                ),
            }),
          ),
        );
      if (a.source === "saved")
        controls.push(
          h(wp.components.TextControl, {
            label: __("Saved QR ID", "scanely-qr"),
            help: __(
              "Find the ID in the shortcode shown when editing a saved code.",
              "scanely-qr",
            ),
            type: "number",
            min: 1,
            value: a.id || "",
            onChange: (id) => set({ id: Math.max(0, Number(id)) }),
          }),
        );
      controls.push(
        h(wp.components.RangeControl, {
          label: __("Display size", "scanely-qr"),
          value: a.size,
          min: 128,
          max: 1024,
          step: 32,
          onChange: (size) => set({ size }),
        }),
        h(wp.components.TextControl, {
          label: __("Caption", "scanely-qr"),
          value: a.text,
          onChange: (text) => set({ text }),
        }),
        h(wp.components.TextControl, {
          label: __("Foreground hex color", "scanely-qr"),
          value: a.fg,
          onChange: (fg) => set({ fg }),
        }),
        h(wp.components.TextControl, {
          label: __("Background hex color", "scanely-qr"),
          value: a.bg,
          onChange: (bg) => set({ bg }),
        }),
      );
      return h(
        "div",
        wp.blockEditor.useBlockProps({
          style: { textAlign: "center", padding: "16px" },
        }),
        h(
          wp.blockEditor.InspectorControls,
          {},
          h(wp.components.PanelBody, { title: "Scanely QR" }, ...controls),
        ),
        error
          ? h(
              wp.components.Notice,
              { status: "info", isDismissible: false },
              error,
            )
          : null,
        h("div", { ref, hidden: !!error }),
        a.text ? h("p", {}, a.text) : null,
      );
    },
    save() {
      return null;
    },
  });
})(window.wp);
