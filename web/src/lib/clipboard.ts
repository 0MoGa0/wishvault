/**
 * Copies text. The Clipboard API only exists in secure contexts (HTTPS,
 * localhost) and may be blocked; the old `execCommand("copy")` on a hidden
 * text field still works on plain HTTP (e.g. a LAN address).
 */
export async function copyText(text: string): Promise<boolean> {
  if (window.isSecureContext && navigator.clipboard?.writeText) {
    try {
      await navigator.clipboard.writeText(text);
      return true;
    } catch {
      // fall through to the legacy way
    }
  }
  return legacyCopy(text);
}

function legacyCopy(text: string): boolean {
  const field = document.createElement("textarea");
  field.value = text;
  field.setAttribute("readonly", "");
  field.style.position = "fixed";
  field.style.top = "0";
  field.style.left = "0";
  field.style.opacity = "0";
  document.body.appendChild(field);
  const focused = document.activeElement instanceof HTMLElement ? document.activeElement : null;
  field.select();
  field.setSelectionRange(0, text.length);
  let ok = false;
  try {
    ok = typeof document.execCommand === "function" && document.execCommand("copy");
  } catch {
    ok = false;
  }
  field.remove();
  focused?.focus();
  return ok;
}
