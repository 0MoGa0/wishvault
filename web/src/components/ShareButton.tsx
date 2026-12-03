import { useApp } from "../context";
import { useT } from "../i18n";
import { copyText } from "../lib/clipboard";
import { Button, Icon } from "./ui";

/** Link to the public share page of a wish. */
export function shareUrlOf(id: number): string {
  return `${window.location.origin}/share/${id}`;
}

/**
 * Shares a wish's page: the system share sheet where the browser has one
 * (phones), otherwise the link goes to the clipboard.
 */
export function ShareButton({
  title,
  url,
  label = false,
  className,
}: {
  title: string;
  url: string;
  /** Show the text next to the icon. */
  label?: boolean;
  className?: string;
}) {
  const t = useT();
  const { toast } = useApp();

  async function share() {
    if (typeof navigator.share === "function") {
      try {
        await navigator.share({ title, url });
        return;
      } catch (e) {
        // closed by the user: nothing to do; other errors fall back to copying
        if (e instanceof DOMException && e.name === "AbortError") return;
      }
    }
    if (await copyText(url)) {
      toast(t("share.copied"), "success");
    } else {
      toast(t("share.copyFailed", { url }), "error");
    }
  }

  return (
    <Button
      size="sm"
      variant={label ? "secondary" : "ghost"}
      className={label ? className : `px-2 ${className ?? ""}`}
      onClick={() => void share()}
      title={t("share.action")}
      aria-label={`${t("share.action")}: ${title}`}
    >
      <Icon name="share" />
      {label && t("share.action")}
    </Button>
  );
}
