(function (root) {
  "use strict";
  const qr = root.ScanelyQR.QRCode;
  function options(data) {
    return {
      width: Number(data.size) || 1024,
      margin: 4,
      errorCorrectionLevel: "M",
      color: {
        dark: data.fg || "#171717",
        light: data.transparent ? "#ffffff00" : data.bg || "#ffffff",
      },
    };
  }
  function url(data) {
    const value = data.mode === "dynamic" ? data.shortUrl : data.url;
    if (!value)
      throw new Error(
        data.mode === "dynamic"
          ? "Save the dynamic QR before downloading its printable code."
          : "Choose a destination to preview.",
      );
    const parsed = new URL(value);
    if (!["http:", "https:"].includes(parsed.protocol))
      throw new Error("Use an http or https URL.");
    return value;
  }
  async function canvas(data) {
    return qr.toCanvas(url(data), options(data));
  }
  async function svg(data) {
    return qr.toString(url(data), { ...options(data), type: "svg" });
  }
  function download(blob, name) {
    const link = document.createElement("a"),
      object = URL.createObjectURL(blob);
    link.href = object;
    link.download = name;
    link.click();
    setTimeout(() => URL.revokeObjectURL(object), 10000);
  }
  function filename(name) {
    return (
      String(name || "scanely-qr")
        .normalize("NFKD")
        .replace(/[^a-z0-9_-]+/gi, "-")
        .replace(/^-|-$/g, "")
        .slice(0, 70) || "scanely-qr"
    );
  }
  async function png(data) {
    const c = await canvas(data);
    return new Promise((resolve, reject) =>
      c.toBlob(
        (b) => (b ? resolve(b) : reject(new Error("PNG export failed."))),
        "image/png",
      ),
    );
  }
  function contrast(fg, bg) {
    function light(hex) {
      let h = hex.replace("#", "");
      if (h.length === 3)
        h = h
          .split("")
          .map((v) => v + v)
          .join("");
      const v = [0, 2, 4]
        .map((i) => parseInt(h.slice(i, i + 2), 16) / 255)
        .map((c) => (c <= 0.04045 ? c / 12.92 : ((c + 0.055) / 1.055) ** 2.4));
      return v[0] * 0.2126 + v[1] * 0.7152 + v[2] * 0.0722;
    }
    const a = light(fg),
      b = light(bg);
    return (Math.max(a, b) + 0.05) / (Math.min(a, b) + 0.05);
  }
  function pdfQR(doc, data, x, y, side) {
    const matrix = qr.create(url(data), { errorCorrectionLevel: "M" }).modules,
      n = matrix.size + 8,
      unit = side / n;
    const background = data.transparent ? "#ffffff" : data.bg || "#ffffff";
    if (contrast(data.fg || "#171717", background) < 3)
      throw new Error("Increase QR contrast before printing.");
    doc.setFillColor(background);
    doc.rect(x, y, side, side, "F");
    doc.setFillColor(data.fg || "#171717");
    for (let row = 0; row < matrix.size; row++)
      for (let col = 0; col < matrix.size; col++)
        if (matrix.get(row, col))
          doc.rect(x + (col + 4) * unit, y + (row + 4) * unit, unit, unit, "F");
  }
  let font;
  async function printPDF(items, settings, progress = () => {}) {
    if (!items.length) throw new Error("Choose at least one QR code.");
    const { jsPDF } = root.jspdf;
    const format =
      settings.paper === "insert"
        ? [101.6, 152.4]
        : settings.paper === "card"
          ? [90, 55]
          : settings.paper === "a4"
            ? "a4"
            : "letter";
    const doc = new jsPDF({
      orientation: settings.paper === "card" ? "landscape" : "portrait",
      unit: "mm",
      format,
      compress: true,
    });
    if (root.ScanelyConfig?.assets) {
      font ||= fetch(root.ScanelyConfig.assets + "fonts/NotoSans-Regular.ttf")
        .then((r) => {
          if (!r.ok)
            throw new Error("The print font could not load. Please retry.");
          return r.arrayBuffer();
        })
        .then((buf) => {
          let s = "";
          const a = new Uint8Array(buf);
          for (let i = 0; i < a.length; i += 8192)
            s += String.fromCharCode(...a.subarray(i, i + 8192));
          return btoa(s);
        })
        .catch((e) => {
          font = null;
          throw e;
        });
      doc.addFileToVFS("NotoSans.ttf", await font);
      doc.addFont("NotoSans.ttf", "NotoSans", "normal");
      doc.setFont("NotoSans");
    }
    const width = doc.internal.pageSize.getWidth(),
      height = doc.internal.pageSize.getHeight();
    const sheet =
      !["card", "insert"].includes(settings.paper) && settings.sheet;
    const perPage = sheet ? 10 : 1;
    const margin = settings.paper === "card" ? 5 : 14,
      cw = sheet ? (width - margin * 2) / 2 : width - margin * 2,
      ch = sheet ? (height - margin * 2) / 5 : height - margin * 2;
    for (let i = 0; i < items.length; i++) {
      if (i && i % perPage === 0) doc.addPage();
      const slot = i % perPage,
        x = margin + (sheet ? (slot % 2) * cw : 0),
        y = margin + (sheet ? Math.floor(slot / 2) * ch : 0),
        small = sheet || settings.paper === "card";
      const item = items[i];
      const title =
        settings.title || item.text || item.name || "Scan to find out more";
      doc.setDrawColor("#dedede");
      doc.setLineWidth(0.2);
      doc.rect(x, y, cw, ch);
      if (settings.paper === "insert") {
        doc.setTextColor("#171717");
        doc.setFontSize(10);
        doc.text(
          doc.splitTextToSize(settings.store || "", cw - 8).slice(0, 2),
          x + cw / 2,
          y + 10,
          { align: "center" },
        );
        doc.setFontSize(9);
        doc.setTextColor("#737373");
        doc.text("Thank you for your order", x + cw / 2, y + 28, {
          align: "center",
        });
        doc.setFontSize(17);
        doc.setTextColor("#171717");
        const heading = doc.splitTextToSize(item.name, cw - 8);
        if (heading.length > 2)
          throw new Error(
            "Shorten this order number before printing a package insert.",
          );
        doc.text(heading, x + cw / 2, y + 38, { align: "center" });
        const side = 52;
        pdfQR(doc, item, x + (cw - side) / 2, y + 46, side);
        doc.setFontSize(10);
        const caption = doc.splitTextToSize(
          settings.subtitle || "Scan to view your order",
          cw - 8,
        );
        if (caption.length > 4)
          throw new Error("Shorten the caption to fit this insert.");
        doc.text(caption, x + cw / 2, y + 106, { align: "center" });
      } else if (small) {
        const side = Math.min(32, ch - 10);
        pdfQR(doc, item, x + 4, y + (ch - side) / 2, side);
        doc.setTextColor("#171717");
        doc.setFontSize(10);
        const lines = doc.splitTextToSize(title, cw - side - 12);
        if (lines.length > 4)
          throw new Error("Shorten the print heading to fit this label.");
        doc.text(lines, x + side + 8, y + 12);
        doc.setTextColor("#666666");
        doc.setFontSize(7);
        const sub = doc.splitTextToSize(
          settings.subtitle || "",
          cw - side - 12,
        );
        if (sub.length > 2)
          throw new Error("Shorten the print description to fit this label.");
        doc.text(sub, x + side + 8, y + ch - 12);
      } else {
        doc.setTextColor("#171717");
        doc.setFontSize(27);
        const lines = doc.splitTextToSize(title, cw - 24);
        doc.text(lines, x + cw / 2, y + 35, { align: "center" });
        const side = Math.min(105, cw - 30);
        pdfQR(doc, item, x + (cw - side) / 2, y + 65, side);
        doc.setTextColor("#666666");
        doc.setFontSize(12);
        doc.text(
          doc.splitTextToSize(
            settings.subtitle || "Open your camera and point it at the code.",
            cw - 30,
          ),
          x + cw / 2,
          y + side + 80,
          { align: "center" },
        );
      }
      progress(i + 1, items.length);
      if (i % 10 === 0) await new Promise((resolve) => setTimeout(resolve, 0));
    }
    doc.setProperties({
      title: settings.title || "Scanely print kit",
      creator: "Scanely WordPress",
    });
    download(
      doc.output("blob"),
      filename(settings.name || "scanely-print-kit") + ".pdf",
    );
  }
  root.ScanelyTools = {
    canvas,
    svg,
    png,
    url,
    download,
    filename,
    contrast,
    printPDF,
  };
})(window);
