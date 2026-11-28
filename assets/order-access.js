(() => {
  const node = document.getElementById("scanely-order-config");
  if (!node) return;
  const c = JSON.parse(node.textContent),
    panel = document.getElementById("scanely-visit-consent"),
    preferences = document.getElementById("scanely-visit-preferences"),
    choice = document.getElementById("scanely-visit-choice"),
    status = document.getElementById("scanely-visit-status");
  let sent = false,
    busy = false,
    revision = 0,
    request = null;
  let consent = c.denied ? "denied" : c.allowed ? "granted" : "";
  function showChoice() {
    choice.textContent =
      consent === "granted"
        ? "Analytics are on."
        : consent === "denied"
          ? "Analytics are off."
          : "Choose whether to share QR visit analytics.";
  }
  function setPanel(open, focus = false) {
    panel.hidden = !open;
    preferences.setAttribute("aria-expanded", String(open));
    if (focus) preferences.focus();
  }
  function remember(value) {
    consent = value;
    if (!c.cmp)
      document.cookie =
        "scanely_consent=" +
        value +
        "; Path=/; Max-Age=2592000; SameSite=Lax" +
        (location.protocol === "https:" ? "; Secure" : "");
    showChoice();
  }
  async function allow(manual = false) {
    if (busy) return;
    remember("granted");
    if (sent) {
      setPanel(false, manual);
      return;
    }
    busy = true;
    const current = ++revision;
    request = new AbortController();
    try {
      const result = await fetch(c.ajax, {
        method: "POST",
        credentials: "same-origin",
        signal: request.signal,
        body: new URLSearchParams({
          action: "scanely_order_visit",
          order: c.order,
          surface: c.surface,
          token: c.token,
          nonce: c.nonce,
          event: c.event,
          consent: "allow",
        }),
      });
      const data = await result.json();
      if (!result.ok || !data.success) throw new Error();
      sent = true;
      if (current !== revision) return;
      status.textContent = "";
      if (manual) setPanel(false, true);
    } catch {
      if (current !== revision) return;
      status.textContent =
        "Your preference is saved, but this visit could not be recorded. Try Allow analytics again. Your order is available above.";
      setPanel(true);
    } finally {
      if (current === revision) {
        busy = false;
        request = null;
      }
    }
  }
  async function deny(manual = false) {
    const current = ++revision;
    request?.abort();
    request = null;
    busy = false;
    remember("denied");
    status.textContent = "";
    // The same browser preference is used by purchase attribution. Clear its
    // signed reference too, so an earlier grant cannot survive withdrawal.
    try {
      const result = await fetch(c.ajax, {
        method: "POST",
        credentials: "same-origin",
        body: new URLSearchParams({
          action: "scanely_qr_consent",
          nonce: c.consentNonce,
          choice: "deny",
        }),
      });
      const data = await result.json();
      if (!result.ok || !data.success) throw new Error();
      if (current === revision) setPanel(false, manual);
    } catch {
      if (current !== revision) return;
      status.textContent =
        "Analytics are off in this browser, but the server could not confirm the change. Try No thanks again. Your order is available above.";
      setPanel(true);
    }
  }
  preferences.addEventListener("click", () => setPanel(panel.hidden));
  document
    .getElementById("scanely-visit-allow")
    ?.addEventListener("click", () => allow(true));
  document
    .getElementById("scanely-visit-deny")
    ?.addEventListener("click", () => deny(true));
  document.addEventListener("wp_listen_for_consent_change", (event) => {
    if (event.detail?.statistics === "allow") allow();
    if (event.detail?.statistics === "deny") deny();
  });
  showChoice();
  setPanel(!consent);
  if (c.allowed && !c.denied) allow();
})();
