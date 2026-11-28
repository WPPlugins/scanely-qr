(function () {
  "use strict";
  const C = window.ScanelyConsentConfig;
  if (!C) return;
  const page = new URL(location.href);
  let ref = page.searchParams.get("sc_ref");
  if (!/^[a-f0-9]{64}$/.test(ref || "")) ref = null;
  if (page.searchParams.has("sc_ref")) {
    page.searchParams.delete("sc_ref");
    history.replaceState(
      history.state,
      "",
      page.pathname + page.search + page.hash,
    );
  }
  let panel, manage;
  const cookie = (name) =>
    document.cookie
      .split("; ")
      .find((v) => v.startsWith(name + "="))
      ?.split("=")[1];
  function choice(value) {
    document.cookie =
      "scanely_consent=" +
      value +
      "; Path=/; Max-Age=2592000; SameSite=Lax" +
      (location.protocol === "https:" ? "; Secure" : "");
  }
  async function send(value) {
    if (value === "grant" && !ref) return;
    const r = await fetch(C.ajax, {
      method: "POST",
      credentials: "same-origin",
      body: new URLSearchParams({
        action: "scanely_qr_consent",
        nonce: C.nonce,
        choice: value,
        ref: ref || "",
      }),
    });
    const result = await r.json();
    if (!r.ok || !result.success)
      throw new Error(
        "Could not save your choice. Please reload and try again.",
      );
  }
  function close() {
    panel?.remove();
    panel = null;
    if (!C.consentApi) preferences();
  }
  async function grant() {
    await send("grant");
    choice("granted");
    close();
  }
  async function revoke() {
    await send("deny");
    ref = null;
    choice("denied");
    close();
  }
  window.ScanelyConsent = { grant, revoke };
  document.addEventListener("wp_listen_for_consent_change", (e) => {
    const statistics = e.detail?.statistics;
    if (statistics === "allow") grant().catch(() => {});
    if (statistics === "deny") revoke().catch(() => {});
  });
  function preferences() {
    if (manage) return;
    manage = document.createElement("button");
    manage.type = "button";
    manage.textContent = "QR privacy";
    manage.style.cssText =
      "position:fixed;bottom:8px;right:12px;padding:4px 8px;border:1px solid #ddd;border-radius:4px;background:#fff;color:#555;font:11px system-ui;cursor:pointer;z-index:99998";
    manage.onclick = () => prompt();
    document.body.append(manage);
  }
  function prompt() {
    if (panel) return;
    panel = document.createElement("aside");
    panel.setAttribute("aria-label", "QR attribution preference");
    panel.style.cssText =
      "position:fixed;bottom:38px;right:20px;max-width:350px;background:#fff;color:#18181b;border:1px solid #ddd;border-radius:10px;padding:20px;box-shadow:0 4px 24px #0001;z-index:99999;font:14px/1.5 system-ui;margin-left:20px";
    const text = document.createElement("p");
    text.textContent =
      "Allow this store to measure whether your QR visit leads to a purchase? Your choice is optional.";
    text.style.margin = "0 0 12px";
    panel.append(text);
    const controls = document.createElement("div");
    controls.style.cssText =
      "display:flex;gap:10px;align-items:center;flex-wrap:wrap";
    for (const [label, fn] of [
      ["Allow", grant],
      ["No thanks", revoke],
    ]) {
      const b = document.createElement("button");
      b.type = "button";
      b.textContent = label;
      b.style.cssText =
        "padding:8px 12px;border:1px solid #ccc;border-radius:5px;cursor:pointer;background:#fff;color:#18181b";
      b.onclick = async () => {
        b.disabled = true;
        try {
          await fn();
        } catch (e) {
          text.textContent = e.message;
          b.disabled = false;
        }
      };
      controls.append(b);
    }
    if (C.privacyUrl) {
      const link = document.createElement("a");
      link.href = C.privacyUrl;
      link.textContent = "Privacy policy";
      link.style.fontSize = "12px";
      controls.append(link);
    }
    panel.append(controls);
    document.body.append(panel);
  }
  if (C.consentApi) {
    if (C.granted) {
      if (ref) grant().catch(() => {});
    } else send("deny").catch(() => {});
    return;
  }
  if (cookie("scanely_consent")) preferences();
  if (!ref) return;
  if (C.granted) {
    grant().catch(() => {});
    return;
  }
  if (cookie("scanely_consent") === "denied") return;
  if (cookie("scanely_consent") === "granted") {
    grant().catch(() => {});
    return;
  }
  prompt();
})();
