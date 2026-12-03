import { act, fireEvent, screen } from "@testing-library/react";
import { afterEach, describe, expect, it, vi } from "vitest";
import { renderWithApp } from "../test/util";
import { ShareButton, shareUrlOf } from "./ShareButton";

const URL = "https://wishes.example.com/share/7";

function stubNavigator(share: unknown, writeText: unknown) {
  vi.stubGlobal("navigator", { ...navigator, share, clipboard: { writeText } });
}

async function click() {
  await act(async () => {
    fireEvent.click(screen.getByRole("button", { name: "Share: Portal 2" }));
  });
}

afterEach(() => {
  vi.unstubAllGlobals();
});

describe("ShareButton", () => {
  it("builds the share link from the current origin", () => {
    expect(shareUrlOf(7)).toBe(`${window.location.origin}/share/7`);
  });

  it("uses the system share sheet when there is one", async () => {
    const share = vi.fn().mockResolvedValue(undefined);
    const writeText = vi.fn();
    stubNavigator(share, writeText);
    const { state } = renderWithApp(<ShareButton title="Portal 2" url={URL} />);
    await click();
    expect(share).toHaveBeenCalledWith({ title: "Portal 2", url: URL });
    expect(writeText).not.toHaveBeenCalled();
    expect(state.toast).not.toHaveBeenCalled();
  });

  it("stays quiet when the user closes the share sheet", async () => {
    const share = vi.fn().mockRejectedValue(new DOMException("closed", "AbortError"));
    const writeText = vi.fn();
    stubNavigator(share, writeText);
    const { state } = renderWithApp(<ShareButton title="Portal 2" url={URL} />);
    await click();
    expect(writeText).not.toHaveBeenCalled();
    expect(state.toast).not.toHaveBeenCalled();
  });

  it("copies the link without a share sheet", async () => {
    const writeText = vi.fn().mockResolvedValue(undefined);
    stubNavigator(undefined, writeText);
    const { state } = renderWithApp(<ShareButton title="Portal 2" url={URL} label />);
    expect(screen.getByText("Share")).toBeTruthy();
    await click();
    expect(writeText).toHaveBeenCalledWith(URL);
    expect(state.toast).toHaveBeenCalledWith("Link copied", "success");
  });

  it("copies the link when sharing fails otherwise", async () => {
    const share = vi.fn().mockRejectedValue(new DOMException("no", "NotAllowedError"));
    const writeText = vi.fn().mockResolvedValue(undefined);
    stubNavigator(share, writeText);
    const { state } = renderWithApp(<ShareButton title="Portal 2" url={URL} />);
    await click();
    expect(writeText).toHaveBeenCalledWith(URL);
    expect(state.toast).toHaveBeenCalledWith("Link copied", "success");
  });

  it("shows the link when the clipboard is blocked", async () => {
    stubNavigator(undefined, vi.fn().mockRejectedValue(new Error("blocked")));
    const { state } = renderWithApp(<ShareButton title="Portal 2" url={URL} />);
    await click();
    expect(state.toast).toHaveBeenCalledWith(`Could not copy the link: ${URL}`, "error");
  });
});
