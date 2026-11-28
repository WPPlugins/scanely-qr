(() => {
  const c = JSON.parse(
    document.getElementById("scanely-print-config").textContent,
  );
  window.ScanelyConfig = { assets: c.assets };
  const select = document.getElementById("sc-print-format"),
    pages = document.getElementById("sc-print-pages"),
    status = document.getElementById("sc-print-status");
  const style = document.createElement("style");
  document.head.append(style);
  function format() {
    pages.className = select.value;
    style.textContent = `@page { size: ${select.value === "insert" ? "4in 6in" : select.value === "a4" ? "A4" : "letter"}; margin: ${select.value === "insert" ? "0" : "14mm"}; }`;
  }
  select.addEventListener("change", format);
  format();
  async function prepared() {
    try {
      const r = await fetch(c.ajax, {
        method: "POST",
        credentials: "same-origin",
        body: new URLSearchParams({
          action: "scanely_order_print_prepared",
          orders: c.orders,
          _wpnonce: c.nonce,
        }),
      });
      const data = await r.json();
      if (!r.ok || !data.success)
        throw Error(data.data?.message || "Could not prepare analytics.");
      status.textContent =
        "Ready. Enabled order analytics syncs in the background.";
    } catch (e) {
      status.textContent =
        "Your QR works. Analytics could not be prepared: " + e.message;
    }
  }
  document
    .getElementById("sc-print-pdf")
    .addEventListener("click", async (e) => {
      e.target.disabled = true;
      status.textContent = "Preparing your PDF…";
      try {
        await ScanelyTools.printPDF(c.items, {
          paper: select.value,
          sheet: select.value !== "insert",
          subtitle: c.caption,
          store: c.store,
          name:
            "scanely-orders-" +
            c.items[0].id +
            (c.items.length > 1 ? "-batch" : ""),
        });
        await prepared();
      } catch (error) {
        status.textContent = error.message;
      } finally {
        e.target.disabled = false;
      }
    });
  document.getElementById("sc-print-browser").addEventListener("click", () => {
    window.print();
    prepared();
  });
})();
